<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,RentalPaymentVoid,RentalPaymentReceipt,Reservation,RentalConfirmation,Utilisateur,FinancialAccountEntry};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceRentalPaymentVoids
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceRentalPaymentHistory $history,private FinancialAccountLedger $ledger,private WorkspaceAcceptedPrices $prices,private WorkspaceHistoricalPaymentSource $sources,private ActivityLogService $activity,private CashSettlementHistory $cashSettlements) {}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Payment correction context permission is required.');
        if($write?!$a->allows('payment.cancel'):(!$a->allows('payment.cancel')&&!$a->allows('report.financial_view')&&!$a->allows('payment.record')))throw new AccessDeniedHttpException('Payment cancellation permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Reservation
    {
        return $this->sources->rental($a,$id,$lock);
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');if(array_diff(array_keys($d),['expectedVersion','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported payment void fields.');if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'The current rental version is required.');if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1)throw new UnprocessableEntityHttpException('A positive rental version is required.');if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A correction reason is required.');$d['reason']=trim($d['reason']);return $d;
    }
    public function record(Utilisateur $user,Request $request,int $id,int $receiptId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id,$receiptId):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$r=$this->source($current,$id,true);
            $q=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.id=:id AND p.reservation=:r AND p.companyId=:company AND p.bureauId=:agency')->setParameter('id',$receiptId)->setParameter('r',$r)->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau->getId())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE);$receipt=$q->getOneOrNullResult();if(!$receipt)throw new NotFoundHttpException('Payment receipt not found.');$this->em->refresh($receipt,LockMode::PESSIMISTIC_WRITE);if(!$receipt->matchesSource($r,$current->membership->getCompany()->getId(),$current->bureau->getId()))throw new NotFoundHttpException('Payment receipt not found.');$payment=$receipt->getPayment();$this->em->refresh($payment,LockMode::PESSIMISTIC_WRITE);$account=$receipt->getAccount();$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);$cash=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];$history=$this->history->review($r,$current);
            $existing=$this->em->getRepository(RentalPaymentVoid::class)->createQueryBuilder('v')->where('v.bureauId=:agency AND v.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$receiptId,$d,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This request key already identifies another payment correction.');}
            $this->cashSettlements->assertHistoricalCorrectionAllowed($account,$receipt->data()['ledgerEntryId'],$current);
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null||$payment->getStatut()!==StatusEnum::PAYEE||$receipt->getVoid()!==null)throw new ConflictHttpException('Use the current confirmed rental and an active receipt.');
            foreach(['vehicle_delivery','vehicle_return_inspection'] as $table)if($this->em->getConnection()->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id=? LIMIT 1 FOR UPDATE',[$id]))throw new ConflictHttpException('Delivered rentals require their correction settlement workflow.');
            $data=$receipt->data();if($data['customerCreditAmount']!=='0.00'||$this->em->getConnection()->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=? LIMIT 1 FOR UPDATE',[$receiptId]))throw new ConflictHttpException('Excess-backed payments require customer credit retraction review.');$amount=WorkspacePricingMoney::cents($history['effectiveReceiptAmounts'][$receiptId],false);if($amount>$history['collectedCents']||$history['refundedCents']!==0)throw new ConflictHttpException('Dependent refund history requires review.');if(WorkspacePricingMoney::cents($cash,false)<$amount)throw new ConflictHttpException('Review dependent outgoing entries before correcting this account.');
            $price=$this->prices->current($r,$current,true);$confirmation=$this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation=:r')->setParameter('r',$r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($confirmation)$this->em->refresh($confirmation,LockMode::PESSIMISTIC_WRITE);if(!$price||!$confirmation||!$confirmation->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal()||$data['acceptedPriceId']!==$price->getId()||$data['confirmationId']!==$confirmation->getId())throw new ConflictHttpException('Review the retained confirmed agreement before correcting payment.');
            $at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$entry=FinancialAccountEntry::paymentVoid($account,$payment,$user->getId(),$d['reason'],$at,WorkspacePricingMoney::format($amount));$void=new RentalPaymentVoid($r,$receipt,$entry,$account,$user->getId(),$d,WorkspacePricingMoney::format($history['collectedCents']-$amount),$at,WorkspacePricingMoney::format($amount));$this->em->persist($entry);$this->em->persist($void);$receipt->recordVoid($void);$payment->setStatut(StatusEnum::ANNULEE);$r->setMontantPaye(WorkspacePricingMoney::format($history['collectedCents']-$amount))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();$this->activity->logCreate('RentalPaymentVoid',$void->getId(),$void->data(),$current->bureau);return $void->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{$r=$this->source($a,$id,false);$this->history->review($r,$a,false);$q=$this->em->getRepository(RentalPaymentVoid::class)->createQueryBuilder('v')->where('v.reservation=:r AND v.companyId=:company AND v.bureauId=:agency')->setParameter('r',$r)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(v.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('v.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['data'=>array_map(fn(RentalPaymentVoid $v)=>$v->data(),$rows),'requestVersion'=>$r->getWorkspaceDraftVersion(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
}
