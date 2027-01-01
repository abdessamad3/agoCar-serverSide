<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,FinancialAccount,FinancialAccountEntry,Paiement,RefundReceiptAccess,RentalRefund,Reservation,Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceRentalRefunds
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,
        private WorkspaceRentalPaymentHistory $history,private FinancialAccountLedger $ledger,private WorkspaceRentalPolicies $policies,private RefundReceiptDocument $documents,private ActivityLogService $activity){}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view','policy.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Refund context permission is required.');
        if($write?!$a->allows('payment.refund'):(!$a->allows('payment.refund')&&!$a->allows('report.financial_view')))throw new AccessDeniedHttpException('Actual refund authority is required.');
    }
    private function lockedAccess(Utilisateur $user,WorkspaceAccess $a,bool $write): WorkspaceAccess
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
        $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
        $current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,$write);return $current;
    }
    private function source(WorkspaceAccess $a,int $id,bool $lock): Reservation
    {
        // Cancellation scope is historical. An archived customer or later vehicle transfer must not erase a refund obligation.
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try {
        $q=$this->em->getRepository(Reservation::class)->createQueryBuilder('r')->select('r','cancel','c')->innerJoin('r.workspaceCancellation','cancel')->innerJoin('r.client','c')
            ->where('r.id=:id AND cancel.companyId=:company AND cancel.bureauId=:agency AND c.bureau=:agency')
            ->andWhere('(r.bureau IS NULL OR r.bureau=:agency)')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->getQuery();
        if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$r=$q->getOneOrNullResult();if(!$r)throw new NotFoundHttpException('Refund source not found.');
        if($lock){$this->em->refresh($r,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($r->getWorkspaceCancellation(),LockMode::PESSIMISTIC_WRITE);$this->em->refresh($r->getClient(),LockMode::PESSIMISTIC_WRITE);}
        return $r;
        } finally {if($filtered)$filters->enable('soft_delete');}
    }
    private function refund(Reservation $r,bool $lock): ?RentalRefund
    {
        $q=$this->em->getRepository(RentalRefund::class)->createQueryBuilder('f')->where('f.cancellation=:c')->setParameter('c',$r->getWorkspaceCancellation())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);
        $f=$q->getOneOrNullResult();if($f&&$lock)$this->em->refresh($f,LockMode::PESSIMISTIC_WRITE);return $f;
    }
    private function json(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');return $d;
    }
    private function payload(Request $request): array
    {
        $d=$this->json($request);if(array_diff(array_keys($d),['expectedVersion','cancellationId','requestKey','accountId','amount','refundedAt','reason','confirmedActualRefund']))throw new UnprocessableEntityHttpException('Unsupported refund fields.');
        if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'The current source version is required.');
        foreach(['expectedVersion','cancellationId','accountId'] as $key)if(!is_int($d[$key]??null)||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive source version, cancellation and account IDs are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');
        $amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0||($d['confirmedActualRefund']??null)!==true)throw new UnprocessableEntityHttpException('Confirm that the positive refund was actually returned.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A refund reason of 1–1000 characters is required.');$d['reason']=trim($d['reason']);
        if(!is_string($d['refundedAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['refundedAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset actual refund time.');
        $text=str_ends_with($d['refundedAt'],'Z')?substr($d['refundedAt'],0,-1).'+00:00':$d['refundedAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);
        if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid actual refund time that has already occurred.');$d['refundedAt']=$date->setTimezone(new \DateTimeZone('UTC'));return $d;
    }
    private function canonical(array $v): array{foreach($v as &$x)if(is_array($x))$x=$this->canonical($x);unset($x);if(!array_is_list($v))ksort($v);return $v;}
    public function record(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id):array{
            $current=$this->lockedAccess($user,$a,true);$this->policies->lockedPricingSnapshot($current);$r=$this->source($current,$id,true);$c=$r->getWorkspaceCancellation();
            if(!$c->isPaidSettlement()||$c->getId()!==$d['cancellationId']||$r->getReservationStatus()!=='annulee'||$r->getTotal()!=='0.00')throw new ConflictHttpException('Use the retained paid cancellation refund workflow.');
            $snapshot=$c->reviewedSettlement();$history=$this->history->review($r,$current);$existing=$this->refund($r,true);
            if(WorkspacePricingMoney::format($history['grossCollectedCents'])!==$snapshot['originalCollectedAmount']||$this->canonical($history['payments'])!==$this->canonical($snapshot['payments']))throw new ConflictHttpException('Original collection history changed; reconcile before refunding.');
            if($existing){
                if($existing->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())&&$existing->matchesSource($r)&&$existing->matches($d)&&$r->getWorkspaceDraftVersion()===$existing->data()['requestVersion']&&$history['refundedCents']===WorkspacePricingMoney::cents($existing->getAmount(),false))return $existing->data();
                throw new ConflictHttpException('The actual refund already exists; review its retained receipt.');
            }
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$history['refundedCents']!==0||$snapshot['amountToRefund']==='0.00'||$d['amount']!==$snapshot['amountToRefund'])throw new ConflictHttpException('Only the current full outstanding refund can be recorded here.');
            if($d['refundedAt']<new \DateTimeImmutable($c->data()['cancelledAt']))throw new ConflictHttpException('Actual refund cannot predate cancellation.');
            $duplicate=$this->em->getConnection()->fetchOne('SELECT id FROM rental_refund WHERE bureau_id=? AND request_key=? FOR UPDATE',[$current->bureau->getId(),$d['requestKey']]);if($duplicate)throw new ConflictHttpException('This request key already identifies a different refund.');
            $ids=array_values(array_unique([...array_column($history['payments'],'accountId'),$d['accountId']]));sort($ids);
            $accounts=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id IN (:ids) AND a.companyId=:company AND a.bureau=:agency')->setParameter('ids',$ids)->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau)->orderBy('a.id','ASC')->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getResult();
            if(count($accounts)!==count($ids))throw new NotFoundHttpException('Refund account not found.');$account=null;foreach($accounts as $x){$this->em->refresh($x,LockMode::PESSIMISTIC_WRITE);if($x->getId()===$d['accountId'])$account=$x;}
            $balances=$this->ledger->balances($accounts,$current,true);$amount=WorkspacePricingMoney::cents($d['amount'],false);
            if(!$account||$d['refundedAt']<$account->getOpenedAt())throw new ConflictHttpException('Refund predates the outgoing account opening.');
            if(WorkspacePricingMoney::cents($balances[$account->getId()]['recordedBalance'],false)<$amount)throw new ConflictHttpException('Recorded outgoing funds require reconciliation before refund confirmation.');
            $receipt=['number'=>'RR-'.$current->membership->getCompany()->getId().'-'.$c->getId(),'company'=>$current->membership->getCompany()->getNom(),'agency'=>$current->bureau->getNom(),'customer'=>trim($r->getClient()->getNom().' '.$r->getClient()->getPrenom()),
                'reservationId'=>$r->getId(),'cancellationId'=>$c->getId(),'account'=>$account->data()['name'],'channel'=>$account->getKind()==='cash'?'Espèces':'Banque (saisie manuelle)','amount'=>$d['amount'],'refundedAt'=>$d['refundedAt']->format(DATE_ATOM),'actorUserId'=>$user->getId(),'reason'=>$d['reason']];
            $this->documents->render($receipt); // Issuance must succeed in the same transaction as financial recording.
            $payment=(new Paiement())->setReservation($r)->setMontant(WorkspacePricingMoney::format(-$amount))->setDatePaiement($d['refundedAt'])->setStatut(StatusEnum::PAYEE)->setModePaiement($account->getKind()==='cash'?'especes':'virement')->setNote($d['reason'])->setCreePar($user)->setCreeAu(new \DateTimeImmutable('now',new \DateTimeZone('UTC')));
            $this->em->persist($payment);$this->em->flush();$entry=FinancialAccountEntry::rentalRefund($account,$payment,$user->getId(),$d['reason']);$refund=new RentalRefund($c,$r,$payment,$entry,$account,$user->getId(),$d,$receipt);
            $this->em->persist($entry);$this->em->persist($refund);$c->recordRefund($refund);$r->setMontantPaye(WorkspacePricingMoney::format($history['grossCollectedCents']-$amount))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();
            $this->activity->logCreate('RentalRefund',$refund->getId(),$refund->data(),$current->bureau);return $refund->data();
        });
    }
    /** Minimal current obligation for an independently authorized refund operator; no account balances. */
    public function preview(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);
        if($request->query->all()!==[])throw new UnprocessableEntityHttpException('Refund review takes no filters or source overrides.');
        return $this->em->getConnection()->transactional(function()use($a,$id):array{
            $r=$this->source($a,$id,false);$c=$r->getWorkspaceCancellation();$version=$r->getWorkspaceDraftVersion();
            if(!$c->isPaidSettlement()||$r->getReservationStatus()!=='annulee'||$r->getTotal()!=='0.00'||!is_int($version)||$version<1)throw new ConflictHttpException('Use the retained paid cancellation refund workflow.');
            $snapshot=$c->reviewedSettlement();$history=$this->history->review($r,$a);$existing=$this->refund($r,false);
            if(!is_array($snapshot['payments']??null)||!array_is_list($snapshot['payments'])||WorkspacePricingMoney::format($history['grossCollectedCents'])!==($snapshot['originalCollectedAmount']??null)||$this->canonical($history['payments'])!==$this->canonical($snapshot['payments']))throw new ConflictHttpException('Original collection history changed; reconcile before refunding.');
            try{$originalDue=WorkspacePricingMoney::cents($snapshot['amountToRefund']??null,false);}catch(UnprocessableEntityHttpException){throw new ConflictHttpException('Refund obligation requires reconciliation.');}
            if($existing){
                if(!$existing->matchesScope($a->membership->getCompany()->getId(),$a->bureau->getId())||!$existing->matchesSource($r)||$existing->getAmount()!==WorkspacePricingMoney::format($originalDue)||$history['refundedCents']!==$originalDue)throw new ConflictHttpException('Actual refund evidence requires reconciliation.');
            }elseif($history['refundedCents']!==0)throw new ConflictHttpException('Refund history requires reconciliation.');
            return ['reservationId'=>$id,'companyId'=>$a->membership->getCompany()->getId(),'agencyId'=>$a->bureau->getId(),'requestVersion'=>$version,'cancellationId'=>$c->getId(),'cancelledAt'=>$c->data()['cancelledAt'],'originalRefundDue'=>WorkspacePricingMoney::format($originalDue),'refundDue'=>$existing?'0.00':WorkspacePricingMoney::format($originalDue),'refundRecorded'=>$existing!==null,'recordedRefund'=>$existing?->data(),'canRecord'=>$a->allows('payment.refund')&&$existing===null&&$originalDue>0,'currency'=>'MAD','advisoryOnly'=>true,'newCashMovement'=>'0.00'];
        });
    }
    public function show(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$r=$this->source($a,$id,false);$f=$this->refund($r,false);
        if(!$f||!$f->matchesScope($a->membership->getCompany()->getId(),$a->bureau->getId())||!$f->matchesSource($r))throw new NotFoundHttpException('Refund not found.');
        return $f->data()+['receiptRequests'=>(int)$this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM refund_receipt_access WHERE refund_id=?',[$f->getId()])];
    }
    public function receiptHistory(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$r=$this->source($a,$id,false);$f=$this->refund($r,false);
        if(!$f||!$f->matchesScope($a->membership->getCompany()->getId(),$a->bureau->getId())||!$f->matchesSource($r))throw new NotFoundHttpException('Refund receipt not found.');
        $q=$this->em->getRepository(RefundReceiptAccess::class)->createQueryBuilder('a')->where('a.refund=:refund AND a.companyId=:company AND a.bureauId=:agency')->setParameter('refund',$f)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
        $total=(int)(clone $q)->select('COUNT(a.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $rows=$q->orderBy('a.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['refundId'=>$f->getId(),'data'=>array_map(fn(RefundReceiptAccess $a)=>$a->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
    }
    public function printReceipt(Utilisateur $user,Request $request,int $id): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$d=$this->json($request);
        if(array_diff(array_keys($d),['refundId','reason'])||!is_int($d['refundId']??null)||$d['refundId']<1)throw new UnprocessableEntityHttpException('A refund ID is required.');
        $reason=$d['reason']??null;if($reason!==null&&(!is_string($reason)||mb_strlen($reason)>1000))throw new UnprocessableEntityHttpException('Invalid extra-copy reason.');$reason=is_string($reason)?trim($reason):null;
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$reason,$id):array{
            $current=$this->lockedAccess($user,$a,false);$policy=$this->policies->lockedPricingSnapshot($current);$r=$this->source($current,$id,true);$f=$this->refund($r,true);
            if(!$f||$f->getId()!==$d['refundId']||!$f->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||!$f->matchesSource($r))throw new NotFoundHttpException('Refund receipt not found.');
            $limit=$policy['effective']['refundReceiptPrintLimit'];$count=(int)$this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM refund_receipt_access WHERE refund_id=? FOR UPDATE',[$f->getId()]);$extra=$limit!==-1&&$count>=$limit;
            if($extra&&!$current->allows('receipt.extra_copy'))throw new AccessDeniedHttpException('Additional receipt copy permission is required.');
            if($extra&&($reason===null||$reason===''))throw new UnprocessableEntityHttpException('A reason for the additional copy is required.');
            $pdf=$this->documents->render($f->getReceiptSnapshot());$access=new RefundReceiptAccess($f,$user->getId(),$current->membership->getCompany()->getId(),$current->bureau->getId(),$limit,$extra,$reason);$this->em->persist($access);$this->em->flush();$this->activity->logCreate('RefundReceiptAccess',$access->getId(),$access->data(),$current->bureau);
            return ['pdf'=>$pdf,'filename'=>$f->getReceiptNumber().'.pdf'];
        });
    }
}
