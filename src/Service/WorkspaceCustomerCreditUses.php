<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership,CustomerCredit,CustomerCreditUse,RentalConfirmation,Reservation,Utilisateur};
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceCustomerCreditUses
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceAcceptedPrices $prices,private WorkspaceRentalPaymentHistory $payments,private WorkspaceCustomerCreditHistory $credits,private ActivityLogService $activity) {}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Credit use context permission is required.');
        if($write?!$a->allows('payment.credit_use'):(!$a->allows('payment.credit_use')&&!$a->allows('report.financial_view')&&!$a->allows('payment.record')))throw new AccessDeniedHttpException('Credit use permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Reservation
    {
        $q=$this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r','v','c')->innerJoin('r.voiture','v')->innerJoin('r.client','c')->where('r.id=:id AND r.deletedAt IS NULL AND v.bureau=:agency AND v.deletedAt IS NULL AND c.bureau=:agency AND c.deletedAt IS NULL')->andWhere('(r.bureau IS NULL OR r.bureau=:agency)')->setParameter('id',$id)->setParameter('agency',$a->bureau)->getQuery();
        if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$r=$q->getOneOrNullResult();if(!$r)throw new NotFoundHttpException('Rental not found.');if($lock)$this->em->refresh($r,LockMode::PESSIMISTIC_WRITE);return $r;
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','expectedCreditVersion','creditId','amount','customerApproved','requestKey','reason']))throw new UnprocessableEntityHttpException('Unsupported credit use fields.');
        foreach(['expectedVersion','expectedCreditVersion'] as $key)if(!array_key_exists($key,$d))throw new HttpException(428,'Current rental and credit versions are required.');
        foreach(['expectedVersion','expectedCreditVersion','creditId'] as $key)if(!is_int($d[$key]??null)||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive version and credit IDs are required.');
        if(($d['customerApproved']??null)!==true)throw new UnprocessableEntityHttpException('Explicit customer agreement is required before credit use.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0)throw new UnprocessableEntityHttpException('Credit use must be positive.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A reason recording customer agreement is required.');$d['reason']=trim($d['reason']);return $d;
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$r=$this->source($current,$id,true);
            $credit=$this->em->getRepository(CustomerCredit::class)->createQueryBuilder('c')->where('c.id=:id AND c.companyId=:company AND c.bureauId=:agency AND c.clientId=:client')->setParameter('id',$d['creditId'])->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau->getId())->setParameter('client',$r->getClient()->getId())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if(!$credit)throw new NotFoundHttpException('Customer credit not found.');$this->em->refresh($credit,LockMode::PESSIMISTIC_WRITE);
            $balance=$this->credits->review($credit->getId(),$current,true);$history=$this->payments->review($r,$current);$paid=$history['collectedCents'];
            $existing=$this->em->getRepository(CustomerCreditUse::class)->createQueryBuilder('u')->where('u.bureauId=:agency AND u.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$d,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This request key already identifies another credit use.');}
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$credit->getUsageVersion()!==$d['expectedCreditVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null)throw new ConflictHttpException('Use current rental and credit versions on a confirmed rental.');
            if((int)$balance['reservation_id']===$id)throw new ConflictHttpException('Use retained excess on a different rental.');
            $amount=WorkspacePricingMoney::cents($d['amount'],false);$total=WorkspacePricingMoney::cents($r->getTotal(),false);if($amount>$balance['availableCents']||$amount>$total-$paid)throw new ConflictHttpException('Credit use exceeds available credit or remaining rental principal.');
            $price=$this->prices->current($r,$current,true);$confirmation=$this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation=:r')->setParameter('r',$r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($confirmation)$this->em->refresh($confirmation,LockMode::PESSIMISTIC_WRITE);
            if(!$price||!$confirmation||!$confirmation->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal())throw new ConflictHttpException('Review the confirmed agreement before credit use.');
            $source=$price->getSnapshot()['request'];if($source['clientId']!==$r->getClient()->getId()||$source['vehicleId']!==$r->getVoiture()->getId()||$source['lieuLivraison']!==$r->getLieuLivraison()||$source['lieuRetour']!==$r->getLieuRetour()||(new \DateTimeImmutable($source['dateDebut']))->format('Y-m-d\\TH:i:s')!==$r->getDateDebut()->format('Y-m-d\\TH:i:s')||(new \DateTimeImmutable($source['dateFin']))->format('Y-m-d\\TH:i:s')!==$r->getDateFin()->format('Y-m-d\\TH:i:s')||WorkspacePricingMoney::cents($price->getSnapshot()['quote']['baseDailyPrice'],false)!==WorkspacePricingMoney::cents($r->getPrixParJour(),false))throw new ConflictHttpException('The source no longer matches the accepted agreement.');
            $proof=new CustomerCreditUse($credit,$r,$price,$confirmation,$user->getId(),$d,WorkspacePricingMoney::format($balance['availableCents']-$amount),WorkspacePricingMoney::format($total-$paid-$amount));$this->em->persist($proof);$this->em->flush();$credit->recordUse($proof);$r->setMontantPaye(WorkspacePricingMoney::format($paid+$amount))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();$this->activity->logCreate('CustomerCreditUse',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{
            $r=$this->source($a,$id,false);$this->payments->review($r,$a,false);$q=$this->em->getRepository(CustomerCreditUse::class)->createQueryBuilder('u')->where('u.reservation=:r AND u.companyId=:company AND u.bureauId=:agency')->setParameter('r',$r)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(u.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('u.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();$restorations=[];
            if($rows){$ids=array_map(fn(CustomerCreditUse $u)=>$u->getId(),$rows);$events=$this->em->getConnection()->fetchAllAssociative('SELECT id,credit_use_id,cancellation_id,amount,recorded_at FROM customer_credit_restoration WHERE credit_use_id IN (?) AND company_id=? AND bureau_id=?',[$ids,$a->membership->getCompany()->getId(),$a->bureau->getId()],[\Doctrine\DBAL\ArrayParameterType::INTEGER,\Doctrine\DBAL\ParameterType::INTEGER,\Doctrine\DBAL\ParameterType::INTEGER]);foreach($events as $event)$restorations[(int)$event['credit_use_id']]=['id'=>(int)$event['id'],'cancellationId'=>(int)$event['cancellation_id'],'amount'=>$event['amount'],'recordedAt'=>(new \DateTimeImmutable($event['recorded_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'newCashMovement'=>'0.00'];}
            $allocations=[];$creditHistories=[];foreach($rows as $u){$credit=$u->getCreditId();if(!isset($creditHistories[$credit]))$creditHistories[$credit]=$this->credits->review($credit,$a,false);if(isset($creditHistories[$credit]['feeAllocationsByUse'][$u->getId()]))$allocations[$u->getId()]=$creditHistories[$credit]['feeAllocationsByUse'][$u->getId()];}
            return ['data'=>array_map(fn(CustomerCreditUse $u)=>$u->data()+['restoration'=>$restorations[$u->getId()]??null]+(isset($allocations[$u->getId()])?['feeAllocation'=>$allocations[$u->getId()]]:[]),$rows),'requestVersion'=>$r->getWorkspaceDraftVersion(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
        });
    }
}
