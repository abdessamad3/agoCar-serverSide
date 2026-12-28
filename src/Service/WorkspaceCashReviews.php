<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CashReview,FinancialAccount,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};
final class WorkspaceCashReviews
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private CashReviewHistory $history,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a,bool $write): void{if(!$a->allows('report.financial_view')||($write&&!$a->allows('financial.cash_review_record')))throw new AccessDeniedHttpException('Cash review permission is required.');}
    private function source(WorkspaceAccess $a,int $id,bool $lock): FinancialAccount
    {
        $q=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$account=$q->getOneOrNullResult();if(!$account)throw new NotFoundHttpException('Cash account not found.');if($lock)$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($account->getCompanyId()!==$a->membership->getCompany()->getId()||$account->getBureau()->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Cash account not found.');if($account->getKind()!=='cash'||$account->getSharedBank())throw new UnprocessableEntityHttpException('Choose an agency cash account.');return $account;
    }
    private function inspect(FinancialAccount $account,WorkspaceAccess $a,bool $lock): array
    {
        $balance=$this->ledger->balances([$account],$a,$lock)[$account->getId()]['recordedBalance'];$period=$this->history->inspect($account,$a,$lock);if($period['expectedAmount']!==$balance)throw new ConflictHttpException('Cash balance requires reconciliation.');return $period;
    }
    public function preview(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$id):array{$account=$this->source($a,$id,false);$p=$this->inspect($account,$a,false);return ['accountId'=>$id,'reviewVersion'=>$p['reviewVersion'],'expectedEntryId'=>$p['cutoffEntryId'],'previousReviewId'=>$p['previousReviewId'],'previousEntryId'=>$p['previousEntryId'],'movementCount'=>$p['entryCount'],'expectedAmount'=>$p['expectedAmount'],'canRecord'=>!$account->isArchived()&&$a->allows('financial.cash_review_record')];});
    }
    public function record(Utilisateur $user,Request $r,int $id): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,true);
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');if(array_diff(array_keys($d),['expectedReviewVersion','expectedEntryId','countedAmount','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported cash review fields.');
        if(!isset($d['expectedReviewVersion'],$d['expectedEntryId']))throw new HttpException(428,'Current cash review preview is required.');foreach(['expectedReviewVersion','expectedEntryId'] as $key)if(!is_int($d[$key])||$d[$key]<0)throw new UnprocessableEntityHttpException('Use current integer preview versions.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use a valid request key.');$d['countedAmount']=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['countedAmount']??null,false));$reason=$d['reason']??null;if($reason!==null&&(!is_string($reason)||mb_strlen($reason)>1000))throw new UnprocessableEntityHttpException('Use a valid review note.');$d['reason']=$reason===null||trim($reason)===''?null:trim($reason);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$d):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$account=$this->source($current,$id,true);$p=$this->inspect($account,$current,true);
            $old=$this->em->getRepository(CashReview::class)->createQueryBuilder('c')->where('c.bureauId=:agency AND c.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($old){$this->em->refresh($old,LockMode::PESSIMISTIC_WRITE);if(!$old->matches($id,$d))throw new ConflictHttpException('This key identifies another cash count.');return $old->data();}
            if($account->isArchived()||$p['reviewVersion']!==$d['expectedReviewVersion']||$p['cutoffEntryId']!==$d['expectedEntryId'])throw new ConflictHttpException('Refresh the cash preview before recording a new count.');$d['differenceAmount']=WorkspacePricingMoney::format(WorkspacePricingMoney::cents($d['countedAmount'],false)-WorkspacePricingMoney::cents($p['expectedAmount']));if($d['differenceAmount']!=='0.00'&&$d['reason']===null)throw new UnprocessableEntityHttpException('Explain the recorded cash difference.');$review=new CashReview($account,$user->getId(),$d,$p);$this->em->persist($review);$this->em->flush();$this->activity->logCreate('CashReview',$review->getId(),$review->data(),$current->bureau);return $review->data();
        });
    }
    public function listing(Utilisateur $user,Request $r,int $id,?int $reviewId=null): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$r,$id,$reviewId):array{
            $account=$this->source($a,$id,false);$p=$this->inspect($account,$a,false);$page=max(1,$r->query->getInt('page',1));$limit=min(100,max(1,$r->query->getInt('limit',20)));$q=$this->em->getRepository(CashReview::class)->createQueryBuilder('c')->where('c.account=:account AND c.companyId=:company AND c.bureauId=:agency')->setParameter('account',$account)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
            if($reviewId!==null){$review=$q->andWhere('c.id=:id')->setParameter('id',$reviewId)->getQuery()->getOneOrNullResult();if(!$review)throw new NotFoundHttpException('Cash review not found.');$data=$review->data();$entries=array_values(array_filter($p['entries'],fn(array $e)=>$e['id']>$data['previousEntryId']&&$e['id']<=$data['cutoffEntryId']));return ['review'=>$data,'data'=>array_slice($entries,($page-1)*$limit,$limit),'meta'=>['total'=>count($entries),'page'=>$page,'limit'=>$limit]];}
            $rows=$q->orderBy('c.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['accountId'=>$id,'reviewVersion'=>$p['reviewVersion'],'data'=>array_map(fn(CashReview $c)=>$c->data(),$rows),'meta'=>['total'=>$p['reviewVersion'],'page'=>$page,'limit'=>$limit]];
        });
    }
}
