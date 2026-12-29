<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CashReview,CashSettlementDecision,CashSettlementRequest,FinancialAccount,FinancialAccountEntry,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};
final class WorkspaceCashSettlements
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private CashReviewHistory $reviews,private CashSettlementHistory $history,private ActivityLogService $activity,private WorkspaceRentalPolicies $policies,private WorkspaceCalendarRange $calendar){}
    private function authorize(WorkspaceAccess $a,?string $action=null): void{if(!$a->allows('report.financial_view')||($action!==null&&!$a->allows($action)))throw new AccessDeniedHttpException('Cash settlement permission is required.');}
    private function source(WorkspaceAccess $a,int $id,bool $lock): FinancialAccount
    {
        $q=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$account=$q->getOneOrNullResult();if(!$account)throw new NotFoundHttpException('Cash account not found.');if($lock)$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);if($account->getCompanyId()!==$a->membership->getCompany()->getId()||$account->getBureau()->getId()!==$a->bureau->getId())throw new NotFoundHttpException('Cash account not found.');if($account->getKind()!=='cash'||$account->getSharedBank())throw new UnprocessableEntityHttpException('Choose an agency cash account.');return $account;
    }
    private function inspect(FinancialAccount $account,WorkspaceAccess $a,bool $lock): array
    {
        $balance=$this->ledger->balances([$account],$a,$lock)[$account->getId()]['recordedBalance'];$review=$this->reviews->inspect($account,$a,$lock);if($review['expectedAmount']!==$balance)throw new ConflictHttpException('Cash balance requires reconciliation.');return [$review,$this->history->inspect($account,$a,$lock)];
    }
    private function locked(Utilisateur $user,WorkspaceAccess $a,string $action): WorkspaceAccess
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,$action);return $current;
    }
    private function input(Request $r,array $keys,array $versions): array
    {
        try{$d=json_decode($r->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}if(!is_array($d)||!str_starts_with(ltrim($r->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');if(array_diff(array_keys($d),$keys))throw new UnprocessableEntityHttpException('Unsupported settlement fields.');foreach($versions as $key){if(!array_key_exists($key,$d))throw new HttpException(428,'Current cash settlement preview is required.');if(!is_int($d[$key])||$d[$key]<1)throw new UnprocessableEntityHttpException('Use current positive integer versions.');}
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use a valid request key and reason.');$d['reason']=trim($d['reason']);return $d;
    }
    private function projection(array $state,array $period,WorkspaceAccess $a,FinancialAccount $account): array
    {
        $state['requiresFreshReview']=$state['status']!=='approved'&&($state['request']['reviewVersion']!==$period['reviewVersion']||$state['request']['cutoffEntryId']!==$period['cutoffEntryId']);$state['canReject']=$state['status']==='pending_approval'&&$a->allows('financial.cash_settlement_decide');$state['canApprove']=$state['canReject']&&!$state['requiresFreshReview']&&!$account->isArchived();return $state;
    }
    public function record(Utilisateur $user,Request $r,int $id): array
    {
        $action='financial.cash_settlement_request';$a=$this->context->selectedAgency($user,$r);$this->authorize($a,$action);$d=$this->input($r,['reviewId','expectedReviewVersion','expectedEntryId','requestKey','reason'],['reviewId','expectedReviewVersion','expectedEntryId']);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$d,$action):array{
            $current=$this->locked($user,$a,$action);$account=$this->source($current,$id,true);[$period,$states]=$this->inspect($account,$current,true);$db=$this->em->getConnection();$old=$db->fetchAssociative('SELECT * FROM cash_settlement_request WHERE bureau_id=? AND request_key=? FOR UPDATE',[$current->bureau->getId(),$d['requestKey']]);
            if($old){if((int)$old['account_id']!==$id||(int)$old['review_id']!==$d['reviewId']||(int)$old['review_version']!==$d['expectedReviewVersion']||(int)$old['cutoff_entry_id']!==$d['expectedEntryId']||$old['reason']!==$d['reason']||!isset($states['byId'][(int)$old['id']]))throw new ConflictHttpException('This key identifies another settlement request.');return $this->projection($states['byId'][(int)$old['id']],$period,$current,$account);}
            $q=$this->em->getRepository(CashReview::class)->createQueryBuilder('c')->where('c.id=:id AND c.account=:account AND c.companyId=:company AND c.bureauId=:agency')->setParameter('id',$d['reviewId'])->setParameter('account',$account)->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau->getId())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE);$review=$q->getOneOrNullResult();if(!$review)throw new NotFoundHttpException('Cash review not found.');$this->em->refresh($review,LockMode::PESSIMISTIC_WRITE);$source=$review->data();
            if($account->isArchived()||$period['previousReviewId']!==$d['reviewId']||$period['reviewVersion']!==$d['expectedReviewVersion']||$period['cutoffEntryId']!==$d['expectedEntryId']||$source['cutoffEntryId']!==$period['cutoffEntryId'])throw new ConflictHttpException('Count current cash again before requesting the residual settlement.');
            $amount=WorkspacePricingMoney::cents($source['countedAmount'],false)-WorkspacePricingMoney::cents($source['expectedAmount']);if($amount===0||abs($amount)>WorkspacePricingMoney::MAX)throw new ConflictHttpException('Review the underlying records before requesting a supported residual adjustment.');if($states['pendingIds'])throw new ConflictHttpException('Review the existing pending request first.');foreach($states['byId'] as $state)if($state['request']['reviewId']===$review->getId())throw new ConflictHttpException('Record a fresh count before submitting another request for this review.');
            $proof=new CashSettlementRequest($account,$review,$user->getId(),$d,WorkspacePricingMoney::format($amount));$this->em->persist($proof);$this->em->flush();$state=$this->history->inspect($account,$current,true)['byId'][$proof->getId()];$this->activity->logCreate('CashSettlementRequest',$proof->getId(),$state['request'],$current->bureau);return $this->projection($state,$period,$current,$account);
        });
    }
    public function reject(Utilisateur $user,Request $r,int $id,int $settlementId): array
    {
        $action='financial.cash_settlement_decide';$a=$this->context->selectedAgency($user,$r);$this->authorize($a,$action);$d=$this->input($r,['expectedVersion','requestKey','reason'],['expectedVersion']);
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$settlementId,$d,$action):array{
            $current=$this->locked($user,$a,$action);$account=$this->source($current,$id,true);[$period,$states]=$this->inspect($account,$current,true);$state=$states['byId'][$settlementId]??null;if(!$state)throw new NotFoundHttpException('Cash settlement request not found.');$old=$this->em->getConnection()->fetchAssociative('SELECT * FROM cash_settlement_decision WHERE bureau_id=? AND request_key=? FOR UPDATE',[$current->bureau->getId(),$d['requestKey']]);
            if($old){if((int)$old['request_id']!==$settlementId||(int)$old['source_version']!==$d['expectedVersion']||$old['reason']!==$d['reason']||$old['outcome']!=='reject')throw new ConflictHttpException('This key identifies another settlement decision.');return $this->projection($state,$period,$current,$account);}
            if($state['status']!=='pending_approval'||$d['expectedVersion']!==1)throw new ConflictHttpException('Use a current pending settlement request.');$request=$this->em->find(CashSettlementRequest::class,$settlementId,LockMode::PESSIMISTIC_WRITE);$proof=new CashSettlementDecision($request,$current->membership->getCompany()->getId(),$current->bureau->getId(),$user->getId(),$d);$this->em->persist($proof);$this->em->flush();$state=$this->history->inspect($account,$current,true)['byId'][$settlementId];$this->activity->logCreate('CashSettlementDecision',$proof->getId(),$state['decision'],$current->bureau);return $this->projection($state,$period,$current,$account);
        });
    }
    public function approve(Utilisateur $user,Request $r,int $id,int $settlementId): array
    {
        $action='financial.cash_settlement_decide';$a=$this->context->selectedAgency($user,$r);$this->authorize($a,$action);$d=$this->input($r,['expectedVersion','expectedReviewVersion','expectedEntryId','requestKey','reason','confirmedResidualAdjustment'],['expectedVersion','expectedReviewVersion','expectedEntryId']);if(($d['confirmedResidualAdjustment']??null)!==true)throw new UnprocessableEntityHttpException('Confirm the residual book adjustment.');
        return $this->em->wrapInTransaction(function()use($user,$a,$id,$settlementId,$d,$action):array{
            $current=$this->locked($user,$a,$action);$account=$this->source($current,$id,true);[$period,$states]=$this->inspect($account,$current,true);$state=$states['byId'][$settlementId]??null;if(!$state)throw new NotFoundHttpException('Cash settlement request not found.');$old=$this->em->getConnection()->fetchAssociative('SELECT * FROM cash_settlement_decision WHERE bureau_id=? AND request_key=? FOR UPDATE',[$current->bureau->getId(),$d['requestKey']]);
            if($old){if((int)$old['request_id']!==$settlementId||(int)$old['source_version']!==$d['expectedVersion']||$old['reason']!==$d['reason']||$old['outcome']!=='approve'||$d['expectedReviewVersion']!==$state['request']['reviewVersion']||$d['expectedEntryId']!==$state['request']['cutoffEntryId'])throw new ConflictHttpException('This key identifies another settlement decision.');return $this->projection($state,$period,$current,$account);}
            if($account->isArchived()||$state['status']!=='pending_approval'||$d['expectedVersion']!==1||$period['reviewVersion']!==$d['expectedReviewVersion']||$period['cutoffEntryId']!==$d['expectedEntryId']||$state['request']['reviewVersion']!==$period['reviewVersion']||$state['request']['cutoffEntryId']!==$period['cutoffEntryId']||$state['request']['reviewId']!==$period['previousReviewId'])throw new ConflictHttpException('Refresh the current count and pending request before approval.');
            $request=$this->em->find(CashSettlementRequest::class,$settlementId,LockMode::PESSIMISTIC_WRITE);$before=WorkspacePricingMoney::cents($period['expectedAmount']);$after=$before+WorkspacePricingMoney::cents($state['request']['amount']);if($after<0||$after>WorkspacePricingMoney::MAX)throw new ConflictHttpException('The residual adjustment exceeds the supported cash balance.');$at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$entry=FinancialAccountEntry::cashSettlement($account,$request,$user->getId(),$d['reason'],$at);$this->em->persist($entry);$this->em->flush();$proof=new CashSettlementDecision($request,$current->membership->getCompany()->getId(),$current->bureau->getId(),$user->getId(),$d,$entry,$period['expectedAmount'],WorkspacePricingMoney::format($after));$this->em->persist($proof);$this->em->flush();$this->ledger->balances([$account],$current,true);$state=$this->history->inspect($account,$current,true)['byId'][$settlementId];$this->activity->logCreate('CashSettlementDecision',$proof->getId(),$state['decision'],$current->bureau);return $this->projection($state,$period,$current,$account);
        });
    }
    public function listing(Utilisateur $user,Request $r,int $id,?int $settlementId=null): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a);return $this->em->getConnection()->transactional(function()use($a,$r,$id,$settlementId):array{
            $account=$this->source($a,$id,false);[$period,$states]=$this->inspect($account,$a,false);if($settlementId!==null){if(!isset($states['byId'][$settlementId]))throw new NotFoundHttpException('Cash settlement request not found.');return $this->projection($states['byId'][$settlementId],$period,$a,$account);}$status=$r->query->getString('status','all');if(!in_array($status,['all','pending_approval','rejected','approved'],true))throw new UnprocessableEntityHttpException('Use a supported settlement status.');$rows=[];foreach(array_reverse($states['byId'],true) as $state)if($status==='all'||$state['status']===$status)$rows[]=$this->projection($state,$period,$a,$account);$page=max(1,$r->query->getInt('page',1));$limit=min(100,max(1,$r->query->getInt('limit',20)));return ['accountId'=>$id,'data'=>array_slice($rows,($page-1)*$limit,$limit),'meta'=>['total'=>count($rows),'page'=>$page,'limit'=>$limit]];
        });
    }
    public function correctionHistory(Utilisateur $user,Request $r,int $id,bool $exportAll=false): array
    {
        $a=$this->context->selectedAgency($user,$r);$this->authorize($a,$exportAll?'list.export':null);
        $query=$r->query->all();
        if($exportAll&&(array_key_exists('page',$query)||array_key_exists('limit',$query)))throw new UnprocessableEntityHttpException('Export includes all filtered groups; omit page and limit.');
        if(array_diff(array_keys($query),['page','limit','effect','settlementId','actorId','search','dateFrom','dateTo']))throw new UnprocessableEntityHttpException('Unsupported correction history filters.');
        $effect=$query['effect']??'all';
        if(!is_string($effect)||!in_array($effect,['all','reversed','related_zero','keep_settlement'],true))throw new UnprocessableEntityHttpException('Choose a supported settlement effect.');
        $filters=[];
        foreach(['settlementId','actorId','page','limit'] as $key){
            if(!array_key_exists($key,$query))continue;
            if(!is_string($query[$key])||!preg_match('/\A[1-9][0-9]{0,9}\z/',$query[$key]))throw new UnprocessableEntityHttpException('Use positive integer history filters.');
            $filters[$key]=(int)$query[$key];
        }
        $search=$query['search']??'';
        if(!is_string($search)||mb_strlen($search)>200)throw new UnprocessableEntityHttpException('Use a search of at most 200 characters.');
        $search=trim($search);$page=$filters['page']??1;$limit=min(100,$filters['limit']??20);
        return $this->em->getConnection()->transactional(function()use($a,$id,$effect,$filters,$search,$page,$limit,$exportAll,$query):array{
            $account=$this->source($a,$id,false);
            $range=$this->calendar->parse($query,$this->policies->availabilityValues($a)['timezone']);$publicRange=array_intersect_key($range,array_flip(['dateFrom','dateTo','timezone']));
            [, $states]=$this->inspect($account,$a,false);
            $rows=[];$payment=0;$reversal=0;$net=0;
            foreach($states['byId'] as $state)foreach($state['linkedCorrections'] as $record){
                $at=new \DateTimeImmutable($record['recordedAt']);
                if(($range['fromUtc']!==null&&$at<$range['fromUtc'])||($range['toExclusiveUtc']!==null&&$at>=$range['toExclusiveUtc']))continue;
                $kind=isset($record['settlementEffect'])?'keep_settlement':($record['reversalEntryId']===null?'related_zero':'reversed');
                if(($effect!=='all'&&$effect!==$kind)||(isset($filters['settlementId'])&&$record['settlementId']!==$filters['settlementId'])||(isset($filters['actorId'])&&$record['actorUserId']!==$filters['actorId'])||($search!==''&&mb_stripos($record['reason'],$search)===false))continue;
                $adjustment=0;foreach($record['corrections'] as $item)$adjustment+=WorkspacePricingMoney::cents($item['newAmount'],false)-WorkspacePricingMoney::cents($item['oldAmount'],false);
                $reverse=WorkspacePricingMoney::cents($record['settlementReversal']);$change=WorkspacePricingMoney::cents($record['balanceAfter'],false)-WorkspacePricingMoney::cents($record['balanceBefore'],false);
                if($adjustment+$reverse!==$change)throw new ConflictHttpException('Correction history totals require reconciliation.');
                $rows[]=$record+['effect'=>$kind,'originalSettlementAmount'=>$state['request']['amount'],'paymentAdjustment'=>WorkspacePricingMoney::format($adjustment),'netCashAdjustment'=>WorkspacePricingMoney::format($change)];
                $payment+=$adjustment;$reversal+=$reverse;$net+=$change;
            }
            usort($rows,static fn(array $left,array $right):int=>$right['id']<=>$left['id']);
            return ['accountId'=>$id,'calendar'=>$publicRange,'data'=>$exportAll?$rows:array_slice($rows,($page-1)*$limit,$limit),'totals'=>['paymentAdjustment'=>WorkspacePricingMoney::format($payment),'settlementReversal'=>WorkspacePricingMoney::format($reversal),'netCashAdjustment'=>WorkspacePricingMoney::format($net)],'currency'=>'MAD','meta'=>['total'=>count($rows),'page'=>$page,'limit'=>$exportAll?count($rows):$limit]]+($exportAll?['context'=>['company'=>$a->membership->getCompany()->getNom(),'agency'=>$a->bureau->getNom(),'account'=>$account->data()['name'],'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)],'filters'=>['effect'=>$effect,'settlementId'=>$filters['settlementId']??null,'actorId'=>$filters['actorId']??null,'search'=>$search]+$publicRange]:[]);
        });
    }
}
