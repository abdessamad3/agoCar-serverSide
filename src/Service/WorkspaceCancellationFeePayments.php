<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CancellationFeePayment,FinancialAccount,FinancialAccountEntry,Paiement,Reservation,Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceCancellationFeePayments
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private FinancialAccountLedger $ledger,private ActivityLogService $activity,private CreditFeeAllocationProof $creditFees,private WorkspaceRentalPaymentHistory $history){}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Fee payment context permission is required.');
        if($write?!$a->allows('payment.record'):(!$a->allows('payment.record')&&!$a->allows('report.financial_view')))throw new AccessDeniedHttpException('Payment recording or financial viewing permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Reservation
    {
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{
            $q=$this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r','c','d','client')->innerJoin('r.workspaceCancellation','c')->innerJoin('c.feeDecision','d')->innerJoin('r.client','client')->innerJoin('r.voiture','v')->innerJoin('v.bureau','vb')
                ->where('r.id=:id AND c.companyId=:company AND c.bureauId=:agency AND d.companyId=:company AND d.bureauId=:agency AND client.bureau=:agency AND vb.company=:company')->andWhere('(r.bureau IS NULL OR r.bureau=:agency)')
                ->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$r=$q->getOneOrNullResult();
            if(!$r)throw new NotFoundHttpException('Approved fee source not found.');
            if($lock){$this->em->refresh($r,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($r->getWorkspaceCancellation(),LockMode::PESSIMISTIC_WRITE);$this->em->refresh($r->getWorkspaceCancellation()->getFeeDecision(),LockMode::PESSIMISTIC_WRITE);}
            if(!$r->getWorkspaceCancellation()->getFeeDecision()->matchesSource($r))throw new NotFoundHttpException('Approved fee source not found.');
            if(($r->getWorkspaceCancellation()->reviewedSettlement()['feeFunding']??null)!==null&&in_array($r->getWorkspaceCancellation()->reviewedSettlement()['feeFunding'],['reviewed_credit_partial','reviewed_credit_mixed'],true)){
                $executionId=$this->em->getConnection()->fetchOne('SELECT id FROM credit_fee_allocation_execution WHERE cancellation_id=? AND company_id=? AND bureau_id=?'.($lock?' FOR UPDATE':''),[$r->getWorkspaceCancellation()->getId(),$a->membership->getCompany()->getId(),$a->bureau->getId()]);
                if(!$executionId)throw new ConflictHttpException('The original credit fee execution must be reconciled before collection.');
                $this->creditFees->review((int)$executionId,$a,$lock);$this->history->review($r,$a,$lock);
            }
            return $r;
        }finally{if($filtered)$filters->enable('soft_delete');}
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');
        if(array_diff(array_keys($d),['expectedVersion','feeDecisionId','requestKey','accountId','amount','receivedAt','reason']))throw new UnprocessableEntityHttpException('Unsupported fee payment fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'The current source version is required.');foreach(['expectedVersion','feeDecisionId','accountId'] as $key)if(!is_int($d[$key]??null)||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive version, decision and account IDs are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0)throw new UnprocessableEntityHttpException('The actual collection amount must be positive.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A collection reason of 1–1000 characters is required.');$d['reason']=trim($d['reason']);
        if(!is_string($d['receivedAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['receivedAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset actual collection time.');
        $text=str_ends_with($d['receivedAt'],'Z')?substr($d['receivedAt'],0,-1).'+00:00':$d['receivedAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid collection time that has already occurred.');$d['receivedAt']=$date->setTimezone(new \DateTimeZone('UTC'));return $d;
    }
    /** Current rows and the mutable projection must agree before accepting another collection. */
    private function reconcile(Reservation $r,WorkspaceAccess $a,bool $lock=true): int
    {
        $decision=$r->getWorkspaceCancellation()->getFeeDecision();$rows=$this->em->getConnection()->fetchAllAssociative('SELECT f.*,p.montant,p.statut,p.deleted_at,p.credit_id,p.reservation_id,p.date_paiement,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,a.company_id AS account_company,a.bureau_id AS account_agency
            FROM cancellation_fee_payment f LEFT JOIN paiement p ON p.id=f.payment_id LEFT JOIN financial_account_entry e ON e.id=f.ledger_entry_id LEFT JOIN financial_account a ON a.id=f.account_id WHERE f.decision_id=? ORDER BY f.id'.($lock?' FOR UPDATE':''),[$decision->getId()]);$sum=0;
        foreach($rows as $x){
            if((int)$x['company_id']!==$a->membership->getCompany()->getId()||(int)$x['bureau_id']!==$a->bureau->getId()||(int)$x['client_id']!==$r->getClient()->getId()||(int)$x['vehicle_id']!==$r->getVoiture()->getId()
                ||(int)$x['account_company']!==(int)$x['company_id']||(int)$x['account_agency']!==(int)$x['bureau_id']||(int)$x['ledger_company']!==(int)$x['company_id']||(int)$x['ledger_agency']!==(int)$x['bureau_id']||(int)$x['ledger_account']!==(int)$x['account_id']
                ||$x['montant']!==$x['amount']||$x['ledger_amount']!==$x['amount']||$x['statut']!=='payee'||$x['deleted_at']!==null||$x['reservation_id']!==null||$x['credit_id']!==null||$x['date_paiement']!==$x['received_at']||$x['occurred_at']!==$x['received_at']||$x['kind']!=='cancellation_fee_payment'||$x['entry_key']!=='fee-payment:'.$x['payment_id'])throw new ConflictHttpException('Fee collection history requires reconciliation.');
            $amount=WorkspacePricingMoney::cents($x['amount'],false);if($amount<=0||$sum>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Fee collection history has unsupported amounts.');$sum+=$amount;
        }
        if(WorkspacePricingMoney::format($sum)!==$decision->getCollectedAmount()||$sum>WorkspacePricingMoney::cents($decision->getApprovedAmount(),false))throw new ConflictHttpException('Fee collection projection does not match retained evidence.');return $sum;
    }
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);$r=$this->source($current,$id,true);$cancel=$r->getWorkspaceCancellation();$decision=$cancel->getFeeDecision();
            $basis=$cancel->isPaidSettlement()?$cancel->reviewedSettlement()['feeDifferencePendingReview']:$cancel->data()['calculatedFee'];
            if($decision->getId()!==$d['feeDecisionId']||$decision->getAction()!=='approve'||$decision->getApprovedAmount()==='0.00'||$decision->getAssessedAmount()!==$basis||$decision->getApprovedAmount()!==$decision->getAssessedAmount()||$r->getReservationStatus()!=='annulee'||$r->getTotal()!=='0.00')throw new ConflictHttpException('Only a retained approved cancellation fee can be collected here.');
            $collected=$this->reconcile($r,$current);
            $existing=$this->em->getRepository(CancellationFeePayment::class)->createQueryBuilder('f')->where('f.bureauId=:agency AND f.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();
            if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($r,$d,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This request key already identifies a different fee collection.');}
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion'])throw new ConflictHttpException('Use the current source version before collecting fees.');$amount=WorkspacePricingMoney::cents($d['amount'],false);$approved=WorkspacePricingMoney::cents($decision->getApprovedAmount(),false);
            if($amount>$approved-$collected)throw new ConflictHttpException('Excess fee collection requires the customer credit workflow.');
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$d['accountId'])->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if(!$account)throw new NotFoundHttpException('Receiving account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
            if($d['receivedAt']<$account->getOpenedAt()||$d['receivedAt']<new \DateTimeImmutable($decision->data()['decidedAt']))throw new ConflictHttpException('Collection cannot predate fee approval or account opening.');
            $balance=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];if(WorkspacePricingMoney::cents($balance)>WorkspacePricingMoney::MAX-$amount)throw new UnprocessableEntityHttpException('Account balance exceeds supported limits.');
            // No reservation/credit link: this payment settles the separate fee claim, not rental principal.
            $payment=(new Paiement())->setMontant($d['amount'])->setDatePaiement($d['receivedAt'])->setStatut(StatusEnum::PAYEE)->setModePaiement($account->getKind()==='cash'?'especes':'virement')->setNote($d['reason'])->setCreePar($user)->setCreeAu(new \DateTimeImmutable('now',new \DateTimeZone('UTC')));$this->em->persist($payment);$this->em->flush();
            $entry=FinancialAccountEntry::cancellationFeePayment($account,$payment,$user->getId(),$d['reason']);$proof=new CancellationFeePayment($decision,$r,$payment,$entry,$account,$user->getId(),$d,WorkspacePricingMoney::format($approved-$collected-$amount));$this->em->persist($entry);$this->em->persist($proof);$this->em->flush();
            $decision->recordCollection($proof);$r->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();$this->activity->logCreate('CancellationFeePayment',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$id,$request):array{$r=$this->source($a,$id,false);$this->reconcile($r,$a,false);$d=$r->getWorkspaceCancellation()->getFeeDecision();$q=$this->em->getRepository(CancellationFeePayment::class)->createQueryBuilder('f')->where('f.decision=:decision AND f.companyId=:company AND f.bureauId=:agency')->setParameter('decision',$d)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(f.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('f.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data'=>array_map(fn(CancellationFeePayment $p)=>$p->data(),$rows),'requestVersion'=>$r->getWorkspaceDraftVersion(),'approvedFeeAmount'=>$d->getApprovedAmount(),'collectedFeeAmount'=>$d->getCollectedAmount(),'outstandingFeeDebt'=>$d->getOutstandingAmount(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
}
