<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,FinancialAccount,FinancialAccountEntry,VehicleBankPayment,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

/** Manual actual-bank-payout proposals; no external bank connection or auto allocation. */
final class WorkspaceVehicleBankPayments
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceVehicleBankFinancing $financing,private FinancialAccountLedger $ledger,private VehicleBankPaymentEvidence $evidence,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a): void
    {
        if(!$a->allows('vehicle.view')||!$a->allows('financing.payment_record'))throw new AccessDeniedHttpException('Explicit financing payment authority is required.');
    }
    private function actualTime(mixed $v): \DateTimeImmutable
    {
        if(!is_string($v)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$v))throw new UnprocessableEntityHttpException('Use an explicit-offset actual payment time.');
        $text=str_ends_with($v,'Z')?substr($v,0,-1).'+00:00':$v;$at=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$at||$at->format('Y-m-d\TH:i:sP')!==$text||$at>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a real time that has already occurred.');$at=$at->setTimezone(new \DateTimeZone('UTC'));if((int)$at->format('Y')<1000||(int)$at->format('Y')>9999)throw new UnprocessableEntityHttpException('Payment time is outside storage limits.');return $at;
    }
    private function input(Request $r,bool $saving=false): array
    {
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{')||array_diff(array_keys($d),array_merge(['expectedScheduleVersion','accountId','amount','paidAt'],$saving?['reviewedProposal','requestKey','reason','confirmedActualPayment']:[]))||!is_int($d['expectedScheduleVersion']??null)||$d['expectedScheduleVersion']<1||!is_int($d['accountId']??null)||$d['accountId']<1)throw new UnprocessableEntityHttpException('Use the current schedule version and source account.');
        $d['amount']=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['amount']??null,false));if(WorkspacePricingMoney::cents($d['amount'],false)<=0)throw new UnprocessableEntityHttpException('Use a positive actual early-payment amount.');$d['paidAt']=$this->actualTime($d['paidAt']??null);
        if($saving){if(($d['confirmedActualPayment']??null)!==true||!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000||!is_array($d['reviewedProposal']??null)||array_is_list($d['reviewedProposal'])||strlen(json_encode($d['reviewedProposal']))>128000)throw new UnprocessableEntityHttpException('Confirm the actual payment with reviewed proposal, request key and reason.');$d['reason']=trim($d['reason']);}return $d;
    }

    private function account(WorkspaceAccess $a,int $id,bool $active=true): FinancialAccount
    {
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if(!$account)throw new NotFoundHttpException('Financing source account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($active&&$account->isArchived())throw new ConflictHttpException('Reactivate the account before a new financing payment.');
        return $account;
    }
    private function proposal(WorkspaceAccess $a,int $id,array $d): array
    {
            [$f,$version]=$this->financing->paymentSource($a,$id,true);$schedule=$version->data();if($schedule['version']!==$d['expectedScheduleVersion'])throw new ConflictHttpException('Review the current bank schedule.');
            $account=$this->account($a,$d['accountId']);
            $balance=$this->ledger->balances([$account],$a,true)[$account->getId()]['recordedBalance'];$amount=WorkspacePricingMoney::cents($d['amount'],false);$state=$this->evidence->state($f,$version,$a,true);$obligation=WorkspacePricingMoney::cents($state['outstandingBankObligation'],false);
            if($amount>$obligation)throw new ConflictHttpException('The payment exceeds current recorded bank obligations.');if($d['paidAt']<$account->getOpenedAt()||WorkspacePricingMoney::cents($balance)<$amount)throw new ConflictHttpException('Review the source account funds and opening time.');
            $visible=$a->allows('report.financial_view')&&!$account->getSharedBank();
            return ['financingId'=>$f->getId(),'vehicleId'=>$f->getVehicleId(),'vehicleRegistration'=>$schedule['vehicleRegistration'],'companyId'=>$a->membership->getCompany()->getId(),'agencyId'=>$a->bureau->getId(),'sourcePaymentSequence'=>$state['paymentSequence'],'sourceScheduleVersion'=>$schedule['version'],'sourceAccountId'=>$account->getId(),'sourceAccountVersion'=>$account->getStateVersion(),'amount'=>$d['amount'],'paidAt'=>$d['paidAt']->format(DATE_ATOM),'currentBankObligation'=>$state['outstandingBankObligation'],'proposedRemainingBankObligation'=>WorkspacePricingMoney::format($obligation-$amount),'accountBalance'=>$visible?$balance:null,'proposedAccountBalance'=>$visible?WorkspacePricingMoney::format(WorkspacePricingMoney::cents($balance)-$amount):null,'accountBalanceHidden'=>!$visible,'awaitingBankScheduleUpdate'=>true,'automaticInstallmentAllocation'=>false,'installmentsChanged'=>false,'financingClosed'=>false,'advisoryOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00','newOperatingExpense'=>'0.00'];
    }
    private function locked(Utilisateur $user,Request $request,callable $work): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();
        return $this->em->getConnection()->transactional(function()use($a,$company,$agency,$user,$work):array{
            $this->resolver->lockSharedBanks($a);$this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$a=$this->resolver->resolve($user,$company,$agency);$this->authorize($a);return $work($a);
        });
    }
    public function preview(Utilisateur $user,Request $request,int $id): array
    {
        $d=$this->input($request);return $this->locked($user,$request,fn(WorkspaceAccess $a):array=>$this->proposal($a,$id,$d));
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $d=$this->input($request,true);
        return $this->em->wrapInTransaction(fn():array=>$this->locked($user,$request,function(WorkspaceAccess $a)use($user,$id,$d):array{
            [$f,$v]=$this->financing->paymentSource($a,$id,true);
            $old=$this->em->getRepository(VehicleBankPayment::class)->findOneBy(['companyId'=>$f->getCompanyId(),'bureauId'=>$f->getAgencyId(),'requestKey'=>$d['requestKey']]);
            if($old){if(!$old->matches($id,$d))throw new ConflictHttpException('This key identifies another financing payment.');$this->evidence->reviewLoan($f,$a,true);$account=$this->account($a,$d['accountId'],false);$this->ledger->balances([$account],$a,true);return $old->data();}
            $p=$this->proposal($a,$id,$d);if(!JsonSnapshotEquality::same($p,$d['reviewedProposal']))throw new ConflictHttpException('The payment, bank table or account funds changed; review again.');
            $account=$this->account($a,$d['accountId']);$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$entry=FinancialAccountEntry::vehicleBankPayment($account,$user->getId(),$id,$d,$at);$proof=new VehicleBankPayment($f,$v,$account,$entry,$user->getId(),$p['sourcePaymentSequence']+1,$d,$at);$this->em->persist($entry);$this->em->persist($proof);$this->em->flush();
            $this->evidence->state($f,$v,$a,true);$this->ledger->balances([$account],$a,true);$this->activity->logCreate('VehicleBankPayment',$proof->getId(),$proof->data(),$a->bureau);return $proof->data();
        }));
    }

    private function historicalPayment(VehicleBankPayment $payment): array
    {
        $d=$payment->data();$d['recordedCashMovement']=$d['newCashMovement'];$d['awaitingBankScheduleUpdateAtPayment']=$d['awaitingBankScheduleUpdate'];$d['financingClosedAtPayment']=$d['financingClosed'];unset($d['newCashMovement'],$d['paymentRecorded'],$d['awaitingBankScheduleUpdate'],$d['financingClosed']);return $d;
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        return $this->em->getConnection()->transactional(fn():array=>$this->historySnapshot($user,$request,$id));
    }
    private function historySnapshot(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);[$f,$v]=$this->financing->paymentHistorySource($a,$id);$raw=$request->query->all();$page=$raw['page']??'1';$limit=$raw['limit']??'20';
        if(array_diff(array_keys($raw),['page','limit'])||!is_string($page)||!preg_match('/\A[1-9][0-9]{0,5}\z/',$page)||!is_string($limit)||!preg_match('/\A[1-9][0-9]?\z/',$limit)||(int)$limit>50)throw new UnprocessableEntityHttpException('Use a positive page and limit up to 50.');
        $state=$this->evidence->state($f,$v,$a);$query=$this->em->getRepository(VehicleBankPayment::class)->createQueryBuilder('p')->where('p.financing=:f AND p.companyId=:company AND p.bureauId=:agency')->setParameter('f',$f)->setParameter('company',$f->getCompanyId())->setParameter('agency',$f->getAgencyId());
        $total=(int)(clone $query)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();$rows=$query->orderBy('p.sequenceNumber','DESC')->setFirstResult(((int)$page-1)*(int)$limit)->setMaxResults((int)$limit)->getQuery()->getResult();
        return ['financingId'=>$id,'items'=>array_map($this->historicalPayment(...),$rows),'page'=>(int)$page,'limit'=>(int)$limit,'total'=>$total,'currentRepayment'=>$state,'readOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
    }
    public function detail(Utilisateur $user,Request $request,int $id,int $paymentId): array
    {
        return $this->em->getConnection()->transactional(fn():array=>$this->detailSnapshot($user,$request,$id,$paymentId));
    }
    private function detailSnapshot(Utilisateur $user,Request $request,int $id,int $paymentId): array
    {
        $a=$this->context->selectedAgency($user,$request);[$f,$v]=$this->financing->paymentHistorySource($a,$id);$payment=$this->em->getRepository(VehicleBankPayment::class)->findOneBy(['id'=>$paymentId,'financing'=>$f,'companyId'=>$f->getCompanyId(),'bureauId'=>$f->getAgencyId()]);if(!$payment)throw new NotFoundHttpException('Financing payment not found.');
        return ['payment'=>$this->historicalPayment($payment),'currentRepayment'=>$this->evidence->state($f,$v,$a),'readOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00'];
    }
}
