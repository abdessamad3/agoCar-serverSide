<?php

declare(strict_types=1);
namespace App\Service;

use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Check both sides even when only one account is being viewed or spent. */
final class WorkspaceAccountTransferHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    public function review(array $ids, WorkspaceAccess $access, bool $lock): void
    {
        $rows=$this->em->getConnection()->fetchAllAssociative('SELECT t.*,
            s.company_id AS source_company,s.bureau_id AS source_agency,s.opened_at AS source_opened,
            d.company_id AS target_company,d.bureau_id AS target_agency,d.opened_at AS target_opened,
            o.account_id AS out_account,o.company_id AS out_company,o.bureau_id AS out_agency,o.kind AS out_kind,o.entry_key AS out_key,o.amount AS out_amount,o.occurred_at AS out_at,o.recorded_at AS out_recorded,o.actor_user_id AS out_actor,o.reason AS out_reason,
            i.account_id AS in_account,i.company_id AS in_company,i.bureau_id AS in_agency,i.kind AS in_kind,i.entry_key AS in_key,i.amount AS in_amount,i.occurred_at AS in_at,i.recorded_at AS in_recorded,i.actor_user_id AS in_actor,i.reason AS in_reason
            FROM financial_account_transfer t LEFT JOIN financial_account s ON s.id=t.source_account_id LEFT JOIN financial_account d ON d.id=t.target_account_id
            LEFT JOIN financial_account_entry o ON o.id=t.outgoing_entry_id LEFT JOIN financial_account_entry i ON i.id=t.incoming_entry_id
            WHERE t.source_account_id IN (?) OR t.target_account_id IN (?) OR o.account_id IN (?) OR i.account_id IN (?) ORDER BY t.id'.($lock?' FOR UPDATE':''),
            [$ids,$ids,$ids,$ids],array_fill(0,4,ArrayParameterType::INTEGER));
        foreach($rows as $r){
            $amount=WorkspacePricingMoney::cents($r['amount']);$company=$access->membership->getCompany()->getId();$agency=$access->bureau->getId();
            $valid=$amount>0 && (int)$r['company_id']===$company && (int)$r['bureau_id']===$agency
                && (int)$r['source_account_id']!==(int)$r['target_account_id'] && (int)$r['outgoing_entry_id']!==(int)$r['incoming_entry_id']
                && (int)$r['source_company']===$company && (int)$r['target_company']===$company && (int)$r['source_agency']===$agency && (int)$r['target_agency']===$agency
                && $r['source_opened']!==null && $r['target_opened']!==null && $r['transferred_at']>=$r['source_opened'] && $r['transferred_at']>=$r['target_opened'] && $r['transferred_at']<=$r['recorded_at']
                && $r['out_amount']===WorkspacePricingMoney::format(-$amount) && $r['in_amount']===$r['amount'];
            foreach(['out'=>['source_account_id','account_transfer_out',':out'],'in'=>['target_account_id','account_transfer_in',':in']] as $side=>[$account,$kind,$suffix]){
                $valid=$valid && (int)$r[$side.'_account']===(int)$r[$account] && (int)$r[$side.'_company']===$company && (int)$r[$side.'_agency']===$agency
                    && $r[$side.'_kind']===$kind && $r[$side.'_key']==='transfer:'.hash('sha256',$r['request_key']).$suffix
                    && $r[$side.'_at']===$r['transferred_at'] && $r[$side.'_recorded']===$r['recorded_at']
                    && (int)$r[$side.'_actor']===(int)$r['actor_user_id'] && $r[$side.'_reason']===$r['reason'];
            }
            if(!$valid)throw new ConflictHttpException('Both account transfer entries require reconciliation.');
        }
    }
}
