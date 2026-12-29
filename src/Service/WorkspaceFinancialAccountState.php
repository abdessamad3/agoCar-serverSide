<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,FinancialAccount,FinancialAccountStateChange,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceFinancialAccountState
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private ActivityLogService $activity,private CashReviewHistory $cashReviews,private CashSettlementHistory $cashSettlements){}
    private function authorize(WorkspaceAccess $a,bool $write): void{if(!$a->allows('report.financial_view')||($write&&!$a->allows('financial.account_manage_state')))throw new AccessDeniedHttpException('Account archive/reactivation permission is required.');}
    private function source(WorkspaceAccess $a,int $id,bool $lock): FinancialAccount
    {
        $q=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$account=$q->getOneOrNullResult();if(!$account)throw new NotFoundHttpException('Financial account not found.');if($lock)$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($account->getCompanyId()!==$a->membership->getCompany()->getId()||$account->getBureau()->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Financial account not found.');if($account->getSharedBank())throw new ConflictHttpException('Shared bank lifecycle must be managed as a whole.');return $account;
    }
    public function record(Utilisateur $user,Request $request,int $id,string $action): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported account state fields.');if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'Current account version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1)throw new UnprocessableEntityHttpException('A positive account version is required.');if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('An account state reason is required.');$d['reason']=trim($d['reason']);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$action,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);
            $account=$this->source($current,$id,true);$balance=$this->ledger->balances([$account],$current,true)[$id]['recordedBalance'];
            $q=$this->em->getRepository(FinancialAccountStateChange::class)->createQueryBuilder('s')->where('s.bureauId=:agency AND s.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE);$existing=$q->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$current->membership->getCompany()->getId(),$current->bureau->getId(),$action,$d))return $existing->data();throw new ConflictHttpException('This key identifies another account state change.');}
            if($account->getStateVersion()!==$d['expectedVersion']||($action==='archive')===$account->isArchived())throw new ConflictHttpException('Use the current account state and version.');
            if(WorkspacePricingMoney::cents($balance)!==0)throw new ConflictHttpException('Settle the actual recorded balance to zero before changing account state.');
            if($action==='archive'&&$account->getKind()==='cash'){
                $review=$this->cashReviews->inspect($account,$current,true);$settlements=$this->cashSettlements->inspect($account,$current,true);if($review['latestDifference']!=='0.00'&&!in_array($review['previousReviewId'],$settlements['approvedReviewIds'],true))throw new ConflictHttpException('Review the unresolved cash count difference before archiving this account.');if($settlements['pendingIds'])throw new ConflictHttpException('Resolve pending cash settlement requests before archiving this account.');
            }
            $pending=$this->em->getConnection()->fetchOne('SELECT id FROM financial_account_entry WHERE account_id=? AND occurred_at>? LIMIT 1 FOR UPDATE',[$id,gmdate('Y-m-d H:i:s')]);if($pending)throw new ConflictHttpException('Resolve pending or future account movements first.');
            $proof=new FinancialAccountStateChange($account,$user->getId(),$action,$d);$this->em->persist($proof);$this->em->flush();$account->recordStateChange($proof);$this->em->flush();$this->activity->logCreate('FinancialAccountStateChange',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function history(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{
            $account=$this->source($a,$id,false);$this->ledger->balances([$account],$a);$q=$this->em->getRepository(FinancialAccountStateChange::class)->createQueryBuilder('s')->where('s.account=:account AND s.companyId=:company AND s.bureauId=:agency')->setParameter('account',$account)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(s.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('s.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['account'=>$account->data(),'data'=>array_map(fn(FinancialAccountStateChange $s)=>$s->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
}
