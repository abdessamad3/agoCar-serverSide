<?php
declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Proposed source allocation only; callers reconcile history and obtain approvals. */
final class CancellationFeeAllocation
{
    public function preview(string $received,string $appliedCredit,string $fee,string $creditRetained): array
    {
        $cash=WorkspacePricingMoney::cents($received,false);$credit=WorkspacePricingMoney::cents($appliedCredit,false);$charge=WorkspacePricingMoney::cents($fee,false);$retained=WorkspacePricingMoney::cents($creditRetained,false);
        if($charge<=0||$credit<=0||$retained>$credit||$retained>$charge||$cash>WorkspacePricingMoney::MAX-$credit)throw new UnprocessableEntityHttpException('Choose a supported credit retention within the applied credit and agreed fee.');
        $cashRetained=min($cash,$charge-$retained);
        return ['retainedFromAdvance'=>WorkspacePricingMoney::format($cashRetained),'retainedFromCredit'=>WorkspacePricingMoney::format($retained),'creditRestorationAmount'=>WorkspacePricingMoney::format($credit-$retained),'amountToRefund'=>WorkspacePricingMoney::format($cash-$cashRetained),'feeDifferencePendingReview'=>WorkspacePricingMoney::format($charge-$retained-$cashRetained),'currency'=>'MAD'];
    }
    public function sources(array $originalPlan,array $requested,string $totalRetained): array
    {
        if(!array_is_list($requested)||count($requested)>count($originalPlan))throw new UnprocessableEntityHttpException('Choose a bounded list of source credit uses.');
        $sources=[];foreach($originalPlan as $p)$sources[$p['creditUseId']]=$p;$picked=[];$sum=0;
        foreach($requested as $item){
            if(!is_array($item)||array_diff(array_keys($item),['creditUseId','amount'])||!is_int($item['creditUseId']??null)||!isset($sources[$item['creditUseId']])||isset($picked[$item['creditUseId']]))throw new UnprocessableEntityHttpException('Choose each original credit use once.');
            $amount=WorkspacePricingMoney::cents($item['amount']??null,false);if($amount>WorkspacePricingMoney::cents($sources[$item['creditUseId']]['amount'],false)||$sum>WorkspacePricingMoney::MAX-$amount)throw new UnprocessableEntityHttpException('A proposed retention exceeds its original credit use.');$picked[$item['creditUseId']]=$amount;$sum+=$amount;
        }
        if($sum!==WorkspacePricingMoney::cents($totalRetained,false))throw new UnprocessableEntityHttpException('Source retentions must match the proposed total.');
        $plan=[];$cumulative=[];
        foreach($originalPlan as $p){$id=$p['creditId'];$retained=$picked[$p['creditUseId']]??0;$cumulative[$id]=($cumulative[$id]??0)+$retained;$used=WorkspacePricingMoney::cents($p['amount'],false);$available=WorkspacePricingMoney::cents($p['availableAfterRestoration'],false)-$cumulative[$id];if($available<0)throw new UnprocessableEntityHttpException('The original credit availability requires review.');
            $plan[]=['creditUseId'=>$p['creditUseId'],'creditId'=>$id,'originalUsedAmount'=>$p['amount'],'retainedForFee'=>WorkspacePricingMoney::format($retained),'restoredAmount'=>WorkspacePricingMoney::format($used-$retained),'sourceCreditVersion'=>$p['creditVersion'],'proposedCreditVersion'=>$p['creditVersion']+1,'proposedAvailableCredit'=>WorkspacePricingMoney::format($available)];
        }return $plan;
    }

}
