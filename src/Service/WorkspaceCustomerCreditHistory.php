<?php

declare(strict_types=1);
namespace App\Service;

use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException, NotFoundHttpException};

/** Current financial backing and use reconciliation; callers authorize the context. */
final class WorkspaceCustomerCreditHistory
{
    public function __construct(private EntityManagerInterface $em) {}
    public function review(int $id, WorkspaceAccess $a, bool $lock = false): array
    {
        $db=$this->em->getConnection();
        if($lock&&!$db->isTransactionActive())throw new \LogicException('Credit review requires a transaction.');
        $row=$db->fetchAssociative("SELECT cc.*,rp.amount AS received,rp.allocated_amount,rp.retain_excess_as_credit,rp.company_id AS source_company,rp.bureau_id AS source_agency,rp.client_id AS source_client,rp.reservation_id,rp.payment_id,rp.account_id,rp.received_at,
            p.montant,p.statut,p.deleted_at,p.credit_id,p.reservation_id AS paid_rental,p.date_paiement,
            e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,
            account.company_id AS account_company,account.bureau_id AS account_agency
            FROM customer_credit cc LEFT JOIN rental_payment_receipt rp ON rp.id=cc.source_receipt_id LEFT JOIN paiement p ON p.id=rp.payment_id LEFT JOIN financial_account_entry e ON e.id=rp.ledger_entry_id LEFT JOIN financial_account account ON account.id=rp.account_id
            WHERE cc.id=? AND cc.company_id=? AND cc.bureau_id=?".($lock?' FOR UPDATE':''),[$id,$a->membership->getCompany()->getId(),$a->bureau->getId()]);
        if(!$row)throw new NotFoundHttpException('Customer credit not found.');
        if((int)$row['source_company']!==(int)$row['company_id']||(int)$row['source_agency']!==(int)$row['bureau_id']||(int)$row['source_client']!==(int)$row['client_id']
            ||(int)$row['account_company']!==(int)$row['company_id']||(int)$row['account_agency']!==(int)$row['bureau_id']||(int)$row['ledger_company']!==(int)$row['company_id']||(int)$row['ledger_agency']!==(int)$row['bureau_id']||(int)$row['ledger_account']!==(int)$row['account_id']
            ||!(bool)$row['retain_excess_as_credit']||$row['montant']!==$row['received']||$row['ledger_amount']!==$row['received']||$row['statut']!=='payee'||$row['deleted_at']!==null||$row['credit_id']!==null||(int)$row['paid_rental']!==(int)$row['reservation_id']
            ||$row['received_at']!==$row['date_paiement']||$row['occurred_at']!==$row['received_at']||$row['kind']!=='rental_payment'||$row['entry_key']!=='payment:'.$row['payment_id'])throw new ConflictHttpException('Customer credit backing requires reconciliation.');
        $original=WorkspacePricingMoney::cents($row['amount'],false);$allocated=WorkspacePricingMoney::cents($row['allocated_amount'],false);
        if($original<=0||$allocated<=0||$original!==WorkspacePricingMoney::cents($row['received'],false)-$allocated)throw new ConflictHttpException('Customer credit allocation requires reconciliation.');
        $uses=$db->fetchAllAssociative('SELECT u.*,r.client_id AS target_client,r.voiture_id AS target_vehicle,r.bureau_id AS target_agency,f.reservation_id AS confirmed_rental,f.company_id AS confirmed_company,f.bureau_id AS confirmed_agency,f.accepted_price_id AS confirmed_price FROM customer_credit_use u LEFT JOIN reservation r ON r.id=u.reservation_id LEFT JOIN rental_confirmation f ON f.id=u.confirmation_id WHERE u.credit_id=? ORDER BY u.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        $events=[];$useById=[];
        foreach($uses as $use){
            if((int)$use['company_id']!==(int)$row['company_id']||(int)$use['bureau_id']!==(int)$row['bureau_id']||(int)$use['client_id']!==(int)$row['client_id']||(int)$use['target_client']!==(int)$use['client_id']||(int)$use['target_vehicle']!==(int)$use['vehicle_id']||($use['target_agency']!==null&&(int)$use['target_agency']!==(int)$use['bureau_id'])
                ||(int)$use['confirmed_rental']!==(int)$use['reservation_id']||(int)$use['confirmed_company']!==(int)$use['company_id']||(int)$use['confirmed_agency']!==(int)$use['bureau_id']||(int)$use['confirmed_price']!==(int)$use['accepted_price_id']||!(bool)$use['customer_approved'])throw new ConflictHttpException('Customer credit use history requires reconciliation.');
            $useById[(int)$use['id']]=$use;$events[]=['kind'=>'use','row'=>$use];
        }
        $restorations=$db->fetchAllAssociative('SELECT x.*,c.reservation_id,c.company_id AS cancel_company,c.bureau_id AS cancel_agency,c.assessment,r.reservation_status AS target_status FROM customer_credit_restoration x LEFT JOIN rental_cancellation c ON c.id=x.cancellation_id LEFT JOIN reservation r ON r.id=c.reservation_id WHERE x.credit_id=? ORDER BY x.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        foreach($restorations as $restore){
            $use=$useById[(int)$restore['credit_use_id']]??null;$assessment=json_decode($restore['assessment']??'{}',true);$settlement=$assessment['reviewedSettlement']??[];$plan=$settlement['creditRestorations']??[];$match=null;
            $fee=$assessment['calculatedFee']??null;$cash=$settlement['originalCollectedAmount']??null;$validAmounts=is_string($fee)&&preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$fee)&&is_string($cash)&&preg_match('/\A[0-9]{1,8}\.[0-9]{2}\z/',$cash);$feeCents=$validAmounts?WorkspacePricingMoney::cents($fee,false):0;$cashCents=$validAmounts?WorkspacePricingMoney::cents($cash,false):0;
            $mode=$settlement['feeFunding']??null;$fundingMatches=($mode==='cash_only'&&$cashCents>0)||($mode==='restore_credit_review_fee'&&$cashCents===0&&($settlement['payments']??null)===[]);
            $cashFundedFee=$validAmounts&&$feeCents>0&&$fundingMatches&&($settlement['retainedFromCredit']??null)==='0.00'&&($settlement['calculatedFee']??null)===$fee&&($settlement['retainedFromAdvance']??null)===WorkspacePricingMoney::format(min($feeCents,$cashCents))&&($settlement['feeDifferencePendingReview']??null)===WorkspacePricingMoney::format(max(0,$feeCents-$cashCents))&&($settlement['amountToRefund']??null)===WorkspacePricingMoney::format(max(0,$cashCents-$feeCents));

            foreach($plan as $item)if(($item['creditUseId']??null)===(int)$restore['credit_use_id'])$match=$item;
            if(!$use||(int)$restore['company_id']!==(int)$row['company_id']||(int)$restore['bureau_id']!==(int)$row['bureau_id']||(int)$restore['client_id']!==(int)$row['client_id']||(int)$restore['cancel_company']!==(int)$row['company_id']||(int)$restore['cancel_agency']!==(int)$row['bureau_id']||(int)$restore['reservation_id']!==(int)$use['reservation_id']||$restore['target_status']!=='annulee'||($assessment['paidSettlement']??false)!==true||(($assessment['calculatedFee']??null)!=='0.00'&&!$cashFundedFee)||$restore['amount']!==$use['amount']
                ||!$match||($match['creditId']??null)!==$id||($match['amount']??null)!==$restore['amount']||($match['creditVersion']??null)!==(int)$restore['credit_version']||($match['availableAfterRestoration']??null)!==$restore['available_after_restoration'])throw new ConflictHttpException('Customer credit restoration requires cancellation reconciliation.');
            $events[]=['kind'=>'restore','row'=>$restore];
        }
        $refunds=$db->fetchAllAssociative('SELECT f.*,p.montant,p.statut,p.deleted_at,p.credit_id AS loan_id,p.reservation_id,p.date_paiement,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,account.company_id AS account_company,account.bureau_id AS account_agency FROM customer_credit_refund f LEFT JOIN paiement p ON p.id=f.payment_id LEFT JOIN financial_account_entry e ON e.id=f.ledger_entry_id LEFT JOIN financial_account account ON account.id=f.account_id WHERE f.credit_id=? ORDER BY f.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        foreach($refunds as $refund){$snapshot=json_decode($refund['receipt_snapshot'],true);
            if((int)$refund['company_id']!==(int)$row['company_id']||(int)$refund['bureau_id']!==(int)$row['bureau_id']||(int)$refund['client_id']!==(int)$row['client_id']||(int)$refund['account_company']!==(int)$row['company_id']||(int)$refund['account_agency']!==(int)$row['bureau_id']||(int)$refund['ledger_company']!==(int)$row['company_id']||(int)$refund['ledger_agency']!==(int)$row['bureau_id']||(int)$refund['ledger_account']!==(int)$refund['account_id']
                ||$refund['statut']!=='payee'||$refund['deleted_at']!==null||$refund['loan_id']!==null||$refund['reservation_id']!==null||$refund['ledger_amount']!==$refund['montant']||WorkspacePricingMoney::cents($refund['montant'])!==-WorkspacePricingMoney::cents($refund['amount'],false)||$refund['kind']!=='customer_credit_refund'||$refund['entry_key']!=='credit-refund:'.$refund['payment_id']||$refund['refunded_at']!==$refund['date_paiement']||$refund['occurred_at']!==$refund['refunded_at']
                ||($snapshot['creditId']??null)!==$id||($snapshot['sourceReceiptId']??null)!==(int)$row['source_receipt_id']||($snapshot['amount']??null)!==$refund['amount']||($snapshot['number']??null)!==$refund['receipt_number']||($snapshot['confirmedActualRefund']??false)!==true)throw new ConflictHttpException('Customer credit refund backing requires reconciliation.');
            $events[]=['kind'=>'refund','row'=>$refund];
        }
        usort($events,static fn(array $a,array $b)=>(int)$a['row']['credit_version']<=>(int)$b['row']['credit_version']);$used=0;$refunded=0;$version=1;$seen=[];$restored=[];
        foreach($events as $event){$item=$event['row'];$amount=WorkspacePricingMoney::cents($item['amount'],false);
            if((int)$item['credit_version']!==$version||$amount<=0)throw new ConflictHttpException('Credit event version requires reconciliation.');
            if($event['kind']==='use'){
                if($amount>$original-$used-$refunded||$item['available_after_use']!==WorkspacePricingMoney::format($original-$used-$refunded-$amount))throw new ConflictHttpException('Customer credit use history requires reconciliation.');$used+=$amount;$seen[(int)$item['id']]=true;
            }elseif($event['kind']==='restore'){
                $useId=(int)$item['credit_use_id'];if(!isset($seen[$useId])||isset($restored[$useId])||$amount>$used||$item['available_after_restoration']!==WorkspacePricingMoney::format($original-$used-$refunded+$amount))throw new ConflictHttpException('Customer credit restoration balance requires reconciliation.');$used-=$amount;$restored[$useId]=true;
            }else{
                if($amount>$original-$used-$refunded||$item['available_after_refund']!==WorkspacePricingMoney::format($original-$used-$refunded-$amount))throw new ConflictHttpException('Customer credit refund balance requires reconciliation.');$refunded+=$amount;
            }++$version;
        }
        if($row['refunded_amount']!==WorkspacePricingMoney::format($refunded)||$row['used_amount']!==WorkspacePricingMoney::format($used)||(int)$row['usage_version']!==$version)throw new ConflictHttpException('Customer credit balance does not match retained uses/restorations.');
        $latest=max(array_merge([$row['recorded_at']],array_column($uses,'recorded_at'),array_column($restorations,'recorded_at'),array_column($refunds,'recorded_at')));
        return $row+['latestRecordedAt'=>$latest,'usedCents'=>$used,'refundedCents'=>$refunded,'availableCents'=>$original-$used-$refunded,'restoredUseIds'=>$restored];
    }
}
