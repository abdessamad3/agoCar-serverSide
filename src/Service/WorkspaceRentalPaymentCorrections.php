<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\{AgencyMembership,RentalPaymentCorrection,RentalPaymentReceipt,Reservation,RentalConfirmation,Utilisateur,FinancialAccountEntry};
use App\Enum\StatusEnum;
use App\Security\Workspace\{WorkspaceAccess,WorkspaceAccessResolver,WorkspaceRequestContext};
use Doctrine\DBAL\LockMode;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpKernel\Exception\{AccessDeniedHttpException,BadRequestHttpException,ConflictHttpException,HttpException,NotFoundHttpException,UnprocessableEntityHttpException};

final class WorkspaceRentalPaymentCorrections
{
    public function __construct(private EntityManagerInterface $em,private WorkspaceRequestContext $context,private WorkspaceAccessResolver $resolver,private WorkspaceRentalPaymentHistory $history,private FinancialAccountLedger $ledger,private WorkspaceAcceptedPrices $prices,private WorkspaceHistoricalPaymentSource $sources,private ActivityLogService $activity,private CashSettlementHistory $cashSettlements,private WorkspaceCustomerCreditHistory $credits) {}
    private function authorize(WorkspaceAccess $a,bool $write,string $writePermission='payment.correct'): void
    {
        foreach(['rental.view','customer.view','vehicle.view','pricing.view'] as $p)if(!$a->allows($p))throw new AccessDeniedHttpException('Payment correction context permission is required.');
        if($write?!$a->allows($writePermission):(!$a->allows('payment.correct')&&!$a->allows('report.financial_view')&&!$a->allows('payment.record')))throw new AccessDeniedHttpException('Payment correction permission is required.');
    }
    private function source(WorkspaceAccess $a,int $id,int $receiptId,bool $lock): array
    {
        $r=$this->sources->rental($a,$id,$lock);
        $q=$this->em->getRepository(RentalPaymentReceipt::class)->createQueryBuilder('p')->where('p.id=:id AND p.reservation=:r AND p.companyId=:company AND p.bureauId=:agency')->setParameter('id',$receiptId)->setParameter('r',$r)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$receipt=$q->getOneOrNullResult();if(!$receipt)throw new NotFoundHttpException('Payment receipt not found.');if($lock){$this->em->refresh($receipt,LockMode::PESSIMISTIC_WRITE);if($receipt->getActiveCorrection())$this->em->refresh($receipt->getActiveCorrection(),LockMode::PESSIMISTIC_WRITE);}if(!$receipt->matchesSource($r,$a->membership->getCompany()->getId(),$a->bureau->getId()))throw new NotFoundHttpException('Payment receipt not found.');return [$r,$receipt];
    }
    private function payload(Request $request): array
    {
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{'))throw new BadRequestHttpException('A JSON object is required.');if(array_diff(array_keys($d),['expectedVersion','requestKey','reason','correctedAmount']))throw new UnprocessableEntityHttpException('Unsupported correction fields.');if(!array_key_exists('expectedVersion',$d))throw new HttpException(428,'Current rental version is required.');if(!is_int($d['expectedVersion'])||$d['expectedVersion']<1)throw new UnprocessableEntityHttpException('Positive rental version is required.');if(!is_string($d['requestKey']??null)||!preg_match('/\A[A-Za-z0-9_-]{8,80}\z/',$d['requestKey']))throw new UnprocessableEntityHttpException('Use an 8–80 character request key.');if(!is_string($d['reason']??null)||trim($d['reason'])===''||mb_strlen($d['reason'])>1000)throw new UnprocessableEntityHttpException('A correction reason is required.');$d['reason']=trim($d['reason']);$amount=WorkspacePricingMoney::cents($d['correctedAmount']??null,false);if($amount<=0)throw new UnprocessableEntityHttpException('Use the separately authorized void operation for a zero amount.');$d['correctedAmount']=WorkspacePricingMoney::format($amount);return $d;
    }
    /** Review original excess-backed receipts without retracting credit or posting money. */
    public function excessPreview(Utilisateur $user,Request $request,int $id,int $receiptId,bool $void=false): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true,$void?'payment.cancel':'payment.correct');
        if(!$a->allows('report.financial_view'))throw new AccessDeniedHttpException('Financial viewing is required to review credit and account effects.');
        try{$d=json_decode($request->getContent(),true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new BadRequestHttpException('Invalid JSON.');}
        if(!is_array($d)||!str_starts_with(ltrim($request->getContent()),'{')||array_diff(array_keys($d),['expectedVersion','expectedCreditVersion','correctedAmount']))throw new UnprocessableEntityHttpException('Use only current rental/credit versions and the corrected actual amount.');
        foreach(['expectedVersion','expectedCreditVersion'] as $key){if(!array_key_exists($key,$d))throw new HttpException(428,'Current rental and credit versions are required.');if(!is_int($d[$key])||$d[$key]<1)throw new UnprocessableEntityHttpException('Positive rental and credit versions are required.');}
        $new=WorkspacePricingMoney::cents($d['correctedAmount']??($void?'0.00':null),false);if(($void&&$new!==0)||(!$void&&$new<=0))throw new UnprocessableEntityHttpException('Use the separate zero-amount void review for an erroneous receipt.');
        return $this->em->getConnection()->transactional(function($db)use($user,$a,$d,$id,$receiptId,$new,$void):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);
            $assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);
            $a=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($a,true,$void?'payment.cancel':'payment.correct');if(!$a->allows('report.financial_view'))throw new AccessDeniedHttpException('Current financial viewing permission is required.');
            [$r,$receipt]=$this->source($a,$id,$receiptId,true);$this->em->refresh($receipt->getPayment(),LockMode::PESSIMISTIC_WRITE);$data=$receipt->data();
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null||$receipt->getVoid()!==null||$receipt->getActiveCorrection()!==null||$receipt->getPayment()->getStatut()!==StatusEnum::PAYEE)throw new ConflictHttpException('Review the current original excess-backed confirmed receipt.');
            foreach(['vehicle_delivery','vehicle_return_inspection'] as $table)if($db->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id=? LIMIT 1 FOR UPDATE',[$id]))throw new ConflictHttpException('Operational evidence requires its dedicated correction review.');
            $creditId=$db->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=? AND company_id=? AND bureau_id=? FOR UPDATE',[$receiptId,$a->membership->getCompany()->getId(),$a->bureau->getId()]);
            if(!$creditId||$data['customerCreditAmount']==='0.00')throw new ConflictHttpException('Use this review for a receipt that originally retained excess as customer credit.');
            $credit=$this->credits->review((int)$creditId,$a,true);if((int)$credit['usage_version']!==$d['expectedCreditVersion'])throw new ConflictHttpException('Customer credit changed; review its current uses/refunds first.');
            $history=$this->history->review($r,$a);if($history['refundedCents']!==0)throw new ConflictHttpException('Dependent rental refunds require a dedicated settlement review.');
            $price=$this->prices->current($r,$a,true);$confirmation=$r->getWorkspaceConfirmation();if(!$price||!$confirmation||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal()||$data['acceptedPriceId']!==$price->getId()||$data['confirmationId']!==$confirmation->getId())throw new ConflictHttpException('Review the original accepted and confirmed agreement.');
            $account=$receipt->getAccount();$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);$balance=$this->ledger->balances([$account],$a,true)[$account->getId()]['recordedBalance'];
            $old=WorkspacePricingMoney::cents($history['correctedReceiptAmounts'][$receiptId],false);if($old===$new)throw new ConflictHttpException('The corrected actual receipt is unchanged.');
            $principal=WorkspacePricingMoney::cents($history['effectiveReceiptAmounts'][$receiptId],false);$total=WorkspacePricingMoney::cents($r->getTotal(),false);$otherPaid=$history['collectedCents']-$principal;
            if($principal<=0||$otherPaid<0||$otherPaid+$principal>$total)throw new ConflictHttpException('Review the current rental allocations.');
            $newPrincipal=min($total-$otherPaid,$new);$newCredit=$new-$newPrincipal;
            $committed=$credit['usedCents']+$credit['refundedCents'];$shortfall=max(0,$committed-$newCredit);$proposedBalance=WorkspacePricingMoney::cents($balance)+$new-$old;
            $newPaid=$history['collectedCents']+$newPrincipal-$principal;$issues=[];if($r->getDeletedAt()!==null)$issues[]='rental_archived';
            if($shortfall>0)$issues[]='credit_already_used_or_refunded';
            if($proposedBalance<0)$issues[]='dependent_account_movements';if($proposedBalance>WorkspacePricingMoney::MAX)$issues[]='account_money_limit';
            if($account->getArchivedAt()!==null)$issues[]='account_archived';
            if($account->getKind()==='cash')foreach($this->cashSettlements->inspect($account,$a,true)['byId'] as $state)
                if($state['status']==='approved'&&$data['ledgerEntryId']<=$state['request']['cutoffEntryId']){$issues[]='linked_cash_settlement_review_required';break;}
            return [...($void?['operation'=>'void']:[]),'reservationId'=>$id,'receiptId'=>$receiptId,'creditId'=>(int)$creditId,'requestVersion'=>$r->getWorkspaceDraftVersion(),'creditVersion'=>(int)$credit['usage_version'],
                'originalReceivedAmount'=>WorkspacePricingMoney::format($old),'correctedReceivedAmount'=>WorkspacePricingMoney::format($new),'accountChange'=>WorkspacePricingMoney::format($new-$old),
                'allocationModel'=>'current_rental_balance','agreedRentalTotal'=>$r->getTotal(),'otherRentalPaidAmount'=>WorkspacePricingMoney::format($otherPaid),'originalRentalAllocatedAmount'=>WorkspacePricingMoney::format($principal),'proposedRentalAllocatedAmount'=>WorkspacePricingMoney::format($newPrincipal),
                'currentRentalPaidAmount'=>WorkspacePricingMoney::format($history['collectedCents']),'proposedRentalPaidAmount'=>WorkspacePricingMoney::format($newPaid),
                'proposedRentalDebt'=>WorkspacePricingMoney::format(max(0,WorkspacePricingMoney::cents($r->getTotal(),false)-$newPaid)),
                'originalCreditAmount'=>WorkspacePricingMoney::format($credit['effectiveAmountCents']),'proposedCreditAmount'=>WorkspacePricingMoney::format($newCredit),'creditChange'=>WorkspacePricingMoney::format($newCredit-$credit['effectiveAmountCents']),
                'creditAlreadyUsed'=>WorkspacePricingMoney::format($credit['usedCents']),'creditAlreadyRefunded'=>WorkspacePricingMoney::format($credit['refundedCents']),
                'currentAvailableCredit'=>WorkspacePricingMoney::format($credit['availableCents']),'proposedAvailableCredit'=>$shortfall>0?null:WorkspacePricingMoney::format($newCredit-$committed),'creditShortfall'=>WorkspacePricingMoney::format($shortfall),
                'accountBalance'=>$account->getSharedBank()?null:$balance,'proposedAccountBalance'=>$account->getSharedBank()||$proposedBalance>WorkspacePricingMoney::MAX?null:WorkspacePricingMoney::format($proposedBalance),...($account->getSharedBank()?['accountBalanceVisible'=>false]:[]),
                'issues'=>$issues,'advisoryOnly'=>true,'executionAvailable'=>false,'creditChangeReviewRequired'=>$newCredit!==$credit['effectiveAmountCents'],
                'correctionRecorded'=>false,'creditChanged'=>false,'newCashMovement'=>'0.00','currency'=>'MAD'];
        });
    }
    public function record(Utilisateur $user,Request $request,int $id,int $receiptId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,true);$d=$this->payload($request);
        return $this->em->wrapInTransaction(function()use($user,$a,$d,$id,$receiptId):array{
            $this->em->refresh($user,LockMode::PESSIMISTIC_WRITE);$this->resolver->lockSharedBanks($a);$this->em->refresh($a->bureau,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($a->membership,LockMode::PESSIMISTIC_WRITE);$assignment=$this->em->getRepository(AgencyMembership::class)->findOneBy(['membership'=>$a->membership,'bureau'=>$a->bureau]);if($assignment)$this->em->refresh($assignment,LockMode::PESSIMISTIC_WRITE);$current=$this->resolver->resolve($user,$a->membership->getCompany()->getId(),$a->bureau->getId());$this->authorize($current,true);[$r,$receipt]=$this->source($current,$id,$receiptId,true);$payment=$receipt->getPayment();$this->em->refresh($payment,LockMode::PESSIMISTIC_WRITE);$history=$this->history->review($r,$current);$account=$receipt->getAccount();$this->em->refresh($account,LockMode::PESSIMISTIC_WRITE);$cash=$this->ledger->balances([$account],$current,true)[$account->getId()]['recordedBalance'];
            $existing=$this->em->getRepository(RentalPaymentCorrection::class)->createQueryBuilder('c')->where('c.bureauId=:agency AND c.requestKey=:key')->setParameter('agency',$current->bureau->getId())->setParameter('key',$d['requestKey'])->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($existing){$this->em->refresh($existing,LockMode::PESSIMISTIC_WRITE);if($existing->matches($id,$receiptId,$d,$current->membership->getCompany()->getId(),$current->bureau->getId()))return $existing->data();throw new ConflictHttpException('This key identifies another payment correction.');}
            $this->cashSettlements->assertHistoricalCorrectionAllowed($account,$receipt->data()['ledgerEntryId'],$current);
            if($r->getWorkspaceDraftVersion()!==$d['expectedVersion']||$r->getReservationStatus()!=='confirmed'||$r->getWorkspaceCancellation()!==null||$receipt->getVoid()!==null||$payment->getStatut()!==StatusEnum::PAYEE)throw new ConflictHttpException('Use the current confirmed rental and active receipt.');
            foreach(['vehicle_delivery','vehicle_return_inspection'] as $table)if($this->em->getConnection()->fetchOne('SELECT id FROM '.$table.' WHERE reservation_id=? LIMIT 1 FOR UPDATE',[$id]))throw new ConflictHttpException('Delivered rentals require operational correction settlement.');$data=$receipt->data();if($data['customerCreditAmount']!=='0.00'||$this->em->getConnection()->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=? LIMIT 1 FOR UPDATE',[$receiptId]))throw new ConflictHttpException('Excess-backed receipts require credit retraction review.');if($history['refundedCents']!==0)throw new ConflictHttpException('Dependent refunds require settlement review.');
            $old=WorkspacePricingMoney::cents($history['correctedReceiptAmounts'][$receiptId],false);$new=WorkspacePricingMoney::cents($d['correctedAmount'],false);$delta=$new-$old;$paid=$history['collectedCents']+$delta;if($delta===0)throw new ConflictHttpException('The corrected amount is unchanged.');if($paid<0||$paid>WorkspacePricingMoney::cents($r->getTotal(),false))throw new ConflictHttpException('Correction requires an excess-credit allocation workflow.');$balance=WorkspacePricingMoney::cents($cash,false);if($balance+$delta<0||$balance+$delta>WorkspacePricingMoney::MAX)throw new ConflictHttpException('Review dependent account movements or monetary limits.');
            $price=$this->prices->current($r,$current,true);$confirmation=$this->em->getRepository(RentalConfirmation::class)->createQueryBuilder('f')->where('f.reservation=:r')->setParameter('r',$r)->getQuery()->setLockMode(LockMode::PESSIMISTIC_WRITE)->getOneOrNullResult();if($confirmation)$this->em->refresh($confirmation,LockMode::PESSIMISTIC_WRITE);if(!$price||!$confirmation||!$confirmation->matchesScope($current->membership->getCompany()->getId(),$current->bureau->getId())||$confirmation->data()['acceptedPriceId']!==$price->getId()||$confirmation->data()['agreedTotal']!==$r->getTotal()||$data['acceptedPriceId']!==$price->getId()||$data['confirmationId']!==$confirmation->getId())throw new ConflictHttpException('Review the retained confirmed agreement.');
            $at=new \DateTimeImmutable('now',new \DateTimeZone('UTC'));$entry=FinancialAccountEntry::paymentCorrection($account,$receiptId,$d['expectedVersion'],WorkspacePricingMoney::format($delta),$user->getId(),$d['reason'],$at);$proof=new RentalPaymentCorrection($r,$receipt,$entry,$user->getId(),$d,WorkspacePricingMoney::format($old),WorkspacePricingMoney::format($paid),$at);$this->em->persist($entry);$this->em->persist($proof);$this->em->flush();$receipt->recordCorrection($proof);$r->setMontantPaye(WorkspacePricingMoney::format($paid))->setWorkspaceDraftVersion($d['expectedVersion']+1);$this->em->flush();$this->activity->logCreate('RentalPaymentCorrection',$proof->getId(),$proof->data(),$current->bureau);return $proof->data();
        });
    }
    public function exportHistory(Utilisateur $user,Request $request,int $id,int $receiptId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);
        if(!$a->allows('report.financial_view')||!$a->allows('list.export'))throw new AccessDeniedHttpException('Financial viewing and export authority are required.');
        if($request->query->all()!==[])throw new UnprocessableEntityHttpException('This export contains the complete receipt correction history; omit pagination and unsupported filters.');
        return $this->em->getConnection()->transactional(function()use($a,$user,$request,$id,$receiptId):array{
            [$r,$receipt]=$this->source($a,$id,$receiptId,false);$history=$this->history->review($r,$a,false);
            $all=Request::create('/correction-history','GET',['page'=>1,'limit'=>ScopedTableDocument::MAX_ROWS],server:$request->server->all());$result=$this->listing($user,$all,$id,$receiptId);
            if($result['meta']['total']>ScopedTableDocument::MAX_ROWS)throw new HttpException(413,'This history is too long for direct export.');
            $rows=[];$details=[];foreach($result['data'] as $x){
                $rows[]=[$x['id'],$x['recordedAt'],($x['operation']??null)==='void'?'Annulation de saisie':'Correction',$x['oldAmount'],$x['newAmount'],$x['adjustmentAmount'],$x['oldCreditAmount']??'—',$x['newCreditAmount']??'—',$x['actorUserId']];
                $details[]=['Correction #'.$x['id'],$x['reason']];
            }
            $void=$receipt->getVoid()?->data()??($history['excessVoids'][$receiptId]??null);
            if($receipt->getVoid())$details[]=['Annulation de saisie',$void['recordedAt'].' — Utilisateur '.$void['actorUserId'].' — '.$void['reason']];
            $filters=['Réservation'=>'#'.$id,'Paiement'=>'#'.$receiptId,'État du paiement'=>$void?'Annulé':'Actif','Affectation actuelle au loyer (MAD)'=>$result['currentAmount']];
            if(isset($result['sourceCredit']))$filters['Crédit actuellement disponible (MAD)']=$result['sourceCredit']['availableAmount'];
            return ['title'=>'Historique des corrections — Réservation #'.$id,'sheet'=>'Corrections','context'=>['company'=>$a->membership->getCompany()->getNom(),'agency'=>$a->bureau->getNom(),'generatedAt'=>(new \DateTimeImmutable('now',new \DateTimeZone('UTC')))->format(DATE_ATOM)],
                'filters'=>$filters,'headers'=>['ID','Date (UTC)','Action','Avant (MAD)','Après (MAD)','Écart (MAD)','Crédit avant (MAD)','Crédit après (MAD)','Utilisateur'],
                'rows'=>$rows,'moneyColumns'=>[3,4,5,6,7],'details'=>$details];
        });
    }
    private function excessHistory(Reservation $r,RentalPaymentReceipt $receipt,WorkspaceAccess $a,array $history,Request $request): array
    {
        $creditId=$this->em->getConnection()->fetchOne('SELECT id FROM customer_credit WHERE source_receipt_id=? AND company_id=? AND bureau_id=?',[$receipt->getId(),$a->membership->getCompany()->getId(),$a->bureau->getId()]);
        if(!$creditId)throw new ConflictHttpException('Original excess receipt credit requires reconciliation.');
        $credit=$this->credits->review((int)$creditId,$a);
        $q=$this->em->getRepository(\App\Entity\ExcessPaymentCorrection::class)->createQueryBuilder('x')->where('x.receipt=:receipt AND x.companyId=:company AND x.bureauId=:agency')
            ->setParameter('receipt',$receipt)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());
        $total=(int)(clone $q)->select('COUNT(x.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));
        $head=(clone $q)->select('x.id')->orderBy('x.sourceVersion','DESC')->setMaxResults(1)->getQuery()->getOneOrNullResult();
        $rows=$q->orderBy('x.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();
        return ['data'=>array_map(static fn($x)=>$x->data()+['type'=>'excess_receipt'],$rows),
            'currentAmount'=>$history['effectiveReceiptAmounts'][$receipt->getId()],'lastCorrectedAmount'=>$history['correctedReceiptAmounts'][$receipt->getId()],
            'currentReceivedAmount'=>$history['correctedReceiptAmounts'][$receipt->getId()],'currentRentalAllocatedAmount'=>$history['effectiveReceiptAmounts'][$receipt->getId()],
            'activeCorrectionId'=>null,'activeExcessCorrectionId'=>$head===null?null:(int)$head['id'],'requestVersion'=>$r->getWorkspaceDraftVersion(),'currentRentalPaidAmount'=>WorkspacePricingMoney::format($history['collectedCents']),'currentRentalDebt'=>WorkspacePricingMoney::format(max(0,WorkspacePricingMoney::cents($r->getTotal(),false)-$history['collectedCents'])),
            'correctionType'=>'excess_receipt','sourceCredit'=>['id'=>(int)$creditId,'originalAmount'=>$credit['amount'],'amount'=>WorkspacePricingMoney::format($credit['effectiveAmountCents']),
                'availableAmount'=>WorkspacePricingMoney::format($credit['availableCents']),'usedAmount'=>$credit['used_amount'],'usedForCancellationFees'=>WorkspacePricingMoney::format($credit['feeConsumedCents']),'usedForRentals'=>WorkspacePricingMoney::format($credit['usedCents']-$credit['feeConsumedCents']),'refundedAmount'=>$credit['refunded_amount'],'creditVersion'=>(int)$credit['usage_version']],
            'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];
    }
    public function listing(Utilisateur $user,Request $request,int $id,int $receiptId): array
    {
        $a=$this->context->selectedAgency($user,$request);$this->authorize($a,false);return $this->em->getConnection()->transactional(function()use($a,$request,$id,$receiptId):array{[$r,$receipt]=$this->source($a,$id,$receiptId,false);$history=$this->history->review($r,$a,false);if($receipt->getExcessAmount()!=='0.00')return $this->excessHistory($r,$receipt,$a,$history,$request);$q=$this->em->getRepository(RentalPaymentCorrection::class)->createQueryBuilder('c')->where('c.receipt=:receipt AND c.companyId=:company AND c.bureauId=:agency')->setParameter('receipt',$receipt)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId());$total=(int)(clone $q)->select('COUNT(c.id)')->getQuery()->getSingleScalarResult();$page=max(1,$request->query->getInt('page',1));$limit=min(100,max(1,$request->query->getInt('limit',20)));$rows=$q->orderBy('c.sourceVersion','DESC')->setFirstResult(($page-1)*$limit)->setMaxResults($limit)->getQuery()->getResult();return ['data'=>array_map(fn(RentalPaymentCorrection $c)=>$c->data(),$rows),'currentAmount'=>$history['effectiveReceiptAmounts'][$receiptId],'lastCorrectedAmount'=>$history['correctedReceiptAmounts'][$receiptId],'activeCorrectionId'=>$receipt->getActiveCorrection()?->getId(),'requestVersion'=>$r->getWorkspaceDraftVersion(),'meta'=>['total'=>$total,'page'=>$page,'limit'=>$limit]];});
    }
}
