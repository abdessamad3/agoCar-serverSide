<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\FinancialAccount;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Internal integrity check. Callers authorize and lock the account before writes. */
final class FinancialAccountLedger
{
    public function __construct(private EntityManagerInterface $em) {}
    public function balances(array $accounts, WorkspaceAccess $access, bool $lock=false): array
    {
        if (!$accounts) return [];
        if ($lock && !$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Ledger locking requires a transaction.');
        foreach ($accounts as $a) if ($a->getBureau()->getId()!==$access->bureau->getId() || $a->getCompanyId()!==$access->membership->getCompany()->getId()) throw new ConflictHttpException('Financial ledger scope mismatch.');
        $ids=array_map(fn(FinancialAccount $a)=>$a->getId(),$accounts);$db=$this->em->getConnection();
        $sql="SELECT e.account_id, SUM(e.amount) AS balance, COUNT(*) AS entries,
            SUM(CASE WHEN e.kind='opening_balance' AND e.entry_key='opening' THEN 1 ELSE 0 END) AS openings,
            SUM(CASE WHEN e.kind='opening_balance' AND e.entry_key='opening' THEN e.amount ELSE 0 END) AS opening_amount,
            SUM(CASE WHEN e.company_id<>a.company_id OR e.bureau_id<>a.bureau_id THEN 1
                WHEN e.kind='opening_balance' AND e.entry_key='opening' AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL AND rv.id IS NULL AND e.occurred_at=a.opened_at THEN 0
                WHEN e.kind='rental_payment' AND rp.id IS NOT NULL AND rp.account_id=a.id AND rp.company_id=a.company_id AND rp.bureau_id=a.bureau_id
                    AND rp.amount=e.amount AND p.montant=e.amount AND rp.received_at=e.occurred_at AND p.date_paiement=rp.received_at AND e.amount>0 AND p.deleted_at IS NULL
                    AND ((pv.id IS NULL AND p.statut='payee') OR (pv.id IS NOT NULL AND p.statut='annulee' AND pv.reservation_id=rp.reservation_id AND pv.company_id=rp.company_id AND pv.bureau_id=rp.bureau_id AND pv.client_id=rp.client_id AND pv.vehicle_id=rp.vehicle_id AND pv.account_id=a.id AND pv.amount=rp.amount AND rp.allocated_amount=rp.amount AND cc.id IS NULL
                        AND pve.kind='payment_void' AND pve.entry_key=CONCAT('void-payment:',p.id) AND pve.account_id=a.id AND pve.company_id=a.company_id AND pve.bureau_id=a.bureau_id AND pve.amount=-pv.amount AND pve.occurred_at=pv.recorded_at)) AND p.credit_id IS NULL
                    AND rp.allocated_amount>0 AND rp.allocated_amount<=rp.amount
                    AND ((rp.allocated_amount=rp.amount AND cc.id IS NULL) OR (rp.allocated_amount<rp.amount AND rp.retain_excess_as_credit=1 AND cc.amount=rp.amount-rp.allocated_amount AND cc.company_id=rp.company_id AND cc.bureau_id=rp.bureau_id AND cc.client_id=rp.client_id))
                    AND p.reservation_id=rp.reservation_id AND e.entry_key=CONCAT('payment:',p.id) THEN 0
                WHEN e.kind='rental_refund' AND rf.id IS NOT NULL AND rp.id IS NULL AND rf.account_id=a.id AND rf.company_id=a.company_id AND rf.bureau_id=a.bureau_id
                    AND -rf.amount=e.amount AND outgoing.montant=e.amount AND e.amount<0 AND outgoing.statut='payee' AND outgoing.deleted_at IS NULL AND outgoing.credit_id IS NULL
                    AND outgoing.date_paiement=rf.refunded_at AND e.occurred_at=rf.refunded_at AND outgoing.reservation_id=cancelled.reservation_id AND e.entry_key=CONCAT('refund:',outgoing.id)
                    THEN 0
                WHEN e.kind='cancellation_fee_payment' AND fp.id IS NOT NULL AND rp.id IS NULL AND rf.id IS NULL AND fp.account_id=a.id AND fp.company_id=a.company_id AND fp.bureau_id=a.bureau_id
                    AND fp.amount=e.amount AND fee.montant=e.amount AND e.amount>0 AND fee.statut='payee' AND fee.deleted_at IS NULL AND fee.credit_id IS NULL AND fee.reservation_id IS NULL
                    AND fp.received_at=e.occurred_at AND fee.date_paiement=fp.received_at AND e.entry_key=CONCAT('fee-payment:',fee.id)
                    AND fd.action='approve' AND fd.approved_amount>0 AND fd.company_id=fp.company_id AND fd.bureau_id=fp.bureau_id AND fd.client_id=fp.client_id AND fd.vehicle_id=fp.vehicle_id
                    THEN 0
                WHEN e.kind='customer_credit_refund' AND cf.id IS NOT NULL AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.account_id=a.id AND cf.company_id=a.company_id AND cf.bureau_id=a.bureau_id
                    AND -cf.amount=e.amount AND credit_out.montant=e.amount AND e.amount<0 AND credit_out.statut='payee' AND credit_out.deleted_at IS NULL AND credit_out.credit_id IS NULL AND credit_out.reservation_id IS NULL
                    AND credit_out.date_paiement=cf.refunded_at AND e.occurred_at=cf.refunded_at AND e.entry_key=CONCAT('credit-refund:',credit_out.id)
                    AND credit_source.company_id=cf.company_id AND credit_source.bureau_id=cf.bureau_id AND credit_source.client_id=cf.client_id
                    THEN 0
                WHEN e.kind='payment_void' AND rv.id IS NOT NULL AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL
                    AND rv.account_id=a.id AND rv.company_id=a.company_id AND rv.bureau_id=a.bureau_id AND rv.reservation_id=vrp.reservation_id AND rv.client_id=vrp.client_id AND rv.vehicle_id=vrp.vehicle_id
                    AND vrp.account_id=a.id AND vrp.company_id=a.company_id AND vrp.bureau_id=a.bureau_id AND vrp.amount=rv.amount AND vrp.allocated_amount=rv.amount AND void_credit.id IS NULL
                    AND prior.account_id=a.id AND prior.company_id=a.company_id AND prior.bureau_id=a.bureau_id AND prior.kind='rental_payment' AND prior.amount=rv.amount AND prior.entry_key=CONCAT('payment:',vp.id) AND prior.occurred_at=vrp.received_at
                    AND vp.reservation_id=vrp.reservation_id AND vp.montant=rv.amount AND vp.statut='annulee' AND vp.deleted_at IS NULL AND vp.credit_id IS NULL AND vp.date_paiement=vrp.received_at
                    AND -rv.amount=e.amount AND e.amount<0 AND e.entry_key=CONCAT('void-payment:',vp.id) AND e.occurred_at=rv.recorded_at
                    THEN 0 ELSE 1 END) AS invalid
            FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id
            LEFT JOIN rental_payment_receipt rp ON rp.ledger_entry_id=e.id LEFT JOIN customer_credit cc ON cc.source_receipt_id=rp.id LEFT JOIN paiement p ON p.id=rp.payment_id
            LEFT JOIN rental_payment_void pv ON pv.receipt_id=rp.id LEFT JOIN financial_account_entry pve ON pve.id=pv.ledger_entry_id
            LEFT JOIN rental_refund rf ON rf.ledger_entry_id=e.id LEFT JOIN paiement outgoing ON outgoing.id=rf.payment_id LEFT JOIN rental_cancellation cancelled ON cancelled.id=rf.cancellation_id
            LEFT JOIN cancellation_fee_payment fp ON fp.ledger_entry_id=e.id LEFT JOIN paiement fee ON fee.id=fp.payment_id LEFT JOIN rental_cancellation_fee_decision fd ON fd.id=fp.decision_id
            LEFT JOIN customer_credit_refund cf ON cf.ledger_entry_id=e.id LEFT JOIN paiement credit_out ON credit_out.id=cf.payment_id LEFT JOIN customer_credit credit_source ON credit_source.id=cf.credit_id
            LEFT JOIN rental_payment_void rv ON rv.ledger_entry_id=e.id LEFT JOIN rental_payment_receipt vrp ON vrp.id=rv.receipt_id LEFT JOIN paiement vp ON vp.id=vrp.payment_id LEFT JOIN financial_account_entry prior ON prior.id=vrp.ledger_entry_id LEFT JOIN customer_credit void_credit ON void_credit.source_receipt_id=vrp.id
            WHERE e.account_id IN (?) GROUP BY e.account_id".($lock?' FOR UPDATE':'');
        $rows=$db->fetchAllAssociative($sql,[$ids],[ArrayParameterType::INTEGER]);$result=[];$opening=[];
        foreach($rows as $row){
            if((int)$row['invalid']!==0 || (int)$row['openings']!==1)throw new ConflictHttpException('Financial account ledger requires scope/opening/payment review.');
            $result[(int)$row['account_id']]=['recordedBalance'=>$row['balance'],'entryCount'=>(int)$row['entries']];$opening[(int)$row['account_id']]=$row['opening_amount'];
        }
        foreach($accounts as $a){
            if(!isset($result[$a->getId()]))throw new ConflictHttpException('Financial account opening evidence is missing.');
            if($opening[$a->getId()]!==$a->getOpeningAmount())throw new ConflictHttpException('Financial account opening amount requires review.');
        }
        return $result;
    }
}
