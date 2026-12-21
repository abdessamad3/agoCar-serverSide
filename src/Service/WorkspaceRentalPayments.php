<?php

declare(strict_types=1);
namespace App\Service;

use App\Entity\{AgencyMembership, FinancialAccount, FinancialAccountEntry, Paiement, RentalConfirmation, RentalPaymentReceipt, Reservation, Utilisateur};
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
        private WorkspaceAcceptedPrices $prices, private FinancialAccountLedger $ledger, private ActivityLogService $activity) {}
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
        if(array_diff(array_keys($d),['expectedVersion','requestKey','accountId','amount','receivedAt','reason']))throw new UnprocessableEntityHttpException('Unsupported payment fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'The current request version is required.');
        if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1||!is_int($d['accountId']??null)||$d['accountId']<1)throw new UnprocessableEntityHttpException('Positive version and account ID are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0)throw new UnprocessableEntityHttpException('The received amount must be positive.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A payment reason of 1–1000 characters is required.');$d['reason']=trim($d['reason']);
        if(!is_string($d['receivedAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['receivedAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset actual receipt time.');
        $text=str_ends_with($d['receivedAt'],'Z')?substr($d['receivedAt'],0,-1).'+00:00':$d['receivedAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid receipt time that has already occurred.');
        $d['receivedAt']=$date->setTimezone(new \DateTimeZone('UTC'));if((int)$d['receivedAt']->format('Y')<1000||(int)$d['receivedAt']->format('Y')>9999)throw new UnprocessableEntityHttpException('Receipt time is outside storage limits.');return $d;
    }
    /** Current payment history must be fully represented by scoped receipt and ledger evidence. */
    private function collected(Reservation $r, WorkspaceAccess $a): int
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT p.id,p.montant,p.statut,p.deleted_at,p.credit_id,
            rp.id AS receipt_id,rp.reservation_id AS proof_reservation,rp.company_id,rp.bureau_id,rp.client_id,rp.vehicle_id,rp.amount,rp.account_id,
            a.company_id AS account_company,a.bureau_id AS account_agency,rp.received_at,p.date_paiement,e.occurred_at,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account
            FROM paiement p LEFT JOIN rental_payment_receipt rp ON rp.payment_id=p.id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account a ON a.id=rp.account_id
            WHERE p.reservation_id=? ORDER BY p.id FOR UPDATE',[$r->getId()]);$sum=0;
        foreach($rows as $row){
            if(!$row['receipt_id']||(int)$row['proof_reservation']!==$r->getId()||(int)$row['account_company']!==$a->membership->getCompany()->getId()||(int)$row['account_agency']!==$a->bureau->getId()||$row['received_at']!==$row['date_paiement']||$row['received_at']!==$row['occurred_at']||$row['statut']!=='payee'||$row['deleted_at']!==null||$row['credit_id']!==null||(int)$row['company_id']!==$a->membership->getCompany()->getId()||(int)$row['bureau_id']!==$a->bureau->getId()
                ||(int)$row['client_id']!==$r->getClient()->getId()||(int)$row['vehicle_id']!==$r->getVoiture()->getId()||$row['montant']!==$row['amount']||$row['ledger_amount']!==$row['amount']
                ||$row['kind']!=='rental_payment'||$row['entry_key']!=='payment:'.$row['id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id'])throw new ConflictHttpException('Payment history requires scoped ledger reconciliation.');
            $amount=WorkspacePricingMoney::cents($row['amount'],false);if($amount<=0||$sum>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Payment history exceeds supported monetary limits.');$sum+=$amount;
        }
        if($sum!==WorkspacePricingMoney::cents($r->getMontantPaye()??'0.00',false))throw new ConflictHttpException('Recorded paid total does not match scoped payment history.');return $sum;
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$r=$this->source($current,$id,true);
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.bureau=:agency AND a.companyId=:company')
                ->setParameter('id',$d['accountId'])->setParameter('agency',$current->bureau)->setParameter('company',$current->membership->getCompany()->getId())->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if(!$account)throw new NotFoundHttpException('Financial account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
            $balance=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];$paid=$this->collected($r,$current);
            $existing=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.bureauId=:agency AND p.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$d)&&$existing->matchesSource($r,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This request key already identifies a different payment.');}
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null)throw new ConflictHttpException('Use the current confirmed workspace rental payment workflow.');
            if($d['receivedAt']<$account->getOpenedAt())throw new ConflictHttpException('Receipt predates the account opening.');
            $price=$this->prices->current($r,$current,true);$confirmation=$this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation=:r')->setParameter('r',$r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($confirmation)$this->em->refresh($confirmation,LockMode::PESSIMISTIC_WRITE);
            if(!$price||!$confirmation||!$confirmation->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal())throw new ConflictHttpException('Review the confirmed accepted agreement before recording payment.');
            $source=$price->getSnapshot()['request'];
            if(WorkspacePricingMoney::cents($price->getSnapshot()['quote']['baseDailyPrice'],false)!==WorkspacePricingMoney::cents($r->getPrixParJour(),false)||$source['clientId']!==$r->getClient()->getId()||$source['vehicleId']!==$r->getVoiture()->getId()||$source['lieuLivraison']!==$r->getLieuLivraison()||$source['lieuRetour']!==$r->getLieuRetour()
                ||(new \DateTimeImmutable($source['dateDebut']))->format('Y-m-d\\TH:i:s')!==$r->getDateDebut()->format('Y-m-d\\TH:i:s')||(new \DateTimeImmutable($source['dateFin']))->format('Y-m-d\\TH:i:s')!==$r->getDateFin()->format('Y-m-d\\TH:i:s'))throw new ConflictHttpException('The source no longer matches the accepted agreement.');
            $amount=WorkspacePricingMoney::cents($d['amount'],false);$total=WorkspacePricingMoney::cents($r->getTotal(),false);
            if($amount>$total-$paid)throw new ConflictHttpException('Excess payments require the customer credit allocation workflow.');
            if(WorkspacePricingMoney::cents($balance,false)>WorkspacePricingMoney::MAX-$amount)throw new UnprocessableEntityHttpException('Account balance exceeds supported monetary limits.');
            $payment=(new Paiement())->setReservation($r)->setMontant($d['amount'])->setDatePaiement($d['receivedAt'])->setStatut(StatusEnum::PAYEE)->setModePaiement($account->getKind()==='cash'?'especes':'virement')->setNote($d['reason'])->setCreePar($user)->setCreeAu(new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
            $this->em->persist($payment);$this->em->flush();$entry=FinancialAccountEntry::rentalPayment($account,$payment,$user->getId(),$d['reason']);
            $proof=new RentalPaymentReceipt($r,$payment,$entry,$account,$price,$confirmation,$user->getId(),$d,WorkspacePricingMoney::format($total-$paid-$amount));$this->em->persist($entry);$this->em->persist($proof);
            $r->setMontantPaye(WorkspacePricingMoney::format($paid+$amount))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();
            $this->activity->logCreate('RentalPaymentReceipt',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$r=$this->source($a,$id,false);
        $q=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.reservation=:r AND p.companyId=:company AND p.bureauId=:agency')
            ->setParameter('r',$r)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
        $total=(int)(clone $q)->select('COUNT(p.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $rows=$q->orderBy('p.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data'=>array_map(fn(RentalPaymentReceipt $p)=>$p->data(),$rows),'requestVersion'=>$r->getWorkspaceDraftVersion(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
    }
}
