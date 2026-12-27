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
            s.company_id AS source_company,s.bureau_id AS source_agency,s.opened_at AS source_opened,s.shared_bank_id AS source_shared_bank,
            d.company_id AS target_company,d.bureau_id AS target_agency,d.opened_at AS target_opened,d.shared_bank_id AS target_shared_bank,
            f.account_id AS fee_account,f.company_id AS fee_company,f.bureau_id AS fee_agency,f.kind AS fee_kind,f.entry_key AS fee_key,f.amount AS fee_amount,f.occurred_at AS fee_at,f.recorded_at AS fee_recorded,f.actor_user_id AS fee_actor,f.reason AS fee_reason,
            x.id AS expense_id,x.bureau_id AS expense_agency,x.voiture_id AS expense_vehicle,x.type_depense AS expense_type,x.montant AS expense_amount,x.montant_paye AS expense_paid,x.statut AS expense_status,x.date_debut AS expense_at,x.date_paiement AS expense_paid_at,x.cree_au AS expense_recorded,x.cree_par_id AS expense_actor,x.description AS expense_reason,x.deleted_at AS expense_deleted,
            p.id AS fee_payment_id,p.depense_id AS paid_expense,p.montant AS paid_fee,p.date_paiement AS paid_at,p.cree_au AS paid_recorded,p.cree_par_id AS paid_actor,p.note AS paid_reason,p.payment_method AS paid_method,p.payment_type AS paid_type,p.deleted_at AS payment_deleted,s.kind AS source_kind,
            o.account_id AS out_account,o.company_id AS out_company,o.bureau_id AS out_agency,o.kind AS out_kind,o.entry_key AS out_key,o.amount AS out_amount,o.occurred_at AS out_at,o.recorded_at AS out_recorded,o.actor_user_id AS out_actor,o.reason AS out_reason,
            i.account_id AS in_account,i.company_id AS in_company,i.bureau_id AS in_agency,i.kind AS in_kind,i.entry_key AS in_key,i.amount AS in_amount,i.occurred_at AS in_at,i.recorded_at AS in_recorded,i.actor_user_id AS in_actor,i.reason AS in_reason
            FROM financial_account_transfer t LEFT JOIN financial_account s ON s.id=t.source_account_id LEFT JOIN financial_account d ON d.id=t.target_account_id
            LEFT JOIN financial_account_entry f ON f.id=t.bank_fee_entry_id LEFT JOIN depense x ON x.id=t.bank_fee_expense_id LEFT JOIN paiement_depense p ON p.id=t.bank_fee_payment_id
            LEFT JOIN financial_account_entry o ON o.id=t.outgoing_entry_id LEFT JOIN financial_account_entry i ON i.id=t.incoming_entry_id
            WHERE t.source_account_id IN (?) OR t.target_account_id IN (?) OR o.account_id IN (?) OR i.account_id IN (?) OR f.account_id IN (?) ORDER BY t.id'.($lock?' FOR UPDATE':''),
            [$ids,$ids,$ids,$ids,$ids],array_fill(0,5,ArrayParameterType::INTEGER));
        foreach($rows as $r){
            $amount=WorkspacePricingMoney::cents($r['amount']);$fee=WorkspacePricingMoney::cents($r['bank_fee_amount']);$company=$access->membership->getCompany()->getId();$agency=$access->bureau->getId();$sourceAgency=(int)$r['bureau_id'];$targetAgency=(int)($r['target_bureau_id']??$r['bureau_id']);
            $valid=$amount>0 && $fee>=0 && $amount+$fee<=WorkspacePricingMoney::MAX && (int)$r['company_id']===$company && in_array($agency,[$sourceAgency,$targetAgency],true)
                && (int)$r['source_account_id']!==(int)$r['target_account_id'] && (int)$r['outgoing_entry_id']!==(int)$r['incoming_entry_id']
                && (int)$r['source_company']===$company && (int)$r['target_company']===$company && (int)$r['source_agency']===$sourceAgency && (int)$r['target_agency']===$targetAgency && ($r['source_shared_bank']===null || $r['source_shared_bank']!==$r['target_shared_bank'])
                && $r['source_opened']!==null && $r['target_opened']!==null && $r['transferred_at']>=$r['source_opened'] && $r['transferred_at']>=$r['target_opened'] && $r['transferred_at']<=$r['recorded_at']
                && $r['out_amount']===WorkspacePricingMoney::format(-$amount) && $r['in_amount']===$r['amount'];
            foreach(['out'=>['source_account_id','account_transfer_out',':out'],'in'=>['target_account_id','account_transfer_in',':in']] as $side=>[$account,$kind,$suffix]){
                $valid=$valid && (int)$r[$side.'_account']===(int)$r[$account] && (int)$r[$side.'_company']===$company && (int)$r[$side.'_agency']===($side==='out'?$sourceAgency:$targetAgency)
                    && $r[$side.'_kind']===$kind && $r[$side.'_key']==='transfer:'.hash('sha256',$r['request_key']).$suffix
                    && $r[$side.'_at']===$r['transferred_at'] && $r[$side.'_recorded']===$r['recorded_at']
                    && (int)$r[$side.'_actor']===(int)$r['actor_user_id'] && $r[$side.'_reason']===$r['reason'];
            }
            if($fee===0){
                $valid=$valid && $r['bank_fee_entry_id']===null && $r['bank_fee_expense_id']===null && $r['bank_fee_payment_id']===null;
            }else{
                $valid=$valid && $r['bank_fee_entry_id']!==null && $r['bank_fee_expense_id']!==null && $r['bank_fee_payment_id']!==null
                    && !in_array((int)$r['bank_fee_entry_id'],[(int)$r['outgoing_entry_id'],(int)$r['incoming_entry_id']],true)
                    && (int)$r['fee_account']===(int)$r['source_account_id'] && (int)$r['fee_company']===$company && (int)$r['fee_agency']===$sourceAgency
                    && $r['fee_kind']==='transfer_bank_fee' && $r['fee_amount']===WorkspacePricingMoney::format(-$fee) && $r['fee_key']==='transfer:'.hash('sha256',$r['request_key']).':fee'
                    && $r['fee_at']===$r['transferred_at'] && $r['fee_recorded']===$r['recorded_at'] && (int)$r['fee_actor']===(int)$r['actor_user_id'] && $r['fee_reason']===$r['reason']
                    && (int)$r['expense_id']===(int)$r['bank_fee_expense_id'] && (int)$r['expense_agency']===$sourceAgency && $r['expense_vehicle']===null && $r['expense_type']==='frais_bancaires'
                    && $r['expense_amount']===$r['bank_fee_amount'] && $r['expense_paid']===$r['bank_fee_amount'] && $r['expense_status']==='payee' && $r['expense_deleted']===null
                    && $r['expense_at']===$r['transferred_at'] && $r['expense_paid_at']===$r['transferred_at'] && $r['expense_recorded']===$r['recorded_at'] && (int)$r['expense_actor']===(int)$r['actor_user_id'] && $r['expense_reason']===$r['reason']
                    && (int)$r['fee_payment_id']===(int)$r['bank_fee_payment_id'] && (int)$r['paid_expense']===(int)$r['bank_fee_expense_id'] && $r['paid_fee']===$r['bank_fee_amount'] && $r['payment_deleted']===null
                    && $r['paid_at']===$r['transferred_at'] && $r['paid_recorded']===$r['recorded_at'] && (int)$r['paid_actor']===(int)$r['actor_user_id'] && $r['paid_reason']===$r['reason']
                    && $r['paid_method']===($r['source_kind']==='cash'?'cash':'bank_transfer') && $r['paid_type']==='initial';
            }
            if(!$valid)throw new ConflictHttpException('Both account transfer entries require reconciliation.');
        }
    }
}
