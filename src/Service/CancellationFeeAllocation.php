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
}
