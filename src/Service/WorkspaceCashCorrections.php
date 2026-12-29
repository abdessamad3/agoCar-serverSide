<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CashSettlementCorrection,CashSettlementRequest,FinancialAccount,FinancialAccountEntry,RentalPaymentCorrection,RentalPaymentReceipt,RentalPaymentVoid,Reservation,Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceCashCorrections
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceCashCorrectionPreview $preview,private FinancialAccountLedger $ledger,private CashSettlementHistory $history,private WorkspaceRentalPaymentHistory $payments,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a,?array $plan=null): void
    {
        foreach(['report.financial_view','financial.cash_settlement_decide','rental.view','customer.view','vehicle.view','pricing.view'] as $permission)if(!$a->allows($permission))throw new AccessDeniedHttpException('Linked cash correction approval permission is required.');
        if($plan!==null){
            if(!is_array($plan['corrections']??null)||!array_is_list($plan['corrections'])||count($plan['corrections'])<1||count($plan['corrections'])>100)throw new UnprocessableEntityHttpException('Use a reviewed selection of between 1 and 100 receipts.');
            foreach($plan['corrections'] as $item){if(!is_array($item))throw new UnprocessableEntityHttpException('Use the reviewed receipt selection.');$amount=WorkspacePricingMoney::cents($item['correctedAmount']??null,false);if(!$a->allows($amount===0?'payment.cancel':'payment.correct'))throw new AccessDeniedHttpException('The selected receipt operation requires its own permission.');}
        }
    }
    public function record(Utilisateur $user,Request $request,int $accountId,int $settlementId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['requestKey','reason','reviewedPlan','confirmedLinkedCorrection'])||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000||!is_array($d['reviewedPlan']??null)||array_is_list($d['reviewedPlan'])||($d['confirmedLinkedCorrection']??null)!==true)throw new UnprocessableEntityHttpException('Confirm the reviewed linked correction with a valid key and reason.');
        $d['reason']=trim($d['reason']);
        $this->authorize($a,$d['reviewedPlan']);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$accountId,$settlementId):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,$d['reviewedPlan']);
            $account=$this->em->getRepository(FinancialAccount::class)->findOneBy(['id'=>$accountId,'companyId'=>$current->membership->getCompany()->getId(),'bureau'=>$current->bureau]);if(!$account)throw new NotFoundHttpException('Cash account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
            if($account->getCompanyId()!==$current->membership->getCompany()->getId()||$account->getBureau()->getId()!==$current->bureau->getId())throw new NotFoundHttpException('Cash account not found.');
            if($account->getKind()!=='cash'||$account->getSharedBank())throw new UnprocessableEntityHttpException('Choose an agency cash account.');
            $this->ledger->balances([$account],$current,true);$states=$this->history->inspect($account,$current,true);$state=$states['byId'][$settlementId]??null;if(!$state)throw new NotFoundHttpException('Cash settlement not found.');
            $old=$this->em->getConnection()->fetchAssociative('SELECT * FROM cash_settlement_correction WHERE bureau_id=? AND request_key=? FOR UPDATE',[$current->bureau->getId(),$d['requestKey']]);
            if($old){
                if((int)$old['account_id']!==$accountId||(int)$old['settlement_id']!==$settlementId||$old['reason']!==$d['reason']||CashCorrectionPlan::canonical(json_decode($old['reviewed_plan'],true,512,JSON_THROW_ON_ERROR))!==CashCorrectionPlan::canonical($d['reviewedPlan']))throw new ConflictHttpException('This key identifies another linked cash correction.');
                foreach($state['linkedCorrections'] as $record)if($record['id']===(int)$old['id'])return $record;
                throw new ConflictHttpException('Linked correction retry evidence requires reconciliation.');
            }
            $plan=$this->preview->recalculate($current,$d['reviewedPlan'],$accountId,$settlementId);
            if(CashCorrectionPlan::canonical($plan)!==CashCorrectionPlan::canonical($d['reviewedPlan']))throw new ConflictHttpException('Refresh and review the complete linked correction plan.');
            $settlement=$this->em->find(CashSettlementRequest::class,$settlementId,LockMode::PESSIMISTIC_WRITE);$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));
            $entry=null;if($plan['settlementReversal']!=='0.00'){$entry=FinancialAccountEntry::cashSettlementReversal($account,$user->getId(),$d['requestKey'],$plan['settlementReversal'],$d['reason'],$at);$this->em->persist($entry);$this->em->flush();}
            $batch=new CashSettlementCorrection($settlement,$account,$entry,$user->getId(),$d,$plan,$at);$this->em->persist($batch);
            $rentals=[];foreach($plan['rentals'] as $rental)$rentals[$rental['reservationId']]=['entity'=>$this->em->find(Reservation::class,$rental['reservationId'],LockMode::PESSIMISTIC_WRITE),'paid'=>WorkspacePricingMoney::cents($rental['paidBefore'],false)];
            foreach($plan['corrections'] as $item){
                $receipt=$this->em->find(RentalPaymentReceipt::class,$item['receiptId'],LockMode::PESSIMISTIC_WRITE);$rental=&$rentals[$item['reservationId']];$r=$rental['entity'];$version=$r->getWorkspaceDraftVersion();$rental['paid']+=WorkspacePricingMoney::cents($item['paymentAdjustment']);
                $cd=['expectedVersion'=>$version,'requestKey'=>'cash-link:'.hash('sha256',$d['requestKey'].':'.$item['receiptId']),'reason'=>$d['reason'],'correctedAmount'=>$item['correctedAmount']];
                if($item['correctedAmount']==='0.00'){
                    $payment=$receipt->getPayment();$movement=FinancialAccountEntry::paymentVoid($account,$payment,$user->getId(),$d['reason'],$at,$item['oldAmount']);
                    $proof=new RentalPaymentVoid($r,$receipt,$movement,$account,$user->getId(),$cd,WorkspacePricingMoney::format($rental['paid']),$at,$item['oldAmount'],$batch,$item['settlementPortion']);$this->em->persist($movement);$this->em->persist($proof);$receipt->recordVoid($proof);$payment->setStatut(StatusEnum::ANNULEE);$r->setMontantPaye(WorkspacePricingMoney::format($rental['paid']))->setWorkspaceDraftVersion($version+1);$this->em->flush();unset($rental);continue;
                }
                $movement=FinancialAccountEntry::paymentCorrection($account,$item['receiptId'],$version,$item['paymentAdjustment'],$user->getId(),$d['reason'],$at);
                $proof=new RentalPaymentCorrection($r,$receipt,$movement,$user->getId(),$cd,$item['oldAmount'],WorkspacePricingMoney::format($rental['paid']),$at,$batch,$item['settlementPortion']);$this->em->persist($movement);$this->em->persist($proof);$this->em->flush();
                $receipt->recordCorrection($proof);$r->setMontantPaye(WorkspacePricingMoney::format($rental['paid']))->setWorkspaceDraftVersion($version+1);$this->em->flush();unset($rental);
            }
            foreach($rentals as $rental)$this->payments->review($rental['entity'],$current,true);
            $this->ledger->balances([$account],$current,true);$state=$this->history->inspect($account,$current,true)['byId'][$settlementId];
            foreach($state['linkedCorrections'] as $record)if($record['id']===$batch->getId()){$this->activity->logCreate('CashSettlementCorrection',$batch->getId(),$record,$current->bureau);return $record;}
            throw new ConflictHttpException('The linked correction proof was not retained.');
        });
    }
}
