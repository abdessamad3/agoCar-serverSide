<?php
declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership, Bureau, CompanyMembership, FinancialAccount, FinancialAccountEntry, SharedBankAccess, SharedBankAccount, Utilisateur};
use App\Security\Workspace\{WorkspaceAccess, WorkspaceAccessResolver, WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, BadRequestHttpException, ConflictHttpException, NotFoundHttpException, UnprocessableEntityHttpException};

final class WorkspaceSharedBanks
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context,
        private WorkspaceAccessResolver $resolver, private WorkspaceFinancialAccounts $accounts,
        private FinancialAccountLedger $ledger, private ActivityLogService $activity, private SharedBankStateHistory $states) {}

    private function json(Request $request, array $keys): array
    {
        try { $d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR); }
        catch(\JsonException) { throw new BadRequestHttpException('Invalid JSON.'); }
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),$keys))throw new UnprocessableEntityHttpException('Unsupported shared bank fields.'); return $d;
    }
    private function authorize(WorkspaceAccess $a): void
    {
        if(!$a->allows('report.financial_view'))throw new AccessDeniedHttpException('Financial visibility is required.');
    }
    private function channel(WorkspaceAccess $a,int $id,bool $lock=false): FinancialAccount
    {
        $query=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.sharedBank=:id AND a.companyId=:company AND a.bureau=:agency')
            ->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau)->getQuery();
        if($lock)$query->setLockMode(LockMode::PESSIMISTIC_WRITE);$channel=$query->getOneOrNullResult();if($channel&&$lock)$this->em->refresh($channel,LockMode::PESSIMISTIC_WRITE);
        if(!$channel||$channel->getSharedBank()->getCompany()->getId()!==$a->membership->getCompany()->getId())throw new NotFoundHttpException('Shared bank not found.'); return $channel;
    }
    private function full(WorkspaceAccess $a,int $id): bool
    {
        return (bool)$this->em->getConnection()->fetchOne('SELECT g.enabled FROM shared_bank_access g JOIN company_membership m ON m.id=g.membership_id JOIN shared_bank_account b ON b.id=g.bank_id WHERE g.bank_id=? AND m.id=? AND m.active=1 AND m.company_id=? AND b.company_id=m.company_id',[$id,$a->membership->getId(),$a->membership->getCompany()->getId()]);
    }
    public function create(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        $raw=$this->json($request,['requestKey','name','openingAmount','openedAt','reason','agencyIds']);
        $ids=$raw['agencyIds']??null;
        if(!is_array($ids)||!array_is_list($ids)||count($ids)<2||count($ids)>100)throw new UnprocessableEntityHttpException('Choose 2–100 different company agencies.');
        foreach($ids as $id)if(!is_int($id)||$id<1)throw new UnprocessableEntityHttpException('Use positive agency IDs.');
        if(count(array_unique($ids))!==count($ids)||!in_array($a->bureau->getId(),$ids,true))throw new UnprocessableEntityHttpException('Include the selected agency once.');sort($ids);
        unset($raw['agencyIds']);$raw['kind']='bank';
        $d=$this->accounts->openingDefinition(Request::create('/shared-bank','POST',content:json_encode($raw)));
        $definition=$d;$definition['openedAt']=$d['openedAt']->format(DATE_ATOM);$definition['agencyIds']=$ids;$definition['openingAgencyId']=$a->bureau->getId();
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$definition,$ids):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);
            $this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $agencies=[];
            foreach($ids as $id){$agency=$this->em->find(Bureau::class,$id,LockMode::PESSIMISTIC_WRITE);if(!$agency)throw new NotFoundHttpException('Company agency not found.');$this->em->refresh($agency,LockMode::PESSIMISTIC_WRITE);
                $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$agency]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
                $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$id);
                if(!$current->allows('financial.account_open')||!$current->allows('report.financial_view'))throw new AccessDeniedHttpException('Account opening authority is required in every linked agency.');$agencies[]=$agency;
            }
            $existing=$this->em->getRepository(SharedBankAccount::class)->createQueryBuilder('b')->where('b.company=:company AND b.requestKey=:key')->setParameter('company',$a->membership->getCompany())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->getActorUserId()!==$user->getId()||!$existing->matches($definition))throw new ConflictHttpException('This key identifies another shared bank.');$this->ledger->sharedBalance($existing,$a,true);return $existing->data()+['accountId'=>$this->channel($a,$existing->getId(),true)->getId()];}
            $bank=new SharedBankAccount($a->membership->getCompany(),$user->getId(),$definition);$this->em->persist($bank);$this->em->flush();
            $selected=null;foreach($agencies as $agency){$data=$d;$data['requestKey']='shared-bank-'.$bank->getId().'-'.$agency->getId();$data['sharedBank']=$bank;$data['openingAmount']=$agency->getId()===$a->bureau->getId()?$d['openingAmount']:'0.00';
                $channel=new FinancialAccount($agency,$bank->getCompany()->getId(),$user->getId(),$data);$this->em->persist($channel);$this->em->persist(new FinancialAccountEntry($channel,$user->getId()));if($agency->getId()===$a->bureau->getId())$selected=$channel;
            }$this->em->flush();$this->activity->logCreate('SharedBankAccount',$bank->getId(),$definition,$a->bureau);
            return $bank->data()+['accountId'=>$selected->getId()];
        });
    }
    public function listing(Utilisateur $user,Request $request): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        return $this->em->getConnection()->transactional(function()use($a,$request):array{
        $q=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->select('a','b')->innerJoin('a.sharedBank','b')->where('a.bureau=:agency AND a.companyId=:company AND b.company=:company')->setParameter('agency',$a->bureau)->setParameter('company',$a->membership->getCompany()->getId());
        $status=$request->query->getString('status','active');if(!in_array($status,['active','archived','all'],true))throw new BadRequestHttpException('Invalid shared bank status.');if($status!=='all')$q->andWhere($status==='active'?'a.archivedAt IS NULL':'a.archivedAt IS NOT NULL');
        $total=(int)(clone $q)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $rows=$q->orderBy('b.id','ASC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data'=>array_map(fn(FinancialAccount $c)=>$c->getSharedBank()->data()+$this->states->review($c->getSharedBank())+['accountId'=>$c->getId(),'fullVisibility'=>$this->full($a,$c->getSharedBank()->getId())],$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
    public function show(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        return $this->em->getConnection()->transactional(function()use($a,$id):array{
            $channel=$this->channel($a,$id);$bank=$channel->getSharedBank();
            if(!$this->full($a,$id))return $bank->data()+$this->states->review($bank)+['accountId'=>$channel->getId(),'visibility'=>'agency_movements','balanceVisible'=>false,'agencyId'=>$a->bureau->getId()];
            return $bank->data()+$this->ledger->sharedBalance($bank,$a)+['visibility'=>'full_bank','balanceVisible'=>true];
        });
    }
    public function entries(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a);
        return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{
            $channel=$this->channel($a,$id);$bank=$channel->getSharedBank();$full=$this->full($a,$id);
            if($full)$this->ledger->sharedBalance($bank,$a);else $this->ledger->balances([$channel],$a);
            $q=$this->em->getRepository(FinancialAccountEntry::class)->createQueryBuilder('e')->innerJoin('e.account','a')->where('a.sharedBank=:bank AND e.companyId=:company')->setParameter('bank',$bank)->setParameter('company',$bank->getCompany()->getId());
            if(!$full)$q->andWhere("e.account=:account AND e.bureauId=:agency AND e.kind NOT IN ('opening_balance','opening_correction')")->setParameter('account',$channel)->setParameter('agency',$a->bureau->getId());
            $total=(int)(clone $q)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
            $rows=$q->orderBy('e.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
            return ['bankId'=>$id,'visibility'=>$full?'full_bank':'agency_movements','data'=>array_map(fn(FinancialAccountEntry $e)=>$e->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
    public function provision(Utilisateur $actor,Request $request,int $companyId,int $bankId,int $memberId): array
    {
        $d=$this->json($request,['enabled','expectedVersion','reason']);if(!is_bool($d['enabled']??null)||!is_int($d['expectedVersion']??null)||$d['expectedVersion']<0||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use enabled, current version and a reason.');
        return $this->em->wrapInTransaction(function()use($actor,$d,$companyId,$bankId,$memberId):array{
            $this->em->refresh($actor,LockMode::PESSIMISTIC_WRITE);if(!$actor->isActif()||!in_array('ROLE_PLATFORM_ADMIN',$actor->getRoles(),true))throw new AccessDeniedHttpException('Platform authority is required.');
            $bank=$this->em->find(SharedBankAccount::class,$bankId,LockMode::PESSIMISTIC_WRITE);$member=$this->em->find(CompanyMembership::class,$memberId,LockMode::PESSIMISTIC_WRITE);
            if(!$bank||!$member)throw new NotFoundHttpException('Bank or company membership not found.');$this->em->refresh($bank,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($member,LockMode::PESSIMISTIC_WRITE);
            if($bank->getCompany()->getId()!==$companyId||$member->getCompany()->getId()!==$companyId||!$member->isActive())throw new NotFoundHttpException('Bank or company membership not found.');
            $grant=$this->em->getRepository(SharedBankAccess::class)->findOneBy(['bank'=>$bank,'membership'=>$member]);if($grant)$this->em->refresh($grant,LockMode::PESSIMISTIC_WRITE);
            $before=$grant?->data()??['bankId'=>$bankId,'membershipId'=>$memberId,'enabled'=>false,'version'=>0];
            if($before['version']!==$d['expectedVersion'])throw new ConflictHttpException('Use the current shared bank access version.');
            if($before['enabled']===$d['enabled'])return $before;
            $grant??=new SharedBankAccess($bank,$member);$grant->change($d['enabled']);$this->em->persist($grant);$this->em->flush();$after=$grant->data();
            $this->activity->logUpdate('SharedBankAccess',$bankId,$before,$after+['reason'=>trim($d['reason'])]);return $after;
        });
    }
    public function accessConfiguration(Utilisateur $actor,int $companyId,int $bankId,int $memberId): array
    {
        $row=$this->em->getConnection()->fetchAssociative('SELECT actif,roles FROM utilisateur WHERE id=?',[$actor->getId()]);
        if(!$row||!(bool)$row['actif']||!in_array('ROLE_PLATFORM_ADMIN',json_decode($row['roles'],true)??[],true))throw new AccessDeniedHttpException('Platform authority is required.');
        $bank=$this->em->find(SharedBankAccount::class,$bankId);$member=$this->em->find(CompanyMembership::class,$memberId);
        if(!$bank||!$member||$bank->getCompany()->getId()!==$companyId||$member->getCompany()->getId()!==$companyId)throw new NotFoundHttpException('Bank or company membership not found.');
        $grant=$this->em->getRepository(SharedBankAccess::class)->findOneBy(['bank'=>$bank,'membership'=>$member]);
        return $grant?->data()??['bankId'=>$bankId,'membershipId'=>$memberId,'enabled'=>false,'version'=>0];
    }
}
