<?php

declare(strict_types=1);
namespace App\Service;
use App\Entity\Reservation;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Validates ordered corrections against original receipts and retained ledger evidence. */
final class WorkspacePaymentCorrectionHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    public function review(Reservation $r,WorkspaceAccess $a,array $receipts,bool $lock): array
    {
        $states=[];foreach($receipts as $row)if($row['receipt_id'])$states[(int)$row['receipt_id']]=['original'=>$row,'amount'=>$row['amount'],'latestId'=>null,'version'=>(int)$row['receipt_source_version']];
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT c.*,e.amount AS ledger_amount,e.account_id AS ledger_account,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.kind,e.entry_key,e.occurred_at FROM rental_payment_correction c JOIN rental_payment_receipt p ON p.id=c.receipt_id LEFT JOIN financial_account_entry e ON e.id=c.ledger_entry_id WHERE p.reservation_id=? ORDER BY c.source_version,c.id'.($lock?' FOR UPDATE':''),[$r->getId()]);
        foreach($rows as $c){$id=(int)$c['receipt_id'];if(!isset($states[$id]))throw new ConflictHttpException('Payment correction source is missing.');$s=&$states[$id];$p=$s['original'];$old=WorkspacePricingMoney::cents($c['old_amount'],false);$new=WorkspacePricingMoney::cents($c['new_amount'],false);$delta=$new-$old;
            if((int)$c['reservation_id']!==$r->getId()||(int)$c['company_id']!==$a->membership->getCompany()->getId()||(int)$c['bureau_id']!==$a->bureau->getId()||(int)$c['client_id']!==$r->getClient()->getId()||(int)$c['vehicle_id']!==$r->getVoiture()->getId()||(int)$c['account_id']!==(int)$p['account_id']||$p['amount']!==$p['allocated_amount']||$p['customer_credit_id']!==null
                ||$c['old_amount']!==$s['amount']||($c['previous_correction_id']===null?null:(int)$c['previous_correction_id'])!==$s['latestId']||(int)$c['source_version']<=$s['version']||$new<=0||$delta===0||$c['adjustment_amount']!==WorkspacePricingMoney::format($delta)
                ||$c['ledger_amount']!==$c['adjustment_amount']||(int)$c['ledger_account']!==(int)$c['account_id']||(int)$c['ledger_company']!==(int)$c['company_id']||(int)$c['ledger_agency']!==(int)$c['bureau_id']||$c['kind']!=='payment_correction'||$c['entry_key']!=='payment-correction:'.$id.':'.$c['source_version']||$c['occurred_at']!==$c['recorded_at'])throw new ConflictHttpException('Payment correction chain requires reconciliation.');
            $s['amount']=$c['new_amount'];$s['latestId']=(int)$c['id'];$s['version']=(int)$c['source_version'];unset($s);
        }
        foreach($states as $s)if(($s['original']['active_correction_id']===null?null:(int)$s['original']['active_correction_id'])!==$s['latestId'])throw new ConflictHttpException('Active payment correction does not match retained history.');
        return $states;
    }
}
