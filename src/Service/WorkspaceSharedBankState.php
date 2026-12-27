<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,Bureau,FinancialAccount,FinancialAccountStateChange,SharedBankAccount,SharedBankStateChange,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\{ArrayParameterType,LockMode};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceSharedBankState
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private ActivityLogService $activity) {}
    private function visibility(WorkspaceAccess $access,int $bankId,bool $lock): void
    {
        if(!$access->allows('report.financial_view'))throw new AccessDeniedHttpException('Financial visibility is required.');
        $enabled=$this->em->getConnection()->fetchOne('SELECT g.enabled FROM shared_bank_access g JOIN company_membership m ON m.id=g.membership_id JOIN shared_bank_account b ON b.id=g.bank_id WHERE g.bank_id=? AND m.id=? AND m.active=1 AND m.company_id=? AND b.company_id=m.company_id'.($lock?' FOR UPDATE':''),[$bankId,$access->membership->getId(),$access->membership->getCompany()->getId()]);
        if(!$enabled)throw new AccessDeniedHttpException('Explicit full bank visibility is required.');
    }
    private function source(WorkspaceAccess $access,int $id,bool $lock): SharedBankAccount
    {
        $query=$this->em->getRepository(SharedBankAccount::class)->createQueryBuilder('b')->where('b.id=:id AND b.company=:company')->setParameter('id',$id)->setParameter('company',$access->membership->getCompany())->getQuery();if($lock)$query->setLockMode(LockMode::PESSIMISTIC_WRITE);$bank=$query->getOneOrNullResult();
        if(!$bank)throw new NotFoundHttpException('Shared bank not found.');if($lock)$this->em->refresh($bank,LockMode::PESSIMISTIC_WRITE);
        $channel=$this->em->getConnection()->fetchOne('SELECT id FROM financial_account WHERE shared_bank_id=? AND company_id=? AND bureau_id=?'.($lock?' FOR UPDATE':''),[$id,$access->membership->getCompany()->getId(),$access->bureau->getId()]);
        if($bank->getCompany()->getId()!==$access->membership->getCompany()->getId()||!$channel)throw new NotFoundHttpException('Shared bank not found.');return $bank;
    }
    private function payload(Request $request): array
    {
        try{$data=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($data)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($data),['expectedVersion','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported whole-bank state fields.');
        if(!array_key_exists('expectedVersion',$data))throw new HttpException(428,'Current whole-bank version is required.');
        if(!is_int($data['expectedVersion'])||$data['expectedVersion']<1)throw new UnprocessableEntityHttpException('Use a positive whole-bank version.');
        if(!is_string($data['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$data['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        if(!is_string($data['reason']??null)||trim($data['reason'])===''||mb_strlen($data['reason'])>1000)throw new UnprocessableEntityHttpException('A whole-bank state reason is required.');$data['reason']=trim($data['reason']);return $data;
    }
    public function record(Utilisateur $user,Request $request,int $id,string $action): array
    {
        $access=$this->context->selectedAgency($user,$request);$this->source($access,$id,false);$this->visibility($access,$id,false);$data=$this->payload($request);
        if(!in_array($action,['archive','reactivate'],true))throw new BadRequestHttpException('Unsupported whole-bank action.');
        return $this->em->wrapInTransaction(function()use($user,$access,$id,$action,$data):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($access);$bank=$this->source($access,$id,true);$this->em->refresh($access->membership,LockMode::PESSIMISTIC_WRITE);
            $ids=$bank->definition()['agencyIds'];sort($ids);$current=null;
            foreach($ids as $agencyId){$agency=$this->em->find(Bureau::class,$agencyId,LockMode::PESSIMISTIC_WRITE);if(!$agency)throw new NotFoundHttpException('Linked agency not found.');$this->em->refresh($agency,LockMode::PESSIMISTIC_WRITE);
                $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$access->membership,'bureau'=>$agency]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$scope=$this->resolver->resolve($user,$access->membership->getCompany()->getId(),$agencyId);
                if(!$scope->allows('report.financial_view')||!$scope->allows('financial.account_manage_state'))throw new AccessDeniedHttpException('Account state authority is required in every linked agency.');if($agencyId===$access->bureau->getId())$current=$scope;
            }
            if(!$current)throw new NotFoundHttpException('Selected agency is not linked to this bank.');$this->visibility($current,$id,true);$balance=$this->ledger->sharedBalance($bank,$current,true);
            $existing=$this->em->getRepository(SharedBankStateChange::class)->createQueryBuilder('s')->where('s.companyId=:company AND s.requestKey=:key')->setParameter('company',$bank->getCompany()->getId())->setParameter('key',$data['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$action,$data))return $existing->data();throw new ConflictHttpException('This key identifies another whole-bank state change.');}
            if($balance['bankVersion']!==$data['expectedVersion']||($action==='archive')===($balance['status']==='archived'))throw new ConflictHttpException('Use the current whole-bank state and version.');
            if(WorkspacePricingMoney::cents($balance['recordedBankBalance'])!==0)throw new ConflictHttpException('Settle actual bank funds to zero before changing whole-bank state.');
            $pending=$this->em->getConnection()->fetchOne('SELECT e.id FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id WHERE a.shared_bank_id=? AND e.occurred_at>? LIMIT 1 FOR UPDATE',[$id,gmdate('Y-m-d H:i:s')]);if($pending)throw new ConflictHttpException('Resolve pending or future shared bank movements first.');
            $channels=$this->em->getRepository(FinancialAccount::class)->findBy(['sharedBank'=>$bank],['id'=>'ASC']);$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$proofs=[];
            foreach($channels as $channel){$this->em->refresh($channel,LockMode::PESSIMISTIC_WRITE);$childData=['expectedVersion'=>$channel->getStateVersion(),'requestKey'=>'sb:'.hash('sha256',$id.':'.$data['requestKey']),'reason'=>$data['reason']];$proof=new FinancialAccountStateChange($channel,$user->getId(),$action,$childData,$at);$this->em->persist($proof);$proofs[$channel->getId()]=[$channel,$proof];}
            $this->em->flush();$stateIds=[];foreach($proofs as $channelId=>[$channel,$proof]){$channel->recordStateChange($proof);$stateIds[$channelId]=$proof->getId();}
            $event=new SharedBankStateChange($bank,$user->getId(),$action,$data,$stateIds,$at);$this->em->persist($event);$this->em->flush();$this->activity->logCreate('SharedBankStateChange',$event->getId(),$event->data(),$current->bureau);return $event->data();
        });
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        $access=$this->context->selectedAgency($user,$request);return $this->em->getConnection()->transactional(function()use($access,$request,$id):array{
            $bank=$this->source($access,$id,false);$this->visibility($access,$id,false);$balance=$this->ledger->sharedBalance($bank,$access);
            $query=$this->em->getRepository(SharedBankStateChange::class)->createQueryBuilder('s')->where('s.bank=:bank')->setParameter('bank',$bank);$total=(int)(clone $query)->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
            $rows=$query->orderBy('s.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['bank'=>$bank->data()+$balance,'data'=>array_map(fn(SharedBankStateChange $s)=>$s->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
}
