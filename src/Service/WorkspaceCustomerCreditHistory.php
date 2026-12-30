<?php

declare(strict_types=1);
namespace App\Service;

use App\Security\Workspace\WorkspaceAccess;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\{ConflictHttpException, NotFoundHttpException};

/** Current financial backing and use reconciliation; callers authorize the context. */
final class WorkspaceCustomerCreditHistory
{
    public function __construct(private EntityManagerInterface $em,private CustomerCreditBacking $backing,private CreditFeeAllocationProof $feeProof,private ExcessPaymentCorrectionProof $sourceCorrections) {}
    public function review(int $id, WorkspaceAccess $a, bool $lock = false): array
    {
        $db=$this->em->getConnection();
        if($lock&&!$db->isTransactionActive())throw new \LogicException('Credit review requires a transaction.');
        $row=$this->backing->review($id,$a,$lock);$original=WorkspacePricingMoney::cents($row['amount'],false);
        $uses=$db->fetchAllAssociative('SELECT u.*,r.client_id AS target_client,r.voiture_id AS target_vehicle,r.bureau_id AS target_agency,f.reservation_id AS confirmed_rental,f.company_id AS confirmed_company,f.bureau_id AS confirmed_agency,f.accepted_price_id AS confirmed_price FROM customer_credit_use u LEFT JOIN reservation r ON r.id=u.reservation_id LEFT JOIN rental_confirmation f ON f.id=u.confirmation_id WHERE u.credit_id=? ORDER BY u.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        $correctedSource=$this->sourceCorrections->reviewCredit($id,$a,$lock);$initial=$original;
        $events=[];$useById=[];foreach($correctedSource['corrections'] as $x)$events[]=['kind'=>'source_correct','row'=>$x+['amount'=>'0.00','credit_version'=>$x['credit_version']]];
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
        $feeIds=$db->fetchFirstColumn('SELECT e.id FROM credit_fee_allocation_execution e WHERE EXISTS(SELECT 1 FROM customer_credit_use u WHERE u.reservation_id=e.reservation_id AND u.credit_id=?) ORDER BY e.id'.($lock?' FOR UPDATE':''),[$id]);$feeGroups=[];
        foreach($feeIds as $feeId){try{$g=$this->feeProof->review((int)$feeId,$a,$lock);}catch(NotFoundHttpException){throw new ConflictHttpException('Credit fee execution scope requires reconciliation.');}$feeGroups[]=$g;foreach($g['allocations'] as $p)if($p['creditId']===$id){if(!isset($useById[$p['creditUseId']]))throw new ConflictHttpException('Credit fee allocation lost its original use.');$events[]=['kind'=>'fee_allocate','row'=>$p+['credit_version'=>$p['sourceCreditVersion'],'credit_use_id'=>$p['creditUseId'],'amount'=>$p['restoredAmount'],'execution_id'=>(int)$g['id'],'review_id'=>(int)$g['review_id'],'cancellation_id'=>(int)$g['cancellation_id'],'recorded_at'=>$g['recorded_at']]];}}
        $refunds=$db->fetchAllAssociative('SELECT f.*,p.montant,p.statut,p.deleted_at,p.credit_id AS loan_id,p.reservation_id,p.date_paiement,e.amount AS ledger_amount,e.kind,e.entry_key,e.company_id AS ledger_company,e.bureau_id AS ledger_agency,e.account_id AS ledger_account,e.occurred_at,account.company_id AS account_company,account.bureau_id AS account_agency FROM customer_credit_refund f LEFT JOIN paiement p ON p.id=f.payment_id LEFT JOIN financial_account_entry e ON e.id=f.ledger_entry_id LEFT JOIN financial_account account ON account.id=f.account_id WHERE f.credit_id=? ORDER BY f.credit_version'.($lock?' FOR UPDATE':''),[$id]);
        foreach($refunds as $refund){$snapshot=json_decode($refund['receipt_snapshot'],true);
            if((int)$refund['company_id']!==(int)$row['company_id']||(int)$refund['bureau_id']!==(int)$row['bureau_id']||(int)$refund['client_id']!==(int)$row['client_id']||(int)$refund['account_company']!==(int)$row['company_id']||(int)$refund['account_agency']!==(int)$row['bureau_id']||(int)$refund['ledger_company']!==(int)$row['company_id']||(int)$refund['ledger_agency']!==(int)$row['bureau_id']||(int)$refund['ledger_account']!==(int)$refund['account_id']
                ||$refund['statut']!=='payee'||$refund['deleted_at']!==null||$refund['loan_id']!==null||$refund['reservation_id']!==null||$refund['ledger_amount']!==$refund['montant']||WorkspacePricingMoney::cents($refund['montant'])!==-WorkspacePricingMoney::cents($refund['amount'],false)||$refund['kind']!=='customer_credit_refund'||$refund['entry_key']!=='credit-refund:'.$refund['payment_id']||$refund['refunded_at']!==$refund['date_paiement']||$refund['occurred_at']!==$refund['refunded_at']
                ||($snapshot['creditId']??null)!==$id||($snapshot['sourceReceiptId']??null)!==(int)$row['source_receipt_id']||($snapshot['amount']??null)!==$refund['amount']||($snapshot['number']??null)!==$refund['receipt_number']||($snapshot['confirmedActualRefund']??false)!==true)throw new ConflictHttpException('Customer credit refund backing requires reconciliation.');
            $events[]=['kind'=>'refund','row'=>$refund];
        }
        usort($events,static fn(array $a,array $b)=>(int)$a['row']['credit_version']<=>(int)$b['row']['credit_version']);$used=0;$refunded=0;$version=1;$seen=[];$restored=[];$allocated=[];$feeConsumed=0;$allocationDetails=[];
        foreach($events as $event){$item=$event['row'];$amount=WorkspacePricingMoney::cents($item['amount'],false);
            if((int)$item['credit_version']!==$version||(!in_array($event['kind'],['fee_allocate','source_correct'],true)&&$amount<=0))throw new ConflictHttpException('Credit event version requires reconciliation.');
            if($event['kind']==='source_correct'){
                $capacity=WorkspacePricingMoney::cents($item['new_credit_amount'],false);
                if($item['old_credit_amount']!==WorkspacePricingMoney::format($original)||$capacity<$used+$refunded||$item['available_after_correction']!==WorkspacePricingMoney::format($capacity-$used-$refunded))throw new ConflictHttpException('Credit source correction event requires reconciliation.');
                $original=$capacity;
            }elseif($event['kind']==='use'){
                if($amount>$original-$used-$refunded||$item['available_after_use']!==WorkspacePricingMoney::format($original-$used-$refunded-$amount))throw new ConflictHttpException('Customer credit use history requires reconciliation.');$used+=$amount;$seen[(int)$item['id']]=true;
            }elseif($event['kind']==='restore'){
                $useId=(int)$item['credit_use_id'];if(!isset($seen[$useId])||isset($restored[$useId])||isset($allocated[$useId])||$amount>$used||$item['available_after_restoration']!==WorkspacePricingMoney::format($original-$used-$refunded+$amount))throw new ConflictHttpException('Customer credit restoration balance requires reconciliation.');$used-=$amount;$restored[$useId]=true;
            }elseif($event['kind']==='fee_allocate'){
                $useId=(int)$item['credit_use_id'];$originalUse=WorkspacePricingMoney::cents($item['originalUsedAmount'],false);$retained=WorkspacePricingMoney::cents($item['retainedForFee'],false);if(!isset($seen[$useId])||isset($restored[$useId])||isset($allocated[$useId])||$originalUse>$used||$amount+$retained!==$originalUse||$item['proposedAvailableCredit']!==WorkspacePricingMoney::format($original-$used-$refunded+$amount))throw new ConflictHttpException('Credit fee balance requires reconciliation.');$used-=$amount;$feeConsumed+=$retained;$allocated[$useId]=true;$allocationDetails[$useId]=['executionId'=>$item['execution_id'],'reviewId'=>$item['review_id'],'cancellationId'=>$item['cancellation_id'],'originalUsedAmount'=>$item['originalUsedAmount'],'retainedForFee'=>$item['retainedForFee'],'restoredAmount'=>$item['restoredAmount'],'sourceCreditVersion'=>$item['sourceCreditVersion'],'creditVersion'=>$item['proposedCreditVersion'],'availableAfterAllocation'=>$item['proposedAvailableCredit'],'recordedAt'=>(new \DateTimeImmutable($item['recorded_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'newCashMovement'=>'0.00'];
            }else{
                if($amount>$original-$used-$refunded||$item['available_after_refund']!==WorkspacePricingMoney::format($original-$used-$refunded-$amount))throw new ConflictHttpException('Customer credit refund balance requires reconciliation.');$refunded+=$amount;
            }++$version;
        }
        if($row['amount_adjustment']!==WorkspacePricingMoney::format($original-$initial)||$row['refunded_amount']!==WorkspacePricingMoney::format($refunded)||$row['used_amount']!==WorkspacePricingMoney::format($used)||(int)$row['usage_version']!==$version)throw new ConflictHttpException('Customer credit balance does not match retained uses/restorations.');
        $latest=max(array_merge([$row['recorded_at']],array_column($uses,'recorded_at'),array_column($restorations,'recorded_at'),array_column($refunds,'recorded_at'),array_column($feeGroups,'recorded_at'),array_column($correctedSource['corrections'],'recorded_at')));
        return $row+['effectiveAmountCents'=>$original,'sourceCorrections'=>$correctedSource['corrections'],'latestRecordedAt'=>$latest,'usedCents'=>$used,'refundedCents'=>$refunded,'availableCents'=>$original-$used-$refunded,'restoredUseIds'=>$restored,'feeAllocatedUseIds'=>$allocated,'feeConsumedCents'=>$feeConsumed,'feeAllocationsByUse'=>$allocationDetails];
    }
}
