<?php
declare(strict_types=1);
namespace App\Service;
use App\Security\Workspace\WorkspaceAccess;
use Doctrine\DBAL\ArrayParameterType;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\HttpKernel\Exception\ConflictHttpException;

/** Checks immutable batch, receipt allocation and journal proof without posting or calling the ledger. */
final class CashCorrectionHistory
{
    public function __construct(private EntityManagerInterface $em,private CashReviewHistory $reviews){}
    private function require(bool $valid): void{if(!$valid)throw new ConflictHttpException('Linked cash correction evidence requires reconciliation.');}
    private function shape(array $value,array $keys): void{$this->require(count($value)===count($keys)&&!array_diff($keys,array_keys($value)));}
    private function cents(mixed $value,bool $signed=true): int
    {
        try{return WorkspacePricingMoney::cents($value,$signed);}catch(\Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException){throw new ConflictHttpException('Linked cash correction amount requires reconciliation.');}
    }
    public function review(array $accounts,array $states,WorkspaceAccess $a,bool $lock): array
    {
        $db=$this->em->getConnection();$suffix=$lock?' FOR UPDATE':'';$ids=array_keys($accounts);$company=$a->membership->getCompany()->getId();$agency=$a->bureau->getId();
        foreach($states as &$state)foreach($state['byId'] as &$s)$s+=['correctionVersion'=>0,'remainingAmount'=>$s['status']==='approved'?$s['request']['amount']:'0.00','linkedCorrections'=>[]];unset($state,$s);
        $headers=$db->fetchAllAssociative('SELECT * FROM cash_settlement_correction WHERE account_id IN (?) ORDER BY id'.$suffix,[$ids],[ArrayParameterType::INTEGER]);
        $rows=[];
        // Separate locking SELECTs retain current-read semantics under an older repeatable-read snapshot.
        foreach(['rental_payment_correction'=>'correction','rental_payment_void'=>'void'] as $table=>$operation){
            $previous=$operation==='void'?'source_correction_id':'previous_correction_id';
            $amounts=$operation==='void'?"c.amount AS old_amount,CAST(0 AS DECIMAL(10,2)) AS new_amount,CAST(-c.amount AS DECIMAL(10,2)) AS adjustment_amount,c.paid_after_void AS paid_after_correction,c.source_correction_id AS previous_correction_id":'c.old_amount,c.new_amount,c.adjustment_amount,c.paid_after_correction,c.previous_correction_id';
            $selected=$db->fetchAllAssociative("SELECT c.id,c.cash_correction_id,c.account_id,c.company_id,c.bureau_id,c.receipt_id,c.reservation_id,c.client_id,c.vehicle_id,c.actor_user_id,c.source_version,c.request_key,c.reason,c.recorded_at,c.ledger_entry_id,c.settlement_portion,$amounts,
                p.account_id AS receipt_account,p.company_id AS receipt_company,p.bureau_id AS receipt_agency,p.reservation_id AS receipt_rental,p.client_id AS receipt_client,p.vehicle_id AS receipt_vehicle,p.amount AS receipt_amount,p.allocated_amount,p.ledger_entry_id AS receipt_entry,p.source_version AS receipt_version,p.actor_user_id AS receipt_actor,p.received_at,p.payment_id,p.active_correction_id AS receipt_head,
                prev.new_amount AS previous_amount,prev.receipt_id AS previous_receipt,prev.ledger_entry_id AS previous_entry,prev.company_id AS previous_company,prev.bureau_id AS previous_agency,prev.account_id AS previous_account,prev.source_version AS previous_version
                FROM $table c LEFT JOIN cash_settlement_correction h ON h.id=c.cash_correction_id LEFT JOIN rental_payment_receipt p ON p.id=c.receipt_id LEFT JOIN rental_payment_correction prev ON prev.id=c.$previous
                WHERE (c.account_id IN (?) OR h.account_id IN (?)) AND (c.cash_correction_id IS NOT NULL OR c.settlement_portion IS NOT NULL".($operation==='void'?' OR c.source_correction_id IS NOT NULL':'').') ORDER BY c.ledger_entry_id'.$suffix,[$ids,$ids],[ArrayParameterType::INTEGER,ArrayParameterType::INTEGER]);
            foreach($selected as $row)$rows[]=$row+['operation'=>$operation];
        }
        usort($rows,static fn(array $left,array $right):int=>(int)$left['ledger_entry_id']<=>(int)$right['ledger_entry_id']);
        $byHeader=[];$known=[];foreach($headers as $h)$known[(int)$h['id']]=true;
        foreach($rows as $row){$this->require(isset($known[(int)$row['cash_correction_id']]));$byHeader[(int)$row['cash_correction_id']][]=$row;}
        $periods=[];$scopeEntries=[];
        foreach($headers as $h){
            $accountId=(int)$h['account_id'];$settlementId=(int)$h['settlement_id'];$s=&$states[$accountId]['byId'][$settlementId];
            $this->require(is_array($s)&&$s['status']==='approved'&&(int)$h['company_id']===$company&&(int)$h['bureau_id']===$agency&&(int)$h['actor_user_id']>0&&trim($h['reason'])!==''&&(int)$h['source_version']===$s['correctionVersion']);
            try{$p=json_decode($h['reviewed_plan'],true,512,JSON_THROW_ON_ERROR);}catch(\JsonException){throw new ConflictHttpException('Linked cash correction plan requires reconciliation.');}
            $this->require(is_array($p)&&($p['previewOnly']??null)===true&&($p['requiresLinkedApproval']??null)===true&&($p['accountId']??null)===$accountId&&($p['settlementId']??null)===$settlementId&&($p['settlementVersion']??null)===2&&($p['correctionVersion']??null)===$s['correctionVersion']&&($p['availableSettlementAmount']??null)===$s['remainingAmount']&&($p['originalSettlementAmount']??null)===$s['request']['amount']&&($p['actualCustomerRefund']??null)==='0.00'&&($p['currency']??null)==='MAD');
            $keep=array_key_exists('settlementEffect',$p);if($keep)$this->require($p['settlementEffect']==='keep_settlement');
            $this->shape($p,array_merge(['previewOnly','requiresLinkedApproval','accountId','settlementId','settlementVersion','expectedEntryId','reviewVersion','correctionVersion','availableSettlementAmount','originalSettlementAmount','paymentAdjustment','settlementReversal','remainingSettlementAmount','netCashAdjustment','balanceBefore','balanceAfter','actualCustomerRefund','currency','corrections','rentals'],$keep?['settlementEffect']:[]));
            $this->require(is_array($p['corrections']??null)&&array_is_list($p['corrections'])&&count($p['corrections'])>=1&&count($p['corrections'])<=100&&is_array($p['rentals']??null)&&array_is_list($p['rentals'])&&is_int($p['expectedEntryId']??null)&&is_int($p['reviewVersion']??null));
            $periods[$accountId]??=$this->reviews->inspect($accounts[$accountId],$a,$lock);$period=$periods[$accountId];$entries=[];$before=0;
            $scopeEntries[$accountId]??=array_column($db->fetchAllAssociative('SELECT id,company_id,bureau_id,entry_key FROM financial_account_entry WHERE account_id=?'.$suffix,[$accountId]),null,'id');
            foreach($period['entries'] as $e){$entries[$e['id']]=$e;if($e['id']<=$p['expectedEntryId'])$before+=$this->cents($e['amount']);}
            $children=$byHeader[(int)$h['id']]??[];$this->require(count($children)===count($p['corrections']));
            $entry=$h['entry_id']===null?null:($entries[(int)$h['entry_id']]??null);$this->require($h['entry_id']===null||$entry!==null);$direction=$this->cents($s['request']['amount'])<0?-1:1;
            $first=$entry['id']??(int)$children[0]['ledger_entry_id'];
            $this->require($first>$p['expectedEntryId']&&$p['expectedEntryId']>=$s['decision']['ledgerEntryId']&&isset($entries[$p['expectedEntryId']])&&$p['reviewVersion']>=1&&isset($period['reviews'][$p['reviewVersion']-1])&&(int)$period['reviews'][$p['reviewVersion']-1]['cutoff_entry_id']<=$p['expectedEntryId']);
            if($entry!==null){
                $this->require($entry['kind']==='cash_settlement_reversal'&&$entry['actor_user_id']===(int)$h['actor_user_id']&&$entry['reason']===$h['reason']&&$entry['occurred_at']===$h['recorded_at']&&$entry['recorded_at']===$h['recorded_at']);
                $entryScope=$scopeEntries[$accountId][$entry['id']];$this->require((int)$entryScope['company_id']===$company&&(int)$entryScope['bureau_id']===$agency&&$entryScope['entry_key']==='cash-link:'.hash('sha256',$h['request_key']));
            }
            foreach($states[$accountId]['byId'] as $other)if($other['status']==='approved'&&$other['decision']['ledgerEntryId']>$s['decision']['ledgerEntryId']&&$other['decision']['ledgerEntryId']<$first)$this->require(false);
            $rentals=[];foreach($p['rentals'] as $r){$this->require(is_array($r));$this->shape($r,['reservationId','expectedVersion','paidBefore','agreedTotal','paidAfter','outstandingAfter']);$this->require(is_int($r['reservationId'])&&is_int($r['expectedVersion'])&&$r['expectedVersion']>0&&!isset($rentals[$r['reservationId']]));$rentals[$r['reservationId']]=$r+['runningPaid'=>$this->cents($r['paidBefore'],false),'count'=>0];}
            $portion=0;$delta=0;$batchEntries=$entry===null?[]:[$entry['id']];$corrections=[];$seen=[];$lastSign=-1;
            foreach($children as $i=>$c){
                $item=$p['corrections'][$i];$this->require(is_array($item));$void=$c['operation']==='void';$this->shape($item,array_merge(['reservationId','receiptId','expectedVersion','correctedAmount','settlementPortion','oldAmount','activeCorrectionId','ledgerEntryId','paymentAdjustment','originalActorUserId','receivedAt','settlementReversal'],$void?['operation']:[]));if($void)$this->require($item['operation']==='void');$receiptId=(int)$c['receipt_id'];$rentalId=(int)$c['reservation_id'];$r=&$rentals[$rentalId];$e=$entries[(int)$c['ledger_entry_id']]??null;
                $this->require(is_array($item)&&is_array($r)&&!isset($seen[$receiptId])&&$e!==null&&($item['reservationId']??null)===$rentalId&&($item['receiptId']??null)===$receiptId&&($item['expectedVersion']??null)===$r['expectedVersion']&&(int)$c['source_version']===$r['expectedVersion']+$r['count']);$seen[$receiptId]=true;
                $change=$this->cents($c['new_amount'],false)-$this->cents($c['old_amount'],false);$allocated=$this->cents($c['settlement_portion'],false);
                $sign=$change<0?-1:1;$this->require($sign>=$lastSign);$lastSign=$sign;
                $this->require($change!==0&&($keep?$allocated===0:$allocated>0)&&$allocated<=abs($change)&&$c['old_amount']===($item['oldAmount']??null)&&$c['new_amount']===($item['correctedAmount']??null)&&$c['settlement_portion']===($item['settlementPortion']??null)&&$c['adjustment_amount']===WorkspacePricingMoney::format($change)&&$c['adjustment_amount']===($item['paymentAdjustment']??null)&&($item['settlementReversal']??null)===WorkspacePricingMoney::format(-$sign*$allocated));
                $sourceEntry=$c['previous_correction_id']===null?(int)$c['receipt_entry']:(int)$c['previous_entry'];
                if($void)$this->require(($c['previous_correction_id']===null?null:(int)$c['previous_correction_id'])===($c['receipt_head']===null?null:(int)$c['receipt_head']));
                $this->require($sourceEntry===$item['ledgerEntryId']&&$sourceEntry<=$s['request']['cutoffEntryId']&&($c['previous_correction_id']===null?null:(int)$c['previous_correction_id'])===($item['activeCorrectionId']??null)&&$c['old_amount']===($c['previous_correction_id']===null?$c['receipt_amount']:$c['previous_amount']));
                if($c['previous_correction_id']!==null)$this->require((int)$c['previous_receipt']===$receiptId&&(int)$c['previous_company']===$company&&(int)$c['previous_agency']===$agency&&(int)$c['previous_account']===$accountId&&(int)$c['previous_version']<(int)$c['source_version']);
                $this->require((int)$c['account_id']===$accountId&&(int)$c['company_id']===$company&&(int)$c['bureau_id']===$agency&&(int)$c['actor_user_id']===(int)$h['actor_user_id']&&$c['reason']===$h['reason']&&$c['recorded_at']===$h['recorded_at']&&$c['request_key']==='cash-link:'.hash('sha256',$h['request_key'].':'.$receiptId));
                $this->require((int)$c['receipt_account']===$accountId&&(int)$c['receipt_company']===$company&&(int)$c['receipt_agency']===$agency&&(int)$c['receipt_rental']===$rentalId&&(int)$c['receipt_client']===(int)$c['client_id']&&(int)$c['receipt_vehicle']===(int)$c['vehicle_id']&&$c['receipt_amount']===$c['allocated_amount']&&(int)$c['receipt_version']<(int)$c['source_version']&&($item['originalActorUserId']??null)===(int)$c['receipt_actor']&&($item['receivedAt']??null)===(new \DateTimeImmutable($c['received_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM));
                $this->require($e['kind']===($void?'payment_void':'payment_correction')&&$e['amount']===$c['adjustment_amount']&&$e['actor_user_id']===(int)$h['actor_user_id']&&$e['reason']===$h['reason']&&$e['occurred_at']===$h['recorded_at']&&$e['recorded_at']===$h['recorded_at']);
                $scope=$scopeEntries[$accountId][$e['id']];$this->require((int)$scope['company_id']===$company&&(int)$scope['bureau_id']===$agency&&$scope['entry_key']===($void?'void-payment:'.$c['payment_id']:'payment-correction:'.$receiptId.':'.$c['source_version']));
                $r['runningPaid']+=$change;++$r['count'];$this->require($r['runningPaid']>=0&&$r['runningPaid']<=$this->cents($r['agreedTotal'],false)&&$c['paid_after_correction']===WorkspacePricingMoney::format($r['runningPaid']));
                $portion+=$sign*$direction*$allocated;$delta+=$change;$batchEntries[]=$e['id'];$corrections[]=['id'=>(int)$c['id'],'receiptId'=>$receiptId,'reservationId'=>$rentalId,'ledgerEntryId'=>$e['id'],'oldAmount'=>$c['old_amount'],'newAmount'=>$c['new_amount'],'settlementPortion'=>$c['settlement_portion'],'requestVersion'=>(int)$c['source_version']+1]+($void?['operation'=>'void']:[]);unset($r);
            }
            foreach($rentals as $r)$this->require($r['count']>0&&$r['runningPaid']>=0&&$r['runningPaid']<=$this->cents($r['agreedTotal'],false)&&$r['paidAfter']===WorkspacePricingMoney::format($r['runningPaid'])&&$r['outstandingAfter']===WorkspacePricingMoney::format($this->cents($r['agreedTotal'],false)-$r['runningPaid']));
            $last=max($batchEntries);$actual=[];foreach($entries as $e)if($e['id']>$p['expectedEntryId']&&$e['id']<=$last)$actual[]=$e['id'];$this->require($actual===$batchEntries);
            if(isset($period['reviews'][$p['reviewVersion']]))$this->require((int)$period['reviews'][$p['reviewVersion']]['cutoff_entry_id']>=$last);
            $reversal=-$direction*$portion;$remaining=$this->cents($s['remainingAmount'])+$reversal;$after=$before+$delta+$reversal;
            $recordedReversal=$entry['amount']??'0.00';
            $this->require(($entry===null)===($reversal===0)&&$portion>=0&&$portion<=abs($this->cents($s['remainingAmount']))&&abs($delta)<=WorkspacePricingMoney::MAX&&$after>=0&&$after<=WorkspacePricingMoney::MAX&&$recordedReversal===WorkspacePricingMoney::format($reversal)&&$p['settlementReversal']===$recordedReversal&&$p['paymentAdjustment']===WorkspacePricingMoney::format($delta)&&$p['netCashAdjustment']===WorkspacePricingMoney::format($delta+$reversal)&&$p['remainingSettlementAmount']===WorkspacePricingMoney::format($remaining)&&$p['balanceBefore']===WorkspacePricingMoney::format($before)&&$p['balanceAfter']===WorkspacePricingMoney::format($after));
            $s['remainingAmount']=WorkspacePricingMoney::format($remaining);++$s['correctionVersion'];
            $s['linkedCorrections'][]=['id'=>(int)$h['id'],'accountId'=>$accountId,'settlementId'=>$settlementId,'actorUserId'=>(int)$h['actor_user_id'],'reason'=>$h['reason'],'recordedAt'=>(new \DateTimeImmutable($h['recorded_at'],new \DateTimeZone('UTC')))->format(DATE_ATOM),'sourceVersion'=>(int)$h['source_version'],'correctionVersion'=>$s['correctionVersion'],'reversalEntryId'=>$entry['id']??null,'settlementReversal'=>$recordedReversal,'balanceBefore'=>$p['balanceBefore'],'balanceAfter'=>$p['balanceAfter'],'remainingSettlementAmount'=>$p['remainingSettlementAmount'],'corrections'=>$corrections,'actualCustomerRefund'=>'0.00']+($keep?['settlementEffect'=>'keep_settlement']:[]);unset($s);
        }
        return $states;
    }
}
