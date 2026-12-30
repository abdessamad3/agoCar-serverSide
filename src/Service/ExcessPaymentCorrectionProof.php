<?php
declare(strict_types=1);
namespace App\Service;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Original backing and immutable correction chain, independent of mutable credit event history. */
final class ExcessPaymentCorrectionProof
{
    public function __construct(private EntityManagerInterface $em,private CustomerCreditBacking $backing){}
    public function reviewCredit(int $id,WorkspaceAccess $a,bool $lock=false): array
    {
        $db=$this->em->getConnection();$source=$this->backing->review($id,$a,$lock);
        if($db->fetchOne('SELECT e.id FROM financial_account_entry e LEFT JOIN excess_payment_correction x ON x.ledger_entry_id=e.id WHERE e.account_id=? AND e.kind=\'rental_excess_correction\' AND e.entry_key LIKE ? AND x.id IS NULL LIMIT 1'.($lock?' FOR UPDATE':''),[$source['account_id'],'excess-correction:'.$source['source_receipt_id'].':%']))throw new ConflictHttpException('Actual excess correction evidence is missing.');
        $rows=$db->fetchAllAssociative('SELECT x.*,e.account_id AS entry_account,e.company_id AS entry_company,e.bureau_id AS entry_agency,e.actor_user_id AS entry_actor,e.amount AS entry_amount,e.kind,e.entry_key,e.reason AS entry_reason,e.occurred_at,e.recorded_at AS entry_recorded FROM excess_payment_correction x LEFT JOIN financial_account_entry e ON e.id=x.ledger_entry_id WHERE x.receipt_id=? OR x.credit_id=? ORDER BY x.source_version,x.id'.($lock?' FOR UPDATE':''),[$source['source_receipt_id'],$id]);
        $amount=$source['received'];$capacity=$source['amount'];$version=0;$creditVersion=0;$principal=WorkspacePricingMoney::cents($source['allocated_amount'],false);
        foreach($rows as &$x){
            if((int)$x['credit_id']!==$id||(int)$x['receipt_id']!==(int)$source['source_receipt_id']||(int)$x['reservation_id']!==(int)$source['reservation_id']||(int)$x['company_id']!==(int)$source['company_id']||(int)$x['bureau_id']!==(int)$source['bureau_id']||(int)$x['client_id']!==(int)$source['client_id']||(int)$x['account_id']!==(int)$source['account_id']||(int)$x['source_version']<=$version||(int)$x['credit_version']<1||(int)$x['credit_version']<=$creditVersion||$x['old_amount']!==$amount||$x['old_credit_amount']!==$capacity)throw new ConflictHttpException('Excess receipt correction sources require reconciliation.');
            $new=WorkspacePricingMoney::cents($x['new_amount'],false);$old=WorkspacePricingMoney::cents($amount,false);$delta=$new-$old;
            if($new<$principal||$delta===0||$x['new_credit_amount']!==WorkspacePricingMoney::format($new-$principal)||$x['adjustment_amount']!==WorkspacePricingMoney::format($delta)||(int)$x['entry_account']!==(int)$x['account_id']||(int)$x['entry_company']!==(int)$x['company_id']||(int)$x['entry_agency']!==(int)$x['bureau_id']||(int)$x['entry_actor']!==(int)$x['actor_user_id']||$x['entry_reason']!==$x['reason']||$x['entry_amount']!==$x['adjustment_amount']||$x['kind']!=='rental_excess_correction'||$x['entry_key']!=='excess-correction:'.$x['receipt_id'].':'.$x['source_version']||$x['occurred_at']!==$x['recorded_at']||$x['entry_recorded']!==$x['recorded_at'])throw new ConflictHttpException('Excess receipt correction ledger requires reconciliation.');
            $p=json_decode($x['reviewed_proposal'],true);$request=json_decode($x['request_snapshot'],true);
            if(!is_array($p)||!is_array($request)||($p['reservationId']??null)!==(int)$x['reservation_id']||($p['receiptId']??null)!==(int)$x['receipt_id']||($p['creditId']??null)!==$id||($p['requestVersion']??null)!==(int)$x['source_version']||($p['creditVersion']??null)!==(int)$x['credit_version']||($p['originalReceivedAmount']??null)!==$amount||($p['correctedReceivedAmount']??null)!==$x['new_amount']||($p['originalCreditAmount']??null)!==$capacity||($p['proposedCreditAmount']??null)!==$x['new_credit_amount']||($p['proposedAvailableCredit']??null)!==$x['available_after_correction']||($p['issues']??null)!==[]||($p['originalRentalAllocatedAmount']??null)!==$source['allocated_amount']||($p['proposedRentalAllocatedAmount']??null)!==$source['allocated_amount']||($request['expectedVersion']??null)!==(int)$x['source_version']||($request['expectedCreditVersion']??null)!==(int)$x['credit_version']||($request['correctedAmount']??null)!==$x['new_amount']||($request['requestKey']??null)!==$x['request_key']||($request['reason']??null)!==$x['reason']||($request['reviewedProposal']??null)!==$p)throw new ConflictHttpException('Reviewed excess correction proposal requires reconciliation.');
            $amount=$x['new_amount'];$capacity=$x['new_credit_amount'];$version=(int)$x['source_version'];$creditVersion=(int)$x['credit_version'];$x['proposal']=$p;
        }unset($x);
        if($source['amount_adjustment']!==WorkspacePricingMoney::format(WorkspacePricingMoney::cents($capacity,false)-WorkspacePricingMoney::cents($source['amount'],false))||(int)$source['usage_version']<$creditVersion+1)throw new ConflictHttpException('Corrected credit capacity requires reconciliation.');
        return ['source'=>$source,'corrections'=>$rows,'currentReceivedAmount'=>$amount,'currentCreditAmount'=>$capacity];
    }
    public function reviewAccounts(array $ids,WorkspaceAccess $a,bool $lock=false): void
    {
        if(!$ids)return;$db=$this->em->getConnection();
        $credits=$db->fetchFirstColumn('SELECT DISTINCT credit_id FROM excess_payment_correction WHERE account_id IN (?)'.($lock?' FOR UPDATE':''),[$ids],[\Doctrine\DBAL\ArrayParameterType::INTEGER]);
        foreach($credits as $id)$this->reviewCredit((int)$id,$a,$lock);
    }
}
