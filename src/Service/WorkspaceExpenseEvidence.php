<?php
declare(strict_types=1);
namespace App\Service;
use App\Entity\{WorkspaceExpenseRecord,Depense};
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\{ArrayParameterType,LockMode};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException,NotFoundHttpException};

/** Retained expense definition and actual payments, independent of account balance review. */
final class WorkspaceExpenseEvidence
{
    public function __construct(private EntityManagerInterface $em){}
    public function source(WorkspaceAccess $a,int $id,bool $lock,bool $recordId=false): WorkspaceExpenseRecord
    {
        $filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{
            $q=$this->em->getRepository(WorkspaceExpenseRecord::class)->createQueryBuilder('r')->select('r','e')->innerJoin('r.expense','e')->where(($recordId?'r.id':'e.id').'=:id AND r.companyId=:company AND r.bureauId=:agency')->setParameter('id',$id)->setParameter('company',$a->membership->getCompany()->getId())->setParameter('agency',$a->bureau->getId())->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$r=$q->getOneOrNullResult();if(!$r)throw new NotFoundHttpException('Registered expense not found.');if($lock){$this->em->refresh($r,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($r->getExpense(),LockMode::PESSIMISTIC_WRITE);}return $r;
        }finally{if($filtered)$filters->enable('soft_delete');}
    }
    public function review(WorkspaceExpenseRecord $record,WorkspaceAccess $a,bool $lock): array{return $this->reviewMany([$record],$a,$lock)[$record->getId()];}
    /** Bounded query batches for supplier/report totals and account integrity review. */
    public function reviewMany(array $records,WorkspaceAccess $a,bool $lock): array
    {
        $result=[];$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();$db=$this->em->getConnection();
        foreach(array_chunk($records,400) as $chunk){
            $ids=[];$expenseIds=[];$suppliers=[];$vehicles=[];$byExpense=[];
            foreach($chunk as $record){$d=$record->data();$e=$record->getExpense();$gross=WorkspacePricingMoney::cents($d['amount']);
                if($d['companyId']!==$company||$d['agencyId']!==$agency||$e->getBureau()?->getId()!==$agency||$gross<=0||$e->getMontant()!==$d['amount']||$e->getTypeDepense()!==$d['category']||$e->getDescription()!==$d['description']||$e->getDateDebut()->format(DATE_ATOM)!==$d['incurredAt']||$e->getVoiture()?->getId()!==$d['vehicleId'])throw new ConflictHttpException('Expense definition requires scoped reconciliation.');
                $ids[]=$record->getId();$expenseIds[]=$e->getId();$byExpense[$e->getId()]=$record->getId();if($d['supplierId']!==null)$suppliers[]=$d['supplierId'];if($d['vehicleId']!==null)$vehicles[]=$d['vehicleId'];
            }
            $supplierScopes=$suppliers?$db->fetchAllKeyValue('SELECT id,bureau_id FROM fournisseur WHERE id IN (?)'.($lock?' FOR UPDATE':''),[array_values(array_unique($suppliers))],[ArrayParameterType::INTEGER]):[];
            $vehicleScopes=$vehicles?$db->fetchAllKeyValue('SELECT v.id,b.company_id FROM voiture v JOIN bureau b ON b.id=v.bureau_id WHERE v.id IN (?)'.($lock?' FOR UPDATE':''),[array_values(array_unique($vehicles))],[ArrayParameterType::INTEGER]):[];
            $all=$db->fetchAllAssociative('SELECT p.id AS payment_id,p.depense_id,p.montant,p.date_paiement,p.note,p.payment_type,p.payment_method,p.cree_par_id,p.cree_au,p.deleted_at,
                r.id,r.record_id,r.account_id,r.company_id,r.bureau_id,r.actor_user_id,r.source_version,r.amount,r.paid_after_payment,r.paid_at,r.recorded_at,r.reason,
                e.id AS entry_id,e.account_id AS entry_account,e.company_id AS entry_company,e.bureau_id AS entry_agency,e.kind,e.entry_key,e.amount AS entry_amount,e.occurred_at,e.recorded_at AS entry_recorded,e.actor_user_id AS entry_actor,e.reason AS entry_reason,
                a.company_id AS account_company,a.bureau_id AS account_agency,a.kind AS account_kind
                FROM paiement_depense p LEFT JOIN expense_payment_receipt r ON r.payment_id=p.id LEFT JOIN financial_account_entry e ON e.id=r.entry_id LEFT JOIN financial_account a ON a.id=r.account_id
                WHERE p.depense_id IN (?) OR r.record_id IN (?) ORDER BY r.source_version,p.id'.($lock?' FOR UPDATE':''),[$expenseIds,$ids],[ArrayParameterType::INTEGER,ArrayParameterType::INTEGER]);
            $grouped=[];foreach($all as $row){$id=$byExpense[(int)$row['depense_id']]??(int)$row['record_id'];$grouped[$id][]=$row;}
            $counts=$db->fetchAllKeyValue('SELECT record_id,COUNT(*) FROM expense_payment_receipt WHERE record_id IN (?) GROUP BY record_id'.($lock?' FOR UPDATE':''),[$ids],[ArrayParameterType::INTEGER]);
            foreach($chunk as $record){$d=$record->data();if($d['supplierId']!==null&&(int)($supplierScopes[$d['supplierId']]??0)!==$agency)throw new ConflictHttpException('Expense supplier scope requires reconciliation.');if($d['vehicleId']!==null&&(int)($vehicleScopes[$d['vehicleId']]??0)!==$company)throw new ConflictHttpException('Expense vehicle scope requires reconciliation.');$result[$record->getId()]=$this->reviewRows($record,$grouped[$record->getId()]??[],$counts,$company,$agency);}
        }return $result;
    }
    private function reviewRows(WorkspaceExpenseRecord $record,array $rows,array $counts,int $company,int $agency): array
    {
        $d=$record->data();$e=$record->getExpense();$gross=WorkspacePricingMoney::cents($d['amount']);
        $paid=0;$version=1;$latest=null;$proofs=[];
        foreach($rows as $r){$amount=WorkspacePricingMoney::cents($r['amount']??'0.00');$paid+=$amount;
            if(!$r['id']||(int)$r['depense_id']!==$e->getId()||(int)$r['record_id']!==$record->getId()||(int)$r['company_id']!==$company||(int)$r['bureau_id']!==$agency||(int)$r['source_version']!==$version||$amount<=0||$paid>$gross||$r['paid_after_payment']!==WorkspacePricingMoney::format($paid)
                ||$r['deleted_at']!==null||$r['montant']!==$r['amount']||$r['date_paiement']!==$r['paid_at']||$r['note']!==$r['reason']||(int)$r['cree_par_id']!==(int)$r['actor_user_id']||$r['cree_au']!==$r['recorded_at']||$r['payment_type']!==($version===1?'initial':'installment')||$r['payment_method']!==($r['account_kind']==='cash'?'cash':'bank_transfer')
                ||(int)$r['account_company']!==$company||(int)$r['account_agency']!==$agency||(int)$r['entry_company']!==$company||(int)$r['entry_agency']!==$agency||(int)$r['entry_account']!==(int)$r['account_id']||$r['kind']!=='expense_payment'||$r['entry_key']!=='expense-payment:'.$r['payment_id']||$r['entry_amount']!==WorkspacePricingMoney::format(-$amount)||$r['occurred_at']!==$r['paid_at']||$r['entry_recorded']!==$r['recorded_at']||(int)$r['entry_actor']!==(int)$r['actor_user_id']||$r['entry_reason']!==$r['reason'])throw new ConflictHttpException('Expense payment history requires reconciliation.');
            ++$version;$latest=$latest===null||$r['paid_at']>$latest?$r['paid_at']:$latest;$proofs[]=(int)$r['id'];
        }
        $proofCount=(int)($counts[$record->getId()]??0);$status=$paid===0?'impaye':($paid===$gross?'payee':'partiel');
        if($proofCount!==count($rows)||$record->getVersion()!==$version||($e->getMontantPaye()??'0.00')!==WorkspacePricingMoney::format($paid)||$e->getStatut()?->value!==$status||$e->getDatePaiement()?->format('Y-m-d H:i:s')!==$latest)throw new ConflictHttpException('Expense paid/version projection requires reconciliation.');
        return ['paidAmount'=>WorkspacePricingMoney::format($paid),'outstandingAmount'=>WorkspacePricingMoney::format($gross-$paid),'paidCents'=>$paid,'outstandingCents'=>$gross-$paid,'paymentStatus'=>$paid===0?'unpaid':($paid===$gross?'paid':'partial'),'receiptIds'=>$proofs];
    }
    public function reviewAccounts(array $ids,WorkspaceAccess $a,bool $lock): void
    {
        $rows=$this->em->getConnection()->fetchFirstColumn('SELECT DISTINCT r.record_id FROM expense_payment_receipt r LEFT JOIN financial_account_entry e ON e.id=r.entry_id WHERE r.account_id IN (?) OR e.account_id IN (?)'.($lock?' FOR UPDATE':''),[$ids,$ids],[ArrayParameterType::INTEGER,ArrayParameterType::INTEGER]);
        if(!$rows)return;$records=[];$filters=$this->em->getFilters();$filtered=$filters->isEnabled('soft_delete');if($filtered)$filters->disable('soft_delete');
        try{foreach(array_chunk($rows,400) as $ids){$q=$this->em->getRepository(WorkspaceExpenseRecord::class)->createQueryBuilder('r')->select('r','e')->innerJoin('r.expense','e')->where('r.id IN (:ids)')->setParameter('ids',$ids)->getQuery();if($lock)$q->setLockMode(LockMode::PESSIMISTIC_WRITE);$found=$q->getResult();if(count($found)!==count($ids))throw new ConflictHttpException('Expense account source requires reconciliation.');foreach($found as $record){if($lock){$this->em->refresh($record,LockMode::PESSIMISTIC_WRITE);$this->em->refresh($record->getExpense(),LockMode::PESSIMISTIC_WRITE);}$records[]=$record;}}}finally{if($filtered)$filters->enable('soft_delete');}
        $this->reviewMany($records,$a,$lock);
    }
}
