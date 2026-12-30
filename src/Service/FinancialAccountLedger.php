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
    public function __construct(private EntityManagerInterface $em, private WorkspaceAccountTransferHistory $transfers, private FinancialAccountStateHistory $states, private WorkspaceExpenseEvidence $expenses, private FinancialOpeningHistory $openingHistory, private SharedBankStateHistory $sharedStates, private SharedBankOpeningHistory $sharedOpenings,private CashSettlementHistory $cashSettlements,private ExcessPaymentCorrectionProof $excessCorrections,private VehicleBankPaymentEvidence $bankPayments) {}
    public function balances(array $accounts, WorkspaceAccess $access, bool $lock=false): array
    {
        $result=$this->localBalances($accounts,$access,$lock);
        if($lock){$banks=[];foreach($accounts as $account)if($account->getSharedBank())$banks[$account->getSharedBank()->getId()]=$account->getSharedBank();
            foreach($banks as $bank){$global=$this->sharedBalance($bank,$access,true);foreach($accounts as $account)if($account->getSharedBank()?->getId()===$bank->getId())$result[$account->getId()]['recordedBalance']=$global['recordedBankBalance'];}
        }
        return $result;
    }

    /** Internal integrity review of transfer counterparts; grants no visibility. */
    public function reconcileCompanyAccounts(array $accounts,WorkspaceAccess $access,bool $lock=false): void
    {
        if(!$this->em->getConnection()->isTransactionActive()){
            $this->em->getConnection()->transactional(function()use($accounts,$access,$lock):void{$this->reconcileCompanyAccounts($accounts,$access,$lock);});return;
        }
        $groups=[];$agencyIds=[];
        foreach($accounts as $account){if($lock)$this->em->refresh($account,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);$agencyIds[]=$account->getBureau()->getId();}
        $agencyCompanies=$agencyIds?$this->em->getConnection()->fetchAllKeyValue('SELECT id,company_id FROM bureau WHERE id IN (?)'.($lock?' FOR UPDATE':''),[array_values(array_unique($agencyIds))],[ArrayParameterType::INTEGER]):[];
        foreach($accounts as $account){
            if($account->getCompanyId()!==$access->membership->getCompany()->getId()||(int)($agencyCompanies[$account->getBureau()->getId()]??0)!==$access->membership->getCompany()->getId())throw new ConflictHttpException('Transfer counterpart company requires reconciliation.');
            $groups[$account->getBureau()->getId()][]=$account;
        }
        ksort($groups);foreach($groups as $group){$scope=new WorkspaceAccess($access->membership,$group[0]->getBureau(),[],[]);$this->balances($group,$scope,$lock);}
    }

    /** Internal reconciliation only; callers must authorize global visibility before returning it. */
    public function sharedBalance(\App\Entity\SharedBankAccount $bank,WorkspaceAccess $access,bool $lock=false): array
    {
        if(!$this->em->getConnection()->isTransactionActive())return $this->em->getConnection()->transactional(fn()=>$this->sharedBalance($bank,$access,$lock));
        if($lock)$this->em->refresh($bank,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);
        if($bank->getCompany()->getId()!==$access->membership->getCompany()->getId())throw new ConflictHttpException('Shared bank company mismatch.');
        $state=$this->sharedStates->review($bank,$lock);
        $opening=$this->sharedOpenings->review($bank,$lock);
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{$query=$this->em->getRepository(FinancialAccount::class)->createQueryBuilder('a')->select('a','b')->innerJoin('a.bureau','b')->where('a.sharedBank=:bank')->setParameter('bank',$bank)->orderBy('a.id','ASC')->getQuery();if($lock)$query->setLockMode(\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);$accounts=$query->getResult();}finally{if($filtered)$filters->enable('soft_delete');}
        $definition=$bank->definition();$expected=$definition['agencyIds'];$actual=[];$total=0;$entries=0;
        foreach($accounts as $account){if($lock)$this->em->refresh($account,\Doctrine\DBAL\LockMode::PESSIMISTIC_WRITE);$agency=$account->getBureau();$actual[]=$agency->getId();
            if($account->getCompanyId()!==$bank->getCompany()->getId()||$agency->getCompany()?->getId()!==$bank->getCompany()->getId()||$account->getKind()!=='bank'
                ||$account->getOpeningAmount()!==($agency->getId()===$definition['openingAgencyId']?$definition['openingAmount']:'0.00')||$account->getOpenedAt()->format(DATE_ATOM)!==$definition['openedAt'])throw new ConflictHttpException('Shared bank channels require reconciliation.');
            $scope=new WorkspaceAccess($access->membership,$agency,[],[]);$balance=$this->localBalances([$account],$scope,$lock,true)[$account->getId()];
            $total+=WorkspacePricingMoney::cents($balance['recordedBalance']);$entries+=$balance['entryCount'];
        }
        sort($actual);if($actual!==$expected)throw new ConflictHttpException('Shared bank agency links require reconciliation.');
        if($state['status']==='archived'&&$total!==0)throw new ConflictHttpException('Archived shared bank balance requires reconciliation.');
        return ['recordedBankBalance'=>WorkspacePricingMoney::format($total),'entryCount'=>$entries,'agencyIds'=>$expected]+$state+$opening;
    }

    private function localBalances(array $accounts, WorkspaceAccess $access, bool $lock=false, bool $sharedStateReviewed=false): array
    {
        if (!$accounts) return [];
        if (!$lock && !$this->em->getConnection()->isTransactionActive()) {
            return $this->em->getConnection()->transactional(fn() => $this->balances($accounts, $access, false));
        }
        if ($lock && !$this->em->getConnection()->isTransactionActive()) throw new \LogicException('Ledger locking requires a transaction.');
        foreach ($accounts as $a) if ($a->getBureau()->getId()!==$access->bureau->getId() || $a->getCompanyId()!==$access->membership->getCompany()->getId()) throw new ConflictHttpException('Financial ledger scope mismatch.');
        foreach($accounts as $a)if($bank=$a->getSharedBank()){
            if(!$sharedStateReviewed){$this->sharedStates->review($bank,$lock);$this->sharedOpenings->review($bank,$lock);}
            $d=$bank->definition();$expected=$a->getBureau()->getId()===$d['openingAgencyId']?$d['openingAmount']:'0.00';
            if($bank->getCompany()->getId()!==$a->getCompanyId()||!in_array($a->getBureau()->getId(),$d['agencyIds'],true)||$a->getKind()!=='bank'||$a->getOpeningAmount()!==$expected||$a->getOpenedAt()->format(DATE_ATOM)!==$d['openedAt'])throw new ConflictHttpException('Shared bank channel scope requires reconciliation.');
        }
        $ids=array_map(fn(FinancialAccount $a)=>$a->getId(),$accounts);$db=$this->em->getConnection();
        $this->states->review($accounts,$access,$lock);
        $this->transfers->review($ids,$access,$lock);
        $this->expenses->reviewAccounts($ids,$access,$lock);
        $correctedOpenings = $this->openingHistory->review($accounts, $lock);
        $this->cashSettlements->reviewAccounts(array_values(array_filter($accounts,fn(FinancialAccount $a)=>$a->getKind()==='cash')),$access,$lock);
        $this->excessCorrections->reviewAccounts($ids,$access,$lock);
        $this->bankPayments->reviewAccounts($ids,$access,$lock);
        $sql="SELECT e.account_id, SUM(e.amount) AS balance, COUNT(*) AS entries,
            SUM(CASE WHEN e.kind='opening_balance' AND e.entry_key='opening' THEN 1 ELSE 0 END) AS openings,
            SUM(CASE WHEN e.kind='opening_balance' AND e.entry_key='opening' THEN e.amount ELSE 0 END) AS opening_amount,
            SUM(CASE WHEN e.company_id<>a.company_id OR e.bureau_id<>a.bureau_id THEN 1
                WHEN cl.id IS NOT NULL AND (e.kind<>'cash_settlement_reversal' OR a.kind<>'cash' OR a.shared_bank_id IS NOT NULL) THEN 1
                WHEN e.kind='rental_excess_correction' AND exc.id IS NOT NULL AND exc.account_id=a.id AND exc.company_id=a.company_id AND exc.bureau_id=a.bureau_id AND exc.adjustment_amount=e.amount THEN 0
                WHEN e.kind='opening_balance' AND e.entry_key='opening' AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL AND rv.id IS NULL AND cx.id IS NULL AND e.occurred_at=a.opened_at THEN 0
                WHEN e.kind IN ('account_transfer_out','account_transfer_in','transfer_bank_fee') AND atf.id IS NOT NULL THEN 0
                WHEN e.kind='expense_payment' AND exp.id IS NOT NULL THEN 0
                WHEN e.kind='vehicle_bank_payment' AND bp.id IS NOT NULL AND bp.account_id=a.id AND bp.company_id=a.company_id AND bp.bureau_id=a.bureau_id AND -bp.amount=e.amount THEN 0
                WHEN e.kind='cash_settlement_reversal' AND a.kind='cash' AND a.shared_bank_id IS NULL AND cl.account_id=a.id AND cl.company_id=a.company_id AND cl.bureau_id=a.bureau_id
                    AND cl.actor_user_id=e.actor_user_id AND cl.reason=e.reason AND cl.recorded_at=e.occurred_at AND cl.recorded_at=e.recorded_at
                    AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL AND rv.id IS NULL AND cx.id IS NULL AND oc.id IS NULL AND exp.id IS NULL AND atf.id IS NULL AND csd.id IS NULL THEN 0
                WHEN e.kind='opening_correction' AND oc.id IS NOT NULL AND oc.account_id=a.id AND oc.company_id=a.company_id AND oc.bureau_id=a.bureau_id THEN 0
                WHEN e.kind='cash_settlement' AND a.kind='cash' AND a.shared_bank_id IS NULL AND csd.outcome='approve' AND csr.account_id=a.id AND csr.company_id=a.company_id AND csr.bureau_id=a.bureau_id
                    AND csd.company_id=a.company_id AND csd.bureau_id=a.bureau_id AND csd.actor_user_id=e.actor_user_id AND e.reason=csd.reason
                    AND csr.amount=e.amount AND e.entry_key=CONCAT('cash-settlement:',csr.id) AND e.occurred_at=csd.recorded_at AND e.recorded_at=csd.recorded_at
                    AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL AND rv.id IS NULL AND cx.id IS NULL AND oc.id IS NULL AND exp.id IS NULL AND atf.id IS NULL THEN 0
                WHEN e.kind='rental_payment' AND rp.id IS NOT NULL AND rp.account_id=a.id AND rp.company_id=a.company_id AND rp.bureau_id=a.bureau_id
                    AND rp.amount=e.amount AND p.montant=e.amount AND rp.received_at=e.occurred_at AND p.date_paiement=rp.received_at AND e.amount>0 AND p.deleted_at IS NULL
                    AND ((pv.id IS NULL AND p.statut='payee') OR (pv.id IS NOT NULL AND p.statut='annulee' AND pv.reservation_id=rp.reservation_id AND pv.company_id=rp.company_id AND pv.bureau_id=rp.bureau_id AND pv.client_id=rp.client_id AND pv.vehicle_id=rp.vehicle_id AND pv.account_id=a.id AND pv.amount=COALESCE(ac.new_amount,rp.amount) AND rp.allocated_amount=rp.amount AND cc.id IS NULL
                        AND pve.kind='payment_void' AND pve.entry_key=CONCAT('void-payment:',p.id) AND pve.account_id=a.id AND pve.company_id=a.company_id AND pve.bureau_id=a.bureau_id AND pve.amount=-pv.amount AND pve.occurred_at=pv.recorded_at)) AND p.credit_id IS NULL
                    AND ((rp.active_correction_id IS NULL AND ac.id IS NULL) OR (ac.id IS NOT NULL AND ac.receipt_id=rp.id AND ac.reservation_id=rp.reservation_id AND ac.company_id=a.company_id AND ac.bureau_id=a.bureau_id AND ac.account_id=a.id AND ac.client_id=rp.client_id AND ac.vehicle_id=rp.vehicle_id AND ac.new_amount>0 AND ac.old_amount>0 AND ac.new_amount<>ac.old_amount AND ac.adjustment_amount=ac.new_amount-ac.old_amount AND rp.allocated_amount=rp.amount AND cc.id IS NULL))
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
                    AND ((rv.cash_correction_id IS NULL AND rv.settlement_portion IS NULL AND rv.source_correction_id IS NULL) OR (a.kind='cash' AND a.shared_bank_id IS NULL AND vlc.id IS NOT NULL AND vlc.account_id=a.id AND vlc.company_id=a.company_id AND vlc.bureau_id=a.bureau_id AND rv.settlement_portion>=0 AND (rv.source_correction_id <=> vrp.active_correction_id) AND vlc.actor_user_id=rv.actor_user_id AND vlc.reason=rv.reason AND vlc.recorded_at=rv.recorded_at))
                    AND rv.account_id=a.id AND rv.company_id=a.company_id AND rv.bureau_id=a.bureau_id AND rv.reservation_id=vrp.reservation_id AND rv.client_id=vrp.client_id AND rv.vehicle_id=vrp.vehicle_id
                    AND vrp.account_id=a.id AND vrp.company_id=a.company_id AND vrp.bureau_id=a.bureau_id AND COALESCE(vac.new_amount,vrp.amount)=rv.amount AND vrp.allocated_amount=vrp.amount AND void_credit.id IS NULL
                    AND prior.account_id=a.id AND prior.company_id=a.company_id AND prior.bureau_id=a.bureau_id AND prior.kind='rental_payment' AND prior.amount=vrp.amount AND prior.entry_key=CONCAT('payment:',vp.id) AND prior.occurred_at=vrp.received_at
                    AND vp.reservation_id=vrp.reservation_id AND vp.montant=vrp.amount AND vp.statut='annulee' AND vp.deleted_at IS NULL AND vp.credit_id IS NULL AND vp.date_paiement=vrp.received_at
                    AND -rv.amount=e.amount AND e.amount<0 AND e.entry_key=CONCAT('void-payment:',vp.id) AND e.occurred_at=rv.recorded_at
                    THEN 0
                WHEN e.kind='payment_correction' AND cx.id IS NOT NULL AND rp.id IS NULL AND rf.id IS NULL AND fp.id IS NULL AND cf.id IS NULL AND rv.id IS NULL
                    AND ((cx.cash_correction_id IS NULL AND cx.settlement_portion IS NULL) OR (a.kind='cash' AND a.shared_bank_id IS NULL AND clc.id IS NOT NULL AND clc.account_id=a.id AND clc.company_id=a.company_id AND clc.bureau_id=a.bureau_id AND cx.settlement_portion>=0 AND clc.actor_user_id=cx.actor_user_id AND clc.reason=cx.reason AND clc.recorded_at=cx.recorded_at))
                    AND cx.company_id=a.company_id AND cx.bureau_id=a.bureau_id AND cx.account_id=a.id AND cx.reservation_id=crp.reservation_id AND cx.client_id=crp.client_id AND cx.vehicle_id=crp.vehicle_id
                    AND crp.company_id=a.company_id AND crp.bureau_id=a.bureau_id AND crp.account_id=a.id AND crp.amount=crp.allocated_amount AND correction_credit.id IS NULL
                    AND cp.reservation_id=crp.reservation_id AND cp.montant=crp.amount AND cp.statut IN ('payee','annulee') AND cp.deleted_at IS NULL AND cp.credit_id IS NULL AND cp.date_paiement=crp.received_at
                    AND cprior.account_id=a.id AND cprior.company_id=a.company_id AND cprior.bureau_id=a.bureau_id AND cprior.kind='rental_payment' AND cprior.amount=crp.amount AND cprior.entry_key=CONCAT('payment:',cp.id) AND cprior.occurred_at=crp.received_at
                    AND cx.new_amount>0 AND cx.old_amount>0 AND cx.new_amount<>cx.old_amount AND cx.adjustment_amount=cx.new_amount-cx.old_amount AND cx.adjustment_amount=e.amount AND cx.recorded_at=e.occurred_at AND e.entry_key=CONCAT('payment-correction:',crp.id,':',cx.source_version)
                    AND ((cx.previous_correction_id IS NULL AND cx.old_amount=crp.amount) OR (prev.id IS NOT NULL AND prev.receipt_id=crp.id AND prev.new_amount=cx.old_amount AND prev.source_version<cx.source_version AND prev.company_id=a.company_id AND prev.bureau_id=a.bureau_id AND prev.account_id=a.id))
                    THEN 0 ELSE 1 END) AS invalid
            FROM financial_account_entry e JOIN financial_account a ON a.id=e.account_id
            LEFT JOIN excess_payment_correction exc ON exc.ledger_entry_id=e.id
            LEFT JOIN cash_settlement_correction cl ON cl.entry_id=e.id
            LEFT JOIN cash_settlement_decision csd ON csd.entry_id=e.id LEFT JOIN cash_settlement_request csr ON csr.id=csd.request_id
            LEFT JOIN financial_opening_correction oc ON oc.entry_id=e.id
            LEFT JOIN expense_payment_receipt exp ON exp.entry_id=e.id
            LEFT JOIN vehicle_bank_payment bp ON bp.entry_id=e.id
            LEFT JOIN financial_account_transfer atf ON atf.outgoing_entry_id=e.id OR atf.incoming_entry_id=e.id OR atf.bank_fee_entry_id=e.id
            LEFT JOIN rental_payment_receipt rp ON rp.ledger_entry_id=e.id LEFT JOIN customer_credit cc ON cc.source_receipt_id=rp.id LEFT JOIN paiement p ON p.id=rp.payment_id LEFT JOIN rental_payment_correction ac ON ac.id=rp.active_correction_id
            LEFT JOIN rental_payment_void pv ON pv.receipt_id=rp.id LEFT JOIN financial_account_entry pve ON pve.id=pv.ledger_entry_id
            LEFT JOIN rental_refund rf ON rf.ledger_entry_id=e.id LEFT JOIN paiement outgoing ON outgoing.id=rf.payment_id LEFT JOIN rental_cancellation cancelled ON cancelled.id=rf.cancellation_id
            LEFT JOIN cancellation_fee_payment fp ON fp.ledger_entry_id=e.id LEFT JOIN paiement fee ON fee.id=fp.payment_id LEFT JOIN rental_cancellation_fee_decision fd ON fd.id=fp.decision_id
            LEFT JOIN customer_credit_refund cf ON cf.ledger_entry_id=e.id LEFT JOIN paiement credit_out ON credit_out.id=cf.payment_id LEFT JOIN customer_credit credit_source ON credit_source.id=cf.credit_id
            LEFT JOIN rental_payment_void rv ON rv.ledger_entry_id=e.id LEFT JOIN rental_payment_receipt vrp ON vrp.id=rv.receipt_id LEFT JOIN paiement vp ON vp.id=vrp.payment_id LEFT JOIN rental_payment_correction vac ON vac.id=vrp.active_correction_id LEFT JOIN financial_account_entry prior ON prior.id=vrp.ledger_entry_id LEFT JOIN customer_credit void_credit ON void_credit.source_receipt_id=vrp.id
            LEFT JOIN cash_settlement_correction vlc ON vlc.id=rv.cash_correction_id
            LEFT JOIN rental_payment_correction cx ON cx.ledger_entry_id=e.id LEFT JOIN rental_payment_receipt crp ON crp.id=cx.receipt_id LEFT JOIN paiement cp ON cp.id=crp.payment_id LEFT JOIN financial_account_entry cprior ON cprior.id=crp.ledger_entry_id LEFT JOIN customer_credit correction_credit ON correction_credit.source_receipt_id=crp.id LEFT JOIN rental_payment_correction prev ON prev.id=cx.previous_correction_id
            LEFT JOIN cash_settlement_correction clc ON clc.id=cx.cash_correction_id
            WHERE e.account_id IN (?) GROUP BY e.account_id".($lock?' FOR UPDATE':'');
        $rows=$db->fetchAllAssociative($sql,[$ids],[ArrayParameterType::INTEGER]);$result=[];$opening=[];
        foreach($rows as $row){
            if((int)$row['invalid']!==0 || (int)$row['openings']!==1)throw new ConflictHttpException('Financial account ledger requires scope/opening/payment review.');
            $result[(int)$row['account_id']]=['recordedBalance'=>$row['balance'],'entryCount'=>(int)$row['entries']];$opening[(int)$row['account_id']]=$row['opening_amount'];
        }
        foreach($accounts as $a){
            if(!isset($result[$a->getId()]))throw new ConflictHttpException('Financial account opening evidence is missing.');
            if($opening[$a->getId()]!==$a->getOpeningAmount())throw new ConflictHttpException('Financial account opening amount requires review.');
            if($a->isArchived()&&!$a->getSharedBank()&&WorkspacePricingMoney::cents($result[$a->getId()]['recordedBalance'])!==0)throw new ConflictHttpException('Archived account balance requires reconciliation.');
            $result[$a->getId()] += $correctedOpenings[$a->getId()];
        }
        return $result;
    }
}
