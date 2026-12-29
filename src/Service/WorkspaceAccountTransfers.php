<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership,Bureau,FinancialAccount,FinancialAccountEntry,FinancialAccountTransfer,Depense,PaiementDepense,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use App\Enum\{StatusEnum,PaymentMethodEnum,PaymentTypeEnum};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceAccountTransfers
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private ActivityLogService $activity,private WorkspaceRentalPolicies $policies,private WorkspaceCalendarRange $calendar) {}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        if(!$a->allows('report.financial_view')||($write&&!$a->allows('financial.transfer_record')))throw new AccessDeniedHttpException('Account transfer permission is required.');
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['sourceAccountId','targetAccountId','requestKey','amount','transferredAt','reason','confirmedActualTransfer','bankFeeAmount']))throw new UnprocessableEntityHttpException('Unsupported transfer fields.');
        foreach(['sourceAccountId','targetAccountId'] as $key)if(!is_int($d[$key]??null)||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive account IDs are required.');
        if($d['sourceAccountId']===$d['targetAccountId'])throw new UnprocessableEntityHttpException('Choose two distinct accounts.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A transfer reason is required.');$d['reason']=trim($d['reason']);
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0||($d['confirmedActualTransfer']??null)!==true)throw new UnprocessableEntityHttpException('Confirm a positive actual transfer.');$d['amount']=WorkspacePricingMoney::format($amount);$d['bankFeeAmount']=WorkspacePricingMoney::format(WorkspacePricingMoney::cents(array_key_exists('bankFeeAmount',$d)?$d['bankFeeAmount']:'0.00',false));
        if(!is_string($d['transferredAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['transferredAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset transfer time.');
        $text=str_ends_with($d['transferredAt'],'Z')?substr($d['transferredAt'],0,-1).'+00:00':$d['transferredAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid past transfer time.');$d['transferredAt']=$date->setTimezone(new \DateTimeZone('UTC'));
        if((int)$d['transferredAt']->format('Y')<1000||(int)$d['transferredAt']->format('Y')>9999)throw new UnprocessableEntityHttpException('Transfer time is outside storage limits.');return $d;
    }
    public function record(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);if($d['bankFeeAmount']!=='0.00'&&!$a->allows('expense.record'))throw new AccessDeniedHttpException('Bank fee expense recording permission is required.');
        return $this->em->wrapInTransaction(function()use($user,$a,$d):array{
            [$current,$targetAccess,$byId]=$this->lockedAccounts($user,$a,$d);
            if($d['bankFeeAmount']!=='0.00'&&!$current->allows('expense.record'))throw new AccessDeniedHttpException('Bank fee expense recording permission is required.');
            $source=$byId[$d['sourceAccountId']];$target=$byId[$d['targetAccountId']];
            if($source->getSharedBank()&&$source->getSharedBank()->getId()===$target->getSharedBank()?->getId())throw new ConflictHttpException('Choose different physical accounts, not two channels of the same shared bank.');
            $balances=$current->bureau->getId()===$targetAccess->bureau->getId()?$this->ledger->balances([$source,$target],$current,true):$this->ledger->balances([$source],$current,true)+$this->ledger->balances([$target],$targetAccess,true);
            $existing=$this->em->getRepository(FinancialAccountTransfer::class)->createQueryBuilder('t')->where('t.bureauId=:agency AND t.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($d,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This key identifies a different account transfer.');}
            $source=$byId[$d['sourceAccountId']];$target=$byId[$d['targetAccountId']];$amount=WorkspacePricingMoney::cents($d['amount'],false);$fee=WorkspacePricingMoney::cents($d['bankFeeAmount'],false);$debit=$amount+$fee;
            if($d['transferredAt']<$source->getOpenedAt()||$d['transferredAt']<$target->getOpenedAt())throw new ConflictHttpException('Transfer predates an account opening.');
            if($debit>WorkspacePricingMoney::MAX||WorkspacePricingMoney::cents($balances[$source->getId()]['recordedBalance'])<$debit||WorkspacePricingMoney::cents($balances[$target->getId()]['recordedBalance'])>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Review available funds and destination balance limits.');
            $at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$out=FinancialAccountEntry::accountTransfer($source,$user->getId(),$d,false,$at);$in=FinancialAccountEntry::accountTransfer($target,$user->getId(),$d,true,$at);
            $expense=null;$feePayment=null;$feeEntry=null;
            if($fee>0){
                $expense=(new Depense())->setBureau($current->bureau)->setTypeDepense('frais_bancaires')->setDescription($d['reason'])->setMontant($d['bankFeeAmount'])->setMontantPaye($d['bankFeeAmount'])->setStatut(StatusEnum::PAYEE)->setDateDebut($d['transferredAt'])->setDatePaiement($d['transferredAt'])->setCreePar($user)->setCreeAu($at);
                $feePayment=(new PaiementDepense())->setDepense($expense)->setMontant($d['bankFeeAmount'])->setDatePaiement($d['transferredAt'])->setNote($d['reason'])->setPaymentType(PaymentTypeEnum::INITIAL)->setPaymentMethod($source->getKind()==='cash'?PaymentMethodEnum::CASH:PaymentMethodEnum::BANK_TRANSFER)->setCreePar($user)->setCreeAu($at);
                $feeEntry=FinancialAccountEntry::transferBankFee($source,$user->getId(),$d,$at);$this->em->persist($expense);$this->em->persist($feePayment);$this->em->persist($feeEntry);
            }
            $proof=new FinancialAccountTransfer($source,$target,$out,$in,$user->getId(),$d,$at,$expense,$feePayment,$feeEntry);$this->em->persist($out);$this->em->persist($in);$this->em->persist($proof);$this->em->flush();
            $this->activity->logCreate('FinancialAccountTransfer',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,bool $exportAll=false): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);
        if($exportAll){if(!$a->allows('list.export'))throw new AccessDeniedHttpException('Transfer export permission is required.');if(array_diff(array_keys($request->query->all()),['dateFrom','dateTo']))throw new UnprocessableEntityHttpException('Export includes all matching transfers; omit pagination and unsupported filters.');}
        $query=$request->query->all();$range=null;
        if(array_key_exists('timezone',$query))throw new UnprocessableEntityHttpException('The transfer calendar uses the workspace timezone.');
        if(array_key_exists('dateFrom',$query)||array_key_exists('dateTo',$query))$range=$this->calendar->parse($query,$this->policies->availabilityValues($a)['timezone']);
        return $this->em->getConnection()->transactional(function()use($a,$request,$range,$exportAll):array{
            $q=$this->em->getRepository(FinancialAccountTransfer::class)->createQueryBuilder('t')->where('t.companyId=:company AND (t.bureauId=:agency OR t.targetBureauId=:agency)')->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
            if($range!==null){if($range['fromUtc']!==null)$q->andWhere('t.transferredAt>=:fromUtc')->setParameter('fromUtc',$range['fromUtc']);if($range['toExclusiveUtc']!==null)$q->andWhere('t.transferredAt<:toUtc')->setParameter('toUtc',$range['toExclusiveUtc']);}
            $total=(int)(clone $q)->select('COUNT(t.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
            if($exportAll){if($total>ScopedTableDocument::MAX_ROWS)throw new \Symfony\Component\HttpKernel\Exception\HttpException(413,'Narrow filters to export at most 100 transfers.');$page=1;$limit=max(1,$total);}
            $rows=$q->orderBy('t.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();$ids=[];
            foreach($rows as $row){$data=$row->data();$ids[]=$data['sourceAccountId'];$ids[]=$data['targetAccountId'];}
            if($ids){$ids=array_values(array_unique($ids));$accounts=$this->em->getRepository(FinancialAccount::class)->findBy(['id'=>$ids]);if(count($accounts)!==count($ids))throw new ConflictHttpException('Transfer account evidence is missing.');$this->ledger->reconcileCompanyAccounts($accounts,$a);}
            return ['data'=>array_map(fn(FinancialAccountTransfer $t)=>$t->dataForAgency($a->bureau->getId()),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]]+($range!==null?['calendar'=>array_intersect_key($range,array_flip(['dateFrom','dateTo','timezone']))]:[])+($exportAll?['context'=>['company'=>$a->membership->getCompany()->getNom(),'agency'=>$a->bureau->getNom(),'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)]]:[]);
        });
    }
    private function lockedAccounts(Utilisateur $user,WorkspaceAccess $access,array $data): array
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($access);
        $company=$access->membership->getCompany()->getId();$ids=[$data['sourceAccountId'],$data['targetAccountId']];sort($ids);
        $query=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id IN (:ids) AND a.companyId=:company')->setParameter('ids',$ids)->setParameter('company',$company);
        // Discover immutable posting agencies before taking their ordered locks.
        $snapshot=(clone $query)->select('a.id','IDENTITY(a.bureau) AS agency')->getQuery()->getArrayResult();
        if(count($snapshot)!==2)throw new NotFoundHttpException('Transfer account not found.');
        $expected=[];foreach($snapshot as $row)$expected[(int)$row['id']]=(int)$row['agency'];
        if($expected[$data['sourceAccountId']]!==$access->bureau->getId())throw new NotFoundHttpException('Source account is outside the selected agency.');
        $agencyIds=array_values(array_unique($expected));sort($agencyIds);$agencies=[];
        foreach($agencyIds as $id){$agency=$this->em->find(Bureau::class,$id,LockMode::PESSIMISTIC_WRITE);if(!$agency)throw new NotFoundHttpException('Transfer agency not found.');$this->em->refresh($agency,LockMode::PESSIMISTIC_WRITE);$agencies[$id]=$agency;}
        $this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);$contexts=[];
        foreach($agencies as $id=>$agency){$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$agency]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$scope=$this->resolver->resolve($user,$company,$id);$this->authorize($scope,true);$contexts[$id]=$scope;}
        $accounts=$query->orderBy('a.id','ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
        if(count($accounts)!==2)throw new NotFoundHttpException('Transfer account not found.');$byId=[];
        foreach($accounts as $account){$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($account->getCompanyId()!==$company||$account->getBureau()->getId()!==$expected[$account->getId()])throw new NotFoundHttpException('Transfer account not found.');$byId[$account->getId()]=$account;}
        return [$contexts[$access->bureau->getId()],$contexts[$expected[$data['targetAccountId']]],$byId];
    }
    public function options(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$company=$a->membership->getCompany()->getId();$ids=[];
        foreach($this->resolver->agencies($user,$company) as $agency){$scope=$this->resolver->resolve($user,$company,$agency->getId());if($scope->allows('financial.transfer_record')&&$scope->allows('report.financial_view'))$ids[]=$agency->getId();}
        $q=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.companyId=:company AND a.bureau IN (:agencies) AND a.archivedAt IS NULL')->setParameter('company',$company)->setParameter('agencies',$ids);
        if($request->query->has('sourceAccountId')){
            $id=$request->query->getInt('sourceAccountId');if($id<1)throw new BadRequestHttpException('Use a positive source account ID.');$source=$this->em->getRepository(FinancialAccount::class)->findOneBy(['id'=>$id,'bureau'=>$a->bureau,'companyId'=>$company]);if(!$source)throw new NotFoundHttpException('Source account not found.');
            $q->andWhere('a.id<>:source')->setParameter('source',$id);if($source->getSharedBank())$q->andWhere('(a.sharedBank IS NULL OR a.sharedBank<>:bank)')->setParameter('bank',$source->getSharedBank());
        }
        $total=(int)(clone $q)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $rows=$q->select('a.id','a.name','a.kind','IDENTITY(a.bureau) AS agencyId','IDENTITY(a.sharedBank) AS sharedBankId')->orderBy('a.id','ASC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getArrayResult();
        return ['data'=>$rows,'sourceAgencyId'=>$a->bureau->getId(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
    }
}
