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
