<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CustomerCredit,CreditFeeAllocationReview,CreditFeeAllocationExecution,RentalCancellation,RentalPriceAcceptance,RentalConfirmation,Reservation,Utilisateur};
use App\Fleet\ReservationLifecycleManager;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceCreditFeeExecutions
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceRentalCancellation $cancellations,private RentalCancellationFees $fees,private ReservationLifecycleManager $lifecycle,private ActivityLogService $activity,private CreditFeeAllocationProof $proof,private WorkspaceCustomerCreditHistory $credits,private WorkspaceCancellationFeePayments $feePayments){}
    private function authorize(WorkspaceAccess $a): void{foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view','rental.cancel','rental.cancel_confirmed','rental.cancellation_fee_decide','payment.credit_restore','payment.credit_use'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Credit fee execution permission is required.');}
    private function canonical(array $v): array{foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
    /** Financial history viewing is independent of cancellation/credit write authority. */
    public function show(Utilisateur $user,Request $request,int $id,int $executionId): array
    {
        $a=$this->context->selectedAgency($user,$request);
        foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission)
            if(!$a->allows($permission))throw new AccessDeniedHttpException('Credit allocation history viewing permission is required.');
        if($request->query->all()!==[])throw new UnprocessableEntityHttpException('This detail does not accept filters.');
        return $this->em->getConnection()->transactional(function($db)use($a,$user,$request,$id,$executionId):array{
            $found=$db->fetchOne('SELECT e.id FROM credit_fee_allocation_execution e JOIN reservation r ON r.id=e.reservation_id JOIN client c ON c.id=r.client_id JOIN voiture v ON v.id=r.voiture_id JOIN bureau b ON b.id=v.bureau_id WHERE e.id=? AND e.reservation_id=? AND e.company_id=? AND e.bureau_id=? AND c.bureau_id=e.bureau_id AND b.company_id=e.company_id AND (r.bureau_id IS NULL OR r.bureau_id=e.bureau_id)',[$executionId,$id,$a->membership->getCompany()->getId(),$a->bureau->getId()]);
            if(!$found)throw new NotFoundHttpException('Credit allocation execution not found.');
            $proof=$this->proof->review($executionId,$a);$balances=[];
            foreach($proof['allocations'] as $source){
                $creditId=$source['creditId'];if(isset($balances[$creditId]))continue;
                $credit=$this->credits->review($creditId,$a);
                $balances[$creditId]=['creditId'=>$creditId,'creditVersion'=>(int)$credit['usage_version'],
                    'availableCredit'=>WorkspacePricingMoney::format($credit['availableCents']),
                    'usedForRentals'=>WorkspacePricingMoney::format($credit['usedCents']-$credit['feeConsumedCents']),
                    'usedForCancellationFees'=>WorkspacePricingMoney::format($credit['feeConsumedCents']),
                    'refundedAmount'=>WorkspacePricingMoney::format($credit['refundedCents'])];
            }
            // Proof review has loaded the historical rental with archival filters disabled.
            $execution=$this->em->find(CreditFeeAllocationExecution::class,$executionId);
            $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
            try{$r=$this->em->find(Reservation::class,$id);$cancel=$r->getWorkspaceCancellation();$decision=$cancel->getFeeDecision();
                if($decision){
                    $pending=$proof['settlement']['feeDifferencePendingReview'];
                    if(!$decision->matchesScope($a->membership->getCompany()->getId(),$a->bureau->getId())||!$decision->matchesSource($r)||$decision->getSourceVersion()!==$cancel->getSourceVersion()+1||$decision->getAssessedAmount()!==$pending||!in_array($decision->getAction(),['approve','waive'],true)||$decision->getApprovedAmount()!==($decision->getAction()==='approve'?$pending:'0.00'))throw new ConflictHttpException('The current fee decision requires reconciliation.');
                    $this->feePayments->listing($user,$request,$id);
                }
                $current=$cancel->data();$state=['requestVersion'=>$r->getWorkspaceDraftVersion(),'reservationStatus'=>$r->getReservationStatus(),'archived'=>$r->getDeletedAt()!==null]+
                    array_intersect_key($current,array_flip(['feePendingReview','financialReviewRequired','feeDebtPosted','outstandingFeeDebt','collectedFeeAmount','amountToRefund','cashRefundRecorded','recognizedCancellationFees']));
            }finally{if($filtered)$filters->enable('soft_delete');}
            $recorded=array_intersect_key($proof['settlement'],array_flip(['feeFunding','calculatedFee','originalCollectedAmount','originalAppliedCredit','retainedFromAdvance','retainedFromCredit','creditRestorationAmount','amountToRefund','feeDifferencePendingReview','creditFeeAllocations']));
            return ['recordedExecution'=>$execution->data(),'recordedAllocation'=>$recorded,'currentSettlement'=>$state,
                'currentCreditBalances'=>array_values($balances),'readOnly'=>true,'newCashMovement'=>'0.00'];
        });
    }
    public function execute(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),['expectedVersion','reviewId','requestKey','reason']))throw new UnprocessableEntityHttpException('Use only the selected review, current version, key and reason.');
        foreach(['expectedVersion','reviewId'] as $k)if(!is_int($d[$k]??null)||$d[$k]<1)throw new UnprocessableEntityHttpException('Positive source/review versions are required.');if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use a valid execution key and reason.');$d['reason']=trim($d['reason']);
        return $this->em->wrapInTransaction(function()use($a,$user,$request,$id,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$a=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($a);
            $review=$this->em->getRepository(CreditFeeAllocationReview::class)->findOneBy(['id'=>$d['reviewId'],'reservation'=>$id,'companyId'=>$a->membership->getCompany()->getId(),'bureauId'=>$a->bureau->getId()]);if(!$review)throw new NotFoundHttpException('Approved credit allocation review not found.');$this->em->refresh($review,LockMode::PESSIMISTIC_WRITE);
            $existing=$this->em->getRepository(CreditFeeAllocationExecution::class)->createQueryBuilder('e')->where('e.companyId=:company AND e.bureauId=:agency AND (e.review=:review OR e.requestKey=:key OR e.reservation=:rental)')->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->setParameter('review',$review)->setParameter('key',$d['requestKey'])->setParameter('rental',$id)->setMaxResults(2)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            if(count($existing)>1)throw new ConflictHttpException('These execution identifiers belong to different source allocations.');$existing=$existing[0]??null;
            if($existing){if(!$existing->matches($id,$d))throw new ConflictHttpException('A different allocation execution already owns these sources.');$this->proof->review($existing->getId(),$a,true);return $existing->data();}
            $v=$review->data();if(!$v['customerApproved']||$v['sourceVersion']!==$d['expectedVersion'])throw new ConflictHttpException('Use the current customer-approved review.');$input=array_intersect_key($review->requestSnapshot(),array_flip(['expectedVersion','initiator','creditRetainedAmount','creditRetentions']));$preview=Request::create('/allocation-preview','POST',server:$request->server->all(),content:json_encode($input));$p=$this->cancellations->feeAllocationPreview($user,$preview,$id);if($this->canonical($p)!==$this->canonical($review->proposal()))throw new ConflictHttpException('Approved sources changed; review again before executing.');
            if(WorkspacePricingMoney::cents($p['retainedFromCredit'],false)<=0||$p['sourceAllocationComplete']!==true)throw new ConflictHttpException('Choose a complete customer-approved positive credit allocation.');
            $r=$this->em->find(Reservation::class,$id);$price=$this->em->find(RentalPriceAcceptance::class,$p['acceptedPriceId']);$confirmation=$this->em->find(RentalConfirmation::class,$p['confirmationId']);$assessment=$this->fees->assess($price->getSnapshot(),'customer');if($assessment['calculatedFee']!==$p['calculatedFee'])throw new ConflictHttpException('The original agreed fee changed.');
            $snapshot=$p;unset($snapshot['originalCreditRestorationPlan'],$snapshot['proposedCreditAllocations']);$snapshot+=['originalAgreedTotal'=>$r->getTotal(),'feePolicy'=>$assessment['policy'],'feeFunding'=>$p['originalCollectedAmount']!=='0.00'?'reviewed_credit_mixed':($p['feeDifferencePendingReview']==='0.00'?'reviewed_credit_only':'reviewed_credit_partial'),'creditFeeAllocationReviewId'=>$d['reviewId'],'creditFeeAllocations'=>$p['proposedCreditAllocations']];$assessment+=['paidSettlement'=>true,'reviewedSettlement'=>$snapshot];$assessment['financialReviewRequired']=$p['feeDifferencePendingReview']!=='0.00'||$p['amountToRefund']!=='0.00';$data=$d+['initiator'=>'customer'];$cancel=new RentalCancellation($r,$price,$confirmation,$user->getId(),$a->membership->getCompany()->getId(),$a->bureau->getId(),$data,$assessment);$this->em->persist($cancel);$r->recordWorkspaceCancellation($cancel);$r->setTotal('0.00');$this->em->flush();$this->lifecycle->cancelWorkspace($r,$cancel);
            $execution=new CreditFeeAllocationExecution($review,$cancel,$r,$user->getId(),$d,$snapshot);$this->em->persist($execution);$this->em->flush();foreach($execution->allocations() as $item){$credit=$this->em->find(CustomerCredit::class,$item['creditId']);$this->em->refresh($credit,LockMode::PESSIMISTIC_WRITE);$credit->recordFeeAllocation($execution,$item);$this->em->flush();}$r->setMontantPaye($p['originalCollectedAmount']);$this->em->flush();$this->proof->review($execution->getId(),$a,true);$result=$execution->data();$this->activity->logCreate('CreditFeeAllocationExecution',$result['id'],$result+['sourceAllocations'=>$execution->allocations()],$a->bureau);return $result;
        });
    }
}
