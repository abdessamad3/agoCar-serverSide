<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,CustomerCredit,CustomerCreditRefund,CreditRefundReceiptAccess,FinancialAccount,FinancialAccountEntry,Paiement,Utilisateur};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceCustomerCreditRefunds
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceCustomerCreditHistory $history,private FinancialAccountLedger $ledger,private WorkspaceRentalPolicies $policies,private RefundReceiptDocument $documents,private ActivityLogService $activity) {}
    private function authorize(WorkspaceAccess $a,bool $write): void
    {
        foreach(['customer.view','rental.view','vehicle.view','pricing.view','policy.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Credit refund context permission is required.');
        if($write?!$a->allows('payment.refund'):(!$a->allows('payment.refund')&&!$a->allows('report.financial_view')))throw new AccessDeniedHttpException('Actual refund authority is required.');
    }
    private function lockedAccess(Utilisateur $user,WorkspaceAccess $a,bool $write): WorkspaceAccess
    {
        $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,$write);return $current;
    }
    private function source(WorkspaceAccess $a,int $clientId,int $creditId,bool $lock): CustomerCredit
    {
        $db=$this->em->getConnection();if(!$db->fetchOne('SELECT id FROM client WHERE id=? AND bureau_id=?'.($lock?' FOR UPDATE':''),[$clientId,$a->bureau->getId()]))throw new NotFoundHttpException('Customer credit not found.');
        $q=$this->em->getRepository(CustomerCredit::class)->createQueryBuilder('c')->where('c.id=:id AND c.clientId=:client AND c.companyId=:company AND c.bureauId=:agency')->setParameter('id',$creditId)->setParameter('client',$clientId)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$credit=$q->getOneOrNullResult();if(!$credit)throw new NotFoundHttpException('Customer credit not found.');if($lock)$this->em->refresh($credit,LockMode::PESSIMISTIC_WRITE);return $credit;
    }
    private function json(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');return $d;
    }
    private function payload(Request $request): array
    {
        $d=$this->json($request);if(array_diff(array_keys($d),['expectedCreditVersion','requestKey','accountId','amount','refundedAt','reason','confirmedActualRefund']))throw new UnprocessableEntityHttpException('Unsupported credit refund fields.');
        if(!array_key_exists('expectedCreditVersion',$d))throw new HttpException(428,'The current credit version is required.');foreach(['expectedCreditVersion','accountId'] as $key)if(!is_int($d[$key]??null)||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive credit version and account ID are required.');
        if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');$amount=WorkspacePricingMoney::cents($d['amount']??null,false);if($amount<=0||($d['confirmedActualRefund']??null)!==true)throw new UnprocessableEntityHttpException('Confirm the positive actual refund.');$d['amount']=WorkspacePricingMoney::format($amount);
        if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A refund reason is required.');$d['reason']=trim($d['reason']);
        if(!is_string($d['refundedAt']??null)||!preg_match('/\A[1-9][0-9]{3}-[0-9]{2}-[0-9]{2}T[0-9]{2}:[0-9]{2}:[0-9]{2}(?:Z|[+-](?:(?:0[0-9]|1[0-3]):[0-5][0-9]|14:00))\z/',$d['refundedAt']))throw new UnprocessableEntityHttpException('Use an explicit-offset actual refund time.');$text=str_ends_with($d['refundedAt'],'Z')?substr($d['refundedAt'],0,-1).'+00:00':$d['refundedAt'];$date=\DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:sP',$text);if(!$date||$date->format('Y-m-d\TH:i:sP')!==$text||$date>new \DateTimeImmutable())throw new UnprocessableEntityHttpException('Use a valid actual refund time that has occurred.');$d['refundedAt']=$date->setTimezone(new \DateTimeZone('UTC'));return $d;
    }
    private function query(CustomerCredit $credit,WorkspaceAccess $a): \Doctrine\ORM\QueryBuilder
    {
        return $this->em->getRepository(CustomerCreditRefund::class)->createQueryBuilder('f')->where('f.credit=:credit AND f.companyId=:company AND f.bureauId=:agency AND f.clientId=:client')->setParameter('credit',$credit)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->setParameter('client',$credit->getClientId());
    }
    public function record(Utilisateur $user,Request $request,int $clientId,int $creditId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$clientId,$creditId):array{
            $current=$this->lockedAccess($user,$a,true);$this->policies->lockedPricingSnapshot($current);$credit=$this->source($current,$clientId,$creditId,true);$balance=$this->history->review($creditId,$current,true);
            $existing=$this->em->getRepository(CustomerCreditRefund::class)->createQueryBuilder('f')->where('f.bureauId=:agency AND f.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($credit,$d))return $existing->data();throw new ConflictHttpException('This request key identifies another credit refund.');}
            if($credit->getUsageVersion()!==$d['expectedCreditVersion'])throw new ConflictHttpException('Use the current credit version.');$amount=WorkspacePricingMoney::cents($d['amount'],false);if($amount>$balance['availableCents'])throw new ConflictHttpException('Refund exceeds available customer credit.');
            $account=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->where('a.id=:id AND a.companyId=:company AND a.bureau=:agency')->setParameter('id',$d['accountId'])->setParameter('company',$current->membership->getCompany()->getId())->setParameter('agency',$current->bureau)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if(!$account)throw new NotFoundHttpException('Outgoing account not found.');$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);
            if($d['refundedAt']<$account->getOpenedAt()||$d['refundedAt']<new \DateTimeImmutable($balance['recorded_at'],new \DateTimeZone('UTC')))throw new ConflictHttpException('Refund cannot predate credit creation or account opening.');
            if($d['refundedAt']<new \DateTimeImmutable($balance['latestRecordedAt'],new \DateTimeZone('UTC')))throw new ConflictHttpException('Refund cannot predate current credit events.');
            $cash=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];if(WorkspacePricingMoney::cents($cash,false)<$amount)throw new ConflictHttpException('Recorded outgoing funds are insufficient.');
            $customer=$this->em->getConnection()->fetchAssociative('SELECT nom,prenom FROM client WHERE id=? AND bureau_id=?',[$clientId,$current->bureau->getId()]);$snapshot=['number'=>'CR-'.$current->membership->getCompany()->getId().'-'.$creditId.'-'.$credit->getUsageVersion(),'company'=>$current->membership->getCompany()->getNom(),'agency'=>$current->bureau->getNom(),'customer'=>trim($customer['nom'].' '.$customer['prenom']),'reservationId'=>(int)$balance['reservation_id'],'creditId'=>$creditId,'sourceReceiptId'=>(int)$balance['source_receipt_id'],'account'=>$account->data()['name'],'channel'=>$account->getKind()==='cash'?'Espèces':'Banque (saisie manuelle)','amount'=>$d['amount'],'refundedAt'=>$d['refundedAt']->format(DATE_ATOM),'actorUserId'=>$user->getId(),'reason'=>$d['reason'],'confirmedActualRefund'=>true];$this->documents->render($snapshot);
            $payment=(new Paiement())->setMontant(WorkspacePricingMoney::format(-$amount))->setDatePaiement($d['refundedAt'])->setStatut(StatusEnum::PAYEE)->setModePaiement($account->getKind()==='cash'?'especes':'virement')->setNote($d['reason'])->setCreePar($user)->setCreeAu(new \DateTimeImmutable('now',new \DateTimeZone('UTC')));$this->em->persist($payment);$this->em->flush();$entry=FinancialAccountEntry::customerCreditRefund($account,$payment,$user->getId(),$d['reason']);$refund=new CustomerCreditRefund($credit,$payment,$entry,$account,$user->getId(),$d,WorkspacePricingMoney::format($balance['availableCents']-$amount),$snapshot);$this->em->persist($entry);$this->em->persist($refund);$this->em->flush();$credit->recordRefund($refund);$this->em->flush();$this->activity->logCreate('CustomerCreditRefund',$refund->getId(),$refund->data(),$current->bureau);return $refund->data();
        });
    }
    public function listing(Utilisateur $user,Request $request,int $clientId,int $creditId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$clientId,$creditId):array{$credit=$this->source($a,$clientId,$creditId,false);$balance=$this->history->review($creditId,$a);$q=$this->query($credit,$a);$total=(int)(clone $q)->select('COUNT(f.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('f.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['data'=>array_map(fn(CustomerCreditRefund $f)=>$f->data(),$rows),'creditVersion'=>(int)$balance['usage_version'],'availableCredit'=>WorkspacePricingMoney::format($balance['availableCents']),'refundedAmount'=>$balance['refunded_amount'],'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
    private function refund(CustomerCredit $credit,WorkspaceAccess $a,int $id,bool $lock): CustomerCreditRefund
    {
        $q=$this->query($credit,$a)->andWhere('f.id=:id')->setParameter('id',$id)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$f=$q->getOneOrNullResult();if(!$f)throw new NotFoundHttpException('Credit refund not found.');if($lock)$this->em->refresh($f,LockMode::PESSIMISTIC_WRITE);return $f;
    }
    public function printReceipt(Utilisateur $user,Request $request,int $clientId,int $creditId,int $refundId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);$d=$this->json($request);if(array_diff(array_keys($d),['reason']))throw new UnprocessableEntityHttpException('Unsupported receipt fields.');$reason=$d['reason']??null;if($reason!==null&&(!is_string($reason)||mb_strlen($reason)>1000))throw new UnprocessableEntityHttpException('Invalid extra-copy reason.');$reason=is_string($reason)?trim($reason):null;
        return $this->em->wrapInTransaction(function()use($user,$a,$clientId,$creditId,$refundId,$reason):array{$current=$this->lockedAccess($user,$a,false);$policy=$this->policies->lockedPricingSnapshot($current);$credit=$this->source($current,$clientId,$creditId,true);$this->history->review($creditId,$current,true);$refund=$this->refund($credit,$current,$refundId,true);$limit=$policy['effective']['refundReceiptPrintLimit'];$count=(int)$this->em->getConnection()->fetchOne('SELECT COUNT(*) FROM credit_refund_receipt_access WHERE refund_id=? FOR UPDATE',[$refundId]);$extra=$limit!==-1&&$count>=$limit;if($extra&&!$current->allows('receipt.extra_copy'))throw new AccessDeniedHttpException('Additional receipt copy permission is required.');if($extra&&($reason===null||$reason===''))throw new UnprocessableEntityHttpException('An additional-copy reason is required.');$pdf=$this->documents->render($refund->getReceiptSnapshot());$event=new CreditRefundReceiptAccess($refund,$user->getId(),$current->membership->getCompany()->getId(),$current->bureau->getId(),$limit,$extra,$reason);$this->em->persist($event);$this->em->flush();$this->activity->logCreate('CreditRefundReceiptAccess',$event->getId(),$event->data(),$current->bureau);return ['pdf'=>$pdf,'filename'=>$refund->getReceiptNumber().'.pdf'];});
    }
    public function receiptHistory(Utilisateur $user,Request $request,int $clientId,int $creditId,int $refundId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$clientId,$creditId,$refundId):array{$credit=$this->source($a,$clientId,$creditId,false);$this->history->review($creditId,$a);$refund=$this->refund($credit,$a,$refundId,false);$q=$this->em->getRepository(CreditRefundReceiptAccess::class)->createQueryBuilder('e')->where('e.refund=:refund AND e.companyId=:company AND e.bureauId=:agency')->setParameter('refund',$refund)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(e.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('e.id','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['data'=>array_map(fn(CreditRefundReceiptAccess $e)=>$e->data(),$rows),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
}
