<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership, FinancialAccount, FinancialAccountEntry, Paiement, RentalConfirmation, RentalPaymentReceipt, RentalPaymentVoid, CustomerCredit, Reservation, Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess, WorkspaceAccessResolver, WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException, BadRequestHttpException, ConflictHttpException, HttpException, NotFoundHttpException, UnprocessableEntityHttpException};

/** One actual receipt allocated to one confirmed rental, bounded by its outstanding amount. */
final class WorkspaceRentalPayments
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceRequestContext $context, private WorkspaceAccessResolver $resolver,
        private WorkspaceAcceptedPrices $prices, private FinancialAccountLedger $ledger, private ActivityLogService $activity, private WorkspaceRentalPaymentHistory $history) {}
    private function authorize(WorkspaceAccess $a, bool $write): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Rental payment permission is required.');
        if($write ? !$a->allows('payment.record') : (!$a->allows('payment.record') && !$a->allows('report.financial_view')))throw new AccessDeniedHttpException('Payment recording or financial viewing permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Reservation
    {
        $q=$this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r','v','c')->innerJoin('r.voiture','v')->innerJoin('r.client','c')
            ->where('r.id=:id AND r.deletedAt IS NULL AND v.bureau=:agency AND v.deletedAt IS NULL AND c.bureau=:agency AND c.deletedAt IS NULL')
            ->andWhere('(r.bureau IS NULL OR r.bureau=:agency)')->setParameter('id',$id)->setParameter('agency',$a->bureau)->getQuery();
        if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$r=$q->getOneOrNullResult();
        if(!$r)throw new NotFoundHttpException('Réservation introuvable');if($lock)$this->em->refresh($r,LockMode::PESSIMISTIC_WRITE);return $r;
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','requestKey','accountId','amount','receivedAt','reason','retainExcessAsCredit']))throw new UnprocessableEntityHttpException('Unsupported payment fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'The current request version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1||!is_int($d['accountId']??null)||$d['accountId']<1)throw new UnprocessableEntityHttpException('Positive version and account ID are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        if(array_key_exists('retainExcessAsCredit',$d)&&!is_bool($d['retainExcessAsCredit']))throw new UnprocessableEntityHttpException('Excess credit consent must be a boolean.');$d['retainExcessAsCredit']=$d['retainExcessAsCredit']??false;
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0)throw new UnprocessableEntityHttpException('The received amount must be positive.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A payment reason of 1–1000 characters is required.');$d['reason']=trim($d['reason']);
        if(!is_string($d['receivedAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['receivedAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset actual receipt time.');
        $text=str_ends_with($d['receivedAt'],'Z')?substr($d['receivedAt'],0,-1).'+00:00':$d['receivedAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid receipt time that has already occurred.');
        $d['receivedAt']=$date->setTimezone(new \DateTimeZone('UTC'));if((int)$d['receivedAt']->format('Y')<1000||(int)$d['receivedAt']->format('Y')>9999)throw new UnprocessableEntityHttpException('Receipt time is outside storage limits.');return $d;
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$r=$this->source($current,$id,true);
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.bureau=:agency AND a.companyId=:company')
                ->setParameter('id',$d['accountId'])->setParameter('agency',$current->bureau)->setParameter('company',$current->membership->getCompany()->getId())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if(!$account)throw new NotFoundHttpException('Financial account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
            $balance=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];$paid=$this->history->review($r,$current)['collectedCents'];
            $existing=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.bureauId=:agency AND p.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$d)&&$existing->matchesSource($r,$current->membership->getCompany()->getId(),$current->bureau->getId())){
                $void=$this->em->getRepository(RentalPaymentVoid::class)->createQueryBuilder('v')->where('v.receipt=:receipt')->setParameter('receipt',$existing)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($void){$this->em->refresh($void,LockMode::PESSIMISTIC_WRITE);if($existing->getVoid()===null)$existing->recordVoid($void);elseif($existing->getVoid()->getId()!==$void->getId())throw new ConflictHttpException('Payment void projection requires reconciliation.');}
                return $existing->data();}throw new ConflictHttpException('This request key already identifies a different payment.');}
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null)throw new ConflictHttpException('Use the current confirmed workspace rental payment workflow.');
            if($d['receivedAt']<$account->getOpenedAt())throw new ConflictHttpException('Receipt predates the account opening.');
            $price=$this->prices->current($r,$current,true);$confirmation=$this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation=:r')->setParameter('r',$r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($confirmation)$this->em->refresh($confirmation,LockMode::PESSIMISTIC_WRITE);
            if(!$price||!$confirmation||!$confirmation->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal())throw new ConflictHttpException('Review the confirmed accepted agreement before recording payment.');
            $source=$price->getSnapshot()['request'];
            if(WorkspacePricingMoney::cents($price->getSnapshot()['quote']['baseDailyPrice'],false)!==WorkspacePricingMoney::cents($r->getPrixParJour(),false)||$source['clientId']!==$r->getClient()->getId()||$source['vehicleId']!==$r->getVoiture()->getId()||$source['lieuLivraison']!==$r->getLieuLivraison()||$source['lieuRetour']!==$r->getLieuRetour()
                ||(new \DateTimeImmutable($source['dateDebut']))->format('Y-m-d\\TH:i:s')!==$r->getDateDebut()->format('Y-m-d\\TH:i:s')||(new \DateTimeImmutable($source['dateFin']))->format('Y-m-d\\TH:i:s')!==$r->getDateFin()->format('Y-m-d\\TH:i:s'))throw new ConflictHttpException('The source no longer matches the accepted agreement.');
            $amount=WorkspacePricingMoney::cents($d['amount'],false);$total=WorkspacePricingMoney::cents($r->getTotal(),false);
            if($total<=$paid)throw new ConflictHttpException('This rental has no remaining principal to collect.');
            if($amount>$total-$paid&&!$d['retainExcessAsCredit'])throw new ConflictHttpException('Explicitly review retaining excess as customer credit.');
            $allocated=min($amount,$total-$paid);$d['allocatedAmount']=WorkspacePricingMoney::format($allocated);
            if(WorkspacePricingMoney::cents($balance)>WorkspacePricingMoney::MAX-$amount)throw new UnprocessableEntityHttpException('Account balance exceeds supported monetary limits.');
            $payment=(new Paiement())->setReservation($r)->setMontant($d['amount'])->setDatePaiement($d['receivedAt'])->setStatut(StatusEnum::PAYEE)->setModePaiement($account->getKind()==='cash'?'especes':'virement')->setNote($d['reason'])->setCreePar($user)->setCreeAu(new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
            $this->em->persist($payment);$this->em->flush();$entry=FinancialAccountEntry::rentalPayment($account,$payment,$user->getId(),$d['reason']);
            $proof=new RentalPaymentReceipt($r,$payment,$entry,$account,$price,$confirmation,$user->getId(),$d,WorkspacePricingMoney::format($total-$paid-$allocated));$this->em->persist($entry);$this->em->persist($proof);
            if($amount>$allocated)$this->em->persist(new CustomerCredit($proof));
            $r->setMontantPaye(WorkspacePricingMoney::format($paid+$allocated))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();
            $this->activity->logCreate('RentalPaymentReceipt',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id):array{$r=$this->source($a,$id,false);$history=$this->history->review($r,$a,false);
        $q=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.reservation=:r AND p.companyId=:company AND p.bureauId=:agency')
            ->setParameter('r',$r)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
        $total=(int)(clone $q)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $rows=$q->orderBy('p.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data'=>array_map(fn(RentalPaymentReceipt $p)=>array_replace($p->data(),isset($history['excessVoids'][$p->getId()])?['originalPaymentStatus'=>'payee','paymentStatus'=>'annulee','void'=>$history['excessVoids'][$p->getId()]]:[])+['effectiveAmount'=>$history['effectiveReceiptAmounts'][$p->getId()],'correctedAmount'=>$history['correctedReceiptAmounts'][$p->getId()]],$rows),'requestVersion'=>$r->getWorkspaceDraftVersion(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
}
