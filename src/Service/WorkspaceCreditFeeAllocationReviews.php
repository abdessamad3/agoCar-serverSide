<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{CreditFeeAllocationReview,Reservation,Utilisateur};
use App\Security\Workspace\WorkspaceRequestContext;
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{BadRequestHttpException,ConflictHttpException,HttpException,UnprocessableEntityHttpException};

final class WorkspaceCreditFeeAllocationReviews
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceRentalCancellation $cancellations,private ActivityLogService $activity){}
    private function canonical(array $v): array{foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
    public function listing(Utilisateur $user,Request $request,int $id,?int $reviewId=null): array
    {
        $a=$this->context->selectedAgency($user,$request);foreach(['report.financial_view','rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $permission)if(!$a->allows($permission))throw new \Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException('Source review history viewing permission is required.');
        $query=$request->query->all();if(array_diff(array_keys($query),$reviewId===null?['page','limit']:[]))throw new UnprocessableEntityHttpException('Unsupported review history filters.');
        $positive=static function(string $key,int $default)use($query):int{$v=$query[$key]??$default;if((!is_string($v)&&!is_int($v))||!preg_match('/\A[1-9][0-9]{0,5}\z/',(string)$v))throw new UnprocessableEntityHttpException('Use positive bounded pagination.');return (int)$v;};$page=$positive('page',1);$limit=$positive('limit',20);if($limit>100)throw new UnprocessableEntityHttpException('Use at most 100 reviews per page.');
        return $this->em->getConnection()->transactional(function($db)use($a,$id,$reviewId,$page,$limit):array{
            $params=['rental'=>$id,'company'=>$a->membership->getCompany()->getId(),'agency'=>$a->bureau->getId()];$source=$db->fetchAssociative('SELECT r.workspace_draft_version,r.reservation_status,r.deleted_at FROM reservation r JOIN voiture v ON v.id=r.voiture_id JOIN bureau b ON b.id=v.bureau_id WHERE r.id=:rental AND b.company_id=:company AND (r.bureau_id=:agency OR (r.bureau_id IS NULL AND v.bureau_id=:agency))',$params);if(!$source)throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Source review history not found.');
            $meta=['currentRequestVersion'=>$source['workspace_draft_version']===null?null:(int)$source['workspace_draft_version'],'reservationStatus'=>$source['reservation_status'],'archived'=>$source['deleted_at']!==null];$where=' FROM credit_fee_allocation_review WHERE reservation_id=:rental AND company_id=:company AND bureau_id=:agency';$executed=$db->fetchAllKeyValue('SELECT review_id,id FROM credit_fee_allocation_execution WHERE reservation_id=:rental AND company_id=:company AND bureau_id=:agency',$params);
            if($reviewId!==null){$review=$this->em->getRepository(CreditFeeAllocationReview::class)->findOneBy(['id'=>$reviewId,'reservation'=>$id,'companyId'=>$params['company'],'bureauId'=>$params['agency']]);if(!$review)throw new \Symfony\Component\HttpKernel\Exception\NotFoundHttpException('Source review not found.');$data=$review->data();$p=$data['reviewedProposal'];if(!$data['customerApproved']||($p['sourceAllocationComplete']??false)!==true||($p['executionAvailable']??null)!==false)throw new ConflictHttpException('Recorded consent requires reconciliation.');foreach(['retainedFromCredit','creditRestorationAmount','feeDifferencePendingReview'] as $key)if(!is_string($p[$key]??null)||!preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$p[$key]))throw new ConflictHttpException('Recorded review amounts require reconciliation.');return $data+['source'=>$meta,'requiresFreshValidation'=>true,'executionRecorded'=>isset($executed[$reviewId]),'executionId'=>isset($executed[$reviewId])?(int)$executed[$reviewId]:null];}
            $total=(int)$db->fetchOne('SELECT COUNT(*)'.$where,$params);$offset=($page-1)*$limit;$rows=$offset<$total?$db->fetchAllAssociative("SELECT id,source_version,client_id,actor_user_id,customer_approved,reason,recorded_at,JSON_UNQUOTE(JSON_EXTRACT(reviewed_proposal,'$.retainedFromCredit')) AS retained,JSON_UNQUOTE(JSON_EXTRACT(reviewed_proposal,'$.creditRestorationAmount')) AS restored,JSON_UNQUOTE(JSON_EXTRACT(reviewed_proposal,'$.feeDifferencePendingReview')) AS pending".$where.' ORDER BY id DESC LIMIT '.$limit.' OFFSET '.$offset,$params):[];$data=[];
            foreach($rows as $r){foreach(['retained','restored','pending'] as $key)if(!is_string($r[$key])||!preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$r[$key]))throw new ConflictHttpException('Recorded review amounts require reconciliation.');if(!(bool)$r['customer_approved'])throw new ConflictHttpException('Recorded customer consent requires reconciliation.');$data[]=['id'=>(int)$r['id'],'reservationId'=>$id,'sourceVersion'=>(int)$r['source_version'],'clientId'=>(int)$r['client_id'],'actorUserId'=>(int)$r['actor_user_id'],'customerApproved'=>true,'reason'=>$r['reason'],'recordedAt'=>(new \DateTimeImmutable($r['recorded_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'proposedCreditRetained'=>$r['retained'],'proposedCreditRestored'=>$r['restored'],'proposedFeePendingReview'=>$r['pending'],'executionAvailable'=>false,'requiresFreshValidation'=>true,'executionRecorded'=>isset($executed[$r['id']]),'executionId'=>isset($executed[$r['id']])?(int)$executed[$r['id']]:null];}
            return ['reservationId'=>$id,'source'=>$meta,'data'=>$data,'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','initiator','creditRetainedAmount','creditRetentions','reviewedProposal','customerApproved','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported source-allocation review fields.');
        if(($d['customerApproved']??null)!==true||!is_array($d['reviewedProposal']??null)||array_is_list($d['reviewedProposal'])||!is_array($d['creditRetentions']??null)||!array_is_list($d['creditRetentions']))throw new UnprocessableEntityHttpException('Explicit customer consent, source choices and reviewed proposal are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey'])||!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('Use a valid request key and review reason.');
        if(count($d['creditRetentions'])>100)throw new HttpException(413,'Review at most 100 credit uses at once.');
        return $this->em->wrapInTransaction(function()use($a,$user,$request,$id,$d):array{
            $input=array_intersect_key($d,array_flip(['expectedVersion','initiator','creditRetainedAmount','creditRetentions']));
            $preview=Request::create('/credit-fee-allocation-preview','POST',server:$request->server->all(),content:json_encode($input));$proposal=$this->cancellations->feeAllocationPreview($user,$preview,$id);
            if(($proposal['sourceAllocationComplete']??false)!==true||WorkspacePricingMoney::cents($proposal['retainedFromCredit'],false)<=0)throw new UnprocessableEntityHttpException('Use a complete positive credit-retention proposal.');
            if(count($proposal['proposedCreditAllocations'])>100||strlen(json_encode($proposal))>500000)throw new HttpException(413,'Narrow this source review before recording it.');
            if($this->canonical($d['reviewedProposal'])!==$this->canonical($proposal))throw new ConflictHttpException('Source allocation changed; review the current proposal again.');
            $sources=[];foreach($proposal['proposedCreditAllocations'] as $p)if(WorkspacePricingMoney::cents($p['retainedForFee'],false)>0)$sources[]=['creditUseId'=>$p['creditUseId'],'amount'=>$p['retainedForFee']];
            $snapshot=$this->canonical(['expectedVersion'=>$proposal['requestVersion'],'initiator'=>$proposal['initiator'],'creditRetainedAmount'=>$proposal['retainedFromCredit'],'creditRetentions'=>$sources,'customerApproved'=>true,'requestKey'=>$d['requestKey'],'reason'=>trim($d['reason'])]);$proposal=$this->canonical($proposal);
            $existing=$this->em->getRepository(CreditFeeAllocationReview::class)->createQueryBuilder('x')->where('x.companyId=:company AND x.bureauId=:agency AND x.requestKey=:key')->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){if(!$existing->matches($id,$snapshot,$proposal))throw new ConflictHttpException('This review key identifies different consent or sources.');return $existing->data();}
            $r=$this->em->find(Reservation::class,$id);$review=new CreditFeeAllocationReview($r,$a->membership->getCompany()->getId(),$a->bureau->getId(),$user->getId(),$snapshot,$proposal);$this->em->persist($review);$this->em->flush();$data=$review->data();$this->activity->logCreate('CreditFeeAllocationReview',$data['id'],$data,$a->bureau);return $data;
        });
    }
}
