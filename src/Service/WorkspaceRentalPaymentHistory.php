<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal current evidence review; caller authorizes and locks the scoped parent. */
final class WorkspaceRentalPaymentHistory
{
    public function __construct(private EntityManagerInterface $em, private WorkspaceCustomerCreditHistory $credits,private WorkspacePaymentCorrectionHistory $corrections,private CashSettlementHistory $cashSettlements) {}
    /** Current payment history must be fully represented by scoped receipt and ledger evidence. */
    public function review(Reservation $r, WorkspaceAccess $a, bool $lock = true): array
    {
        if (!$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Payment reconciliation requires a transaction.');
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT p.id,p.montant,p.statut,p.deleted_at,p.credit_id,
            pv.id AS void_id,pv.cash_correction_id AS void_cash_correction,pv.source_correction_id AS void_source_correction,pv.settlement_portion AS void_settlement_portion,pv.ledger_entry_id AS void_entry_id,pv.reservation_id AS void_rental,pv.company_id AS void_company,pv.bureau_id AS void_agency,pv.client_id AS void_client,pv.vehicle_id AS void_vehicle,pv.amount AS void_amount,pv.account_id AS void_account,pv.recorded_at AS void_at,ve.amount AS void_entry_amount,ve.kind AS void_kind,ve.entry_key AS void_key,ve.account_id AS void_entry_account,ve.company_id AS void_entry_company,ve.bureau_id AS void_entry_agency,ve.occurred_at AS void_entry_at,
            rp.id AS receipt_id,rp.active_correction_id,rp.source_version AS receipt_source_version,e.id AS ledger_entry_id,rp.reservation_id AS proof_reservation,rp.company_id,rp.bureau_id,rp.client_id,rp.vehicle_id,rp.amount,rp.allocated_amount,rp.retain_excess_as_credit,rp.account_id,cc.id AS customer_credit_id,cc.amount AS customer_credit_amount,cc.company_id AS credit_company,cc.bureau_id AS credit_agency,cc.client_id AS credit_client,
            a.company_id AS account_company,a.bureau_id AS account_agency,rp.received_at,p.date_paiement,e.occurred_at,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account
            FROM paiement p LEFT JOIN rental_payment_receipt rp ON rp.payment_id=p.id LEFT JOIN customer_credit cc ON cc.source_receipt_id=rp.id LEFT JOIN rental_payment_void pv ON pv.receipt_id=rp.id LEFT JOIN financial_account_entry ve ON ve.id=pv.ledger_entry_id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account a ON a.id=rp.account_id
            WHERE p.reservation_id=? AND p.montant>=0 ORDER BY p.id'.($lock?' FOR UPDATE':''),[$r->getId()]);$sum=0;$payments=[];$voided=[];$effective=[];$corrected=[];
        $corrections=$this->corrections->review($r,$a,$rows,$lock);$cashStates=[];
        foreach($rows as $row){
            if(!$row['receipt_id']||(int)$row['proof_reservation']!==$r->getId()||(int)$row['account_company']!==$a->membership->getCompany()->getId()||(int)$row['account_agency']!==$a->bureau->getId()||$row['received_at']!==$row['date_paiement']||$row['received_at']!==$row['occurred_at']||($row['void_id']?$row['statut']!=='annulee':$row['statut']!=='payee')||$row['deleted_at']!==null||$row['credit_id']!==null||(int)$row['company_id']!==$a->membership->getCompany()->getId()||(int)$row['bureau_id']!==$a->bureau->getId()
                ||(int)$row['client_id']!==$r->getClient()->getId()||(int)$row['vehicle_id']!==$r->getVoiture()->getId()||$row['montant']!==$row['amount']||$row['ledger_amount']!==$row['amount']
                ||$row['kind']!=='rental_payment'||$row['entry_key']!=='payment:'.$row['id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id'])throw new ConflictHttpException('Payment history requires scoped ledger reconciliation.');
            $actual=WorkspacePricingMoney::cents($row['amount'],false);$amount=WorkspacePricingMoney::cents($row['allocated_amount'],false);$excess=$actual-$amount;$current=$corrections[(int)$row['receipt_id']]['amount']??$row['amount'];$currentCents=WorkspacePricingMoney::cents($current,false);$corrected[(int)$row['receipt_id']]=$current;
            if($amount<=0||$excess<0||($excess===0&&$row['customer_credit_id']!==null)||($excess>0&&(!(bool)$row['retain_excess_as_credit']||!$row['customer_credit_id']||$row['customer_credit_amount']!==WorkspacePricingMoney::format($excess)||(int)$row['credit_company']!==(int)$row['company_id']||(int)$row['credit_agency']!==(int)$row['bureau_id']||(int)$row['credit_client']!==(int)$row['client_id'])))throw new ConflictHttpException('Rental allocation and excess credit require reconciliation.');
            if($row['void_id']){
                $accountId=(int)$row['account_id'];$account=$this->em->find(\App\Entity\FinancialAccount::class,$accountId);if($lock&&$account)$this->em->refresh($account,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
                if($row['void_cash_correction']!==null||$row['void_settlement_portion']!==null||$row['void_source_correction']!==null)
                    if(!$account||$account->getKind()!=='cash'||$row['void_cash_correction']===null||$row['void_settlement_portion']===null)throw new ConflictHttpException('Linked payment void source requires reconciliation.');
                if($account&&$account->getKind()==='cash'){
                    $cashStates[$accountId]??=$this->cashSettlements->inspect($account,$a,$lock);
                    foreach($cashStates[$accountId]['byId'] as $settlement)if($settlement['status']==='approved'&&(int)$row['ledger_entry_id']<=$settlement['request']['cutoffEntryId']&&(int)$row['void_entry_id']>$settlement['decision']['ledgerEntryId']&&$row['void_cash_correction']===null)throw new ConflictHttpException('Previously counted cash void is missing its settlement link.');
                }
                if((int)$row['void_rental']!==$r->getId()||(int)$row['void_company']!==(int)$row['company_id']||(int)$row['void_agency']!==(int)$row['bureau_id']||(int)$row['void_client']!==(int)$row['client_id']||(int)$row['void_vehicle']!==(int)$row['vehicle_id']||(int)$row['void_account']!==(int)$row['account_id']||$row['void_amount']!==$current||$excess!==0||$row['void_kind']!=='payment_void'||$row['void_key']!=='void-payment:'.$row['id']||$row['void_entry_amount']!==WorkspacePricingMoney::format(-$currentCents)||(int)$row['void_entry_account']!==(int)$row['account_id']||(int)$row['void_entry_company']!==(int)$row['company_id']||(int)$row['void_entry_agency']!==(int)$row['bureau_id']||$row['void_at']!==$row['void_entry_at'])throw new ConflictHttpException('Payment void history requires reconciliation.');
                $voided[(int)$row['id']]=true;$effective[(int)$row['receipt_id']]='0.00';continue;
            }
            $amount=$corrections[(int)$row['receipt_id']]['latestId']!==null?$currentCents:$amount;$effective[(int)$row['receipt_id']]=WorkspacePricingMoney::format($amount);
            if($amount<=0||$sum>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Payment history exceeds supported monetary limits.');$sum+=$amount;
            $payments[]=['receiptId'=>(int)$row['receipt_id'],'paymentId'=>(int)$row['id'],'ledgerEntryId'=>(int)$row['ledger_entry_id'],'accountId'=>(int)$row['account_id'],'amount'=>WorkspacePricingMoney::format($amount),'receivedAt'=>(new \DateTimeImmutable($row['received_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM)];
        }
        $outgoing=$this->em->getConnection()->fetchAllAssociative("SELECT p.id,p.montant,p.statut,p.deleted_at,p.credit_id,p.date_paiement,
            rf.id AS refund_id,rf.amount,rf.company_id,rf.bureau_id,rf.client_id,rf.vehicle_id,rf.account_id,rf.refunded_at,e.id AS ledger_entry_id,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,
            a.company_id AS account_company,a.bureau_id AS account_agency,c.reservation_id AS proof_reservation,
            JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.reviewedSettlement.amountToRefund')) AS original_due,
            JSON_UNQUOTE(JSON_EXTRACT(c.assessment,'$.paidSettlement')) AS paid_settlement
            FROM paiement p LEFT JOIN rental_refund rf ON rf.payment_id=p.id LEFT JOIN rental_cancellation c ON c.id=rf.cancellation_id
            LEFT JOIN financial_account_entry e ON e.id=rf.ledger_entry_id LEFT JOIN financial_account a ON a.id=rf.account_id
            WHERE p.reservation_id=? AND p.montant<0 ORDER BY p.id".($lock?' FOR UPDATE':''),[$r->getId()]);$refunded=0;$refunds=[];
        foreach($outgoing as $row){
            if(!$row['refund_id']||(int)$row['proof_reservation']!==$r->getId()||$row['paid_settlement']!=='true'||$row['original_due']!==$row['amount']
                ||(int)$row['company_id']!==$a->membership->getCompany()->getId()||(int)$row['bureau_id']!==$a->bureau->getId()||(int)$row['client_id']!==$r->getClient()->getId()||(int)$row['vehicle_id']!==$r->getVoiture()->getId()
                ||(int)$row['account_company']!==(int)$row['company_id']||(int)$row['account_agency']!==(int)$row['bureau_id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id']
                ||$row['statut']!=='payee'||$row['deleted_at']!==null||$row['credit_id']!==null||$row['date_paiement']!==$row['refunded_at']||$row['occurred_at']!==$row['refunded_at']||$row['kind']!=='rental_refund'||$row['entry_key']!=='refund:'.$row['id']||$row['ledger_amount']!==$row['montant'])throw new ConflictHttpException('Refund history requires scoped ledger reconciliation.');
            $amount=WorkspacePricingMoney::cents($row['amount'],false);
            if($amount<=0||WorkspacePricingMoney::cents($row['montant'])!==-$amount||$refunded>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Refund history has unsupported amounts.');$refunded+=$amount;
            $refunds[]=['refundId'=>(int)$row['refund_id'],'paymentId'=>(int)$row['id'],'ledgerEntryId'=>(int)$row['ledger_entry_id'],'accountId'=>(int)$row['account_id'],'amount'=>$row['amount']];
        }
        $uses=$this->em->getConnection()->fetchAllAssociative('SELECT * FROM customer_credit_use WHERE reservation_id=? ORDER BY id'.($lock?' FOR UPDATE':''),[$r->getId()]);$applied=0;$reviewed=[];$openUses=[];
        foreach($uses as $use){
            if((int)$use['company_id']!==$a->membership->getCompany()->getId()||(int)$use['bureau_id']!==$a->bureau->getId()||(int)$use['client_id']!==$r->getClient()->getId()||(int)$use['vehicle_id']!==$r->getVoiture()->getId())throw new ConflictHttpException('Credit use scope requires reconciliation.');
            $credit=(int)$use['credit_id'];if(!isset($reviewed[$credit]))$reviewed[$credit]=$this->credits->review($credit,$a,$lock);if(isset($reviewed[$credit]['restoredUseIds'][(int)$use['id']])||isset($reviewed[$credit]['feeAllocatedUseIds'][(int)$use['id']]))continue;$openUses[]=$use;$amount=WorkspacePricingMoney::cents($use['amount'],false);if($amount<=0||$applied>WorkspacePricingMoney::MAX-$amount)throw new ConflictHttpException('Credit use has unsupported amounts.');$applied+=$amount;
        }
        if($sum>WorkspacePricingMoney::MAX-$applied)throw new ConflictHttpException('Rental settlement exceeds supported amounts.');
        if($refunded>$sum||$sum-$refunded+$applied!==WorkspacePricingMoney::cents($r->getMontantPaye()??'0.00',false))throw new ConflictHttpException('Recorded paid total does not match scoped payment history.');
        return ['collectedCents'=>$sum-$refunded+$applied,'creditAppliedCents'=>$applied,'openCreditUses'=>$openUses,'grossCollectedCents'=>$sum,'refundedCents'=>$refunded,'effectiveReceiptAmounts'=>$effective,'correctedReceiptAmounts'=>$corrected,'voidedPaymentIds'=>$voided,'payments'=>$payments,'refunds'=>$refunds];
    }
    public function assertNoCollections(Reservation $r,WorkspaceAccess $a): void
    {
        $h=$this->review($r,$a);
        if($h['collectedCents']!==0||$h['grossCollectedCents']!==0||$h['refundedCents']!==0||$h['creditAppliedCents']!==0)throw new ConflictHttpException('Payment history requires financial cancellation/refund review.');
    }

}
