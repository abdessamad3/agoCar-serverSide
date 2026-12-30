<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,FinancialAccount,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

/** Manual actual-bank-payout proposals; no external bank connection or auto allocation. */
final class WorkspaceVehicleBankPayments
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceVehicleBankFinancing $financing,private FinancialAccountLedger $ledger){}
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
    private function input(Request $r): array
    {
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{')||array_diff(array_keys($d),['expectedScheduleVersion','accountId','amount','paidAt'])||!is_int($d['expectedScheduleVersion']??null)||$d['expectedScheduleVersion']<1||!is_int($d['accountId']??null)||$d['accountId']<1)throw new UnprocessableEntityHttpException('Use the current schedule version and source account.');
        $d['amount']=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['amount']??null,false));if(WorkspacePricingMoney::cents($d['amount'],false)<=0)throw new UnprocessableEntityHttpException('Use a positive actual early-payment amount.');$d['paidAt']=$this->actualTime($d['paidAt']??null);return $d;
    }
    public function preview(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();$d=$this->input($request);
        return $this->em->getConnection()->transactional(function()use($a,$company,$agency,$user,$d,$id):array{
            $this->resolver->lockSharedBanks($a);$this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$a=$this->resolver->resolve($user,$company,$agency);$this->authorize($a);
            [$f,$version]=$this->financing->paymentSource($a,$id,true);$schedule=$version->data();if($schedule['version']!==$d['expectedScheduleVersion'])throw new ConflictHttpException('Review the current bank schedule.');
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$d['accountId'])->setParameter('company',$company)->setParameter('agency',$a->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if(!$account)throw new NotFoundHttpException('Financing source account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($account->isArchived())throw new ConflictHttpException('Reactivate the account before a new financing payment.');
            $balance=$this->ledger->balances([$account],$a,true)[$account->getId()]['recordedBalance'];$amount=WorkspacePricingMoney::cents($d['amount'],false);$obligation=WorkspacePricingMoney::cents($schedule['totalScheduledAmount'],false);
            if($amount>$obligation)throw new ConflictHttpException('The payment exceeds current recorded bank obligations.');if($d['paidAt']<$account->getOpenedAt()||WorkspacePricingMoney::cents($balance)<$amount)throw new ConflictHttpException('Review the source account funds and opening time.');
            $visible=$a->allows('report.financial_view')&&!$account->getSharedBank();
            return ['financingId'=>$f->getId(),'vehicleId'=>$f->getVehicleId(),'vehicleRegistration'=>$schedule['vehicleRegistration'],'companyId'=>$company,'agencyId'=>$agency,'sourceScheduleVersion'=>$schedule['version'],'sourceAccountId'=>$account->getId(),'sourceAccountVersion'=>$account->getStateVersion(),'amount'=>$d['amount'],'paidAt'=>$d['paidAt']->format(DATE_ATOM),'currentBankObligation'=>$schedule['totalScheduledAmount'],'proposedRemainingBankObligation'=>WorkspacePricingMoney::format($obligation-$amount),'accountBalance'=>$visible?$balance:null,'proposedAccountBalance'=>$visible?WorkspacePricingMoney::format(WorkspacePricingMoney::cents($balance)-$amount):null,'accountBalanceHidden'=>!$visible,'awaitingBankScheduleUpdate'=>true,'automaticInstallmentAllocation'=>false,'installmentsChanged'=>false,'financingClosed'=>false,'advisoryOnly'=>true,'paymentRecorded'=>false,'newCashMovement'=>'0.00','newOperatingExpense'=>'0.00'];
        });
    }
}
