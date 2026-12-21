<?php

declare(strict_types=1);
namespace App\Service;
use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Only frozen agreed rules apply. No debt posting, settlement or refund. */
final class RentalCancellationFees
{
    public function assess(?array $agreement, string $initiator): array
    {
        // Missing fields on earlier agreements mean the historical zero-fee default.
        $stored = $agreement['policySnapshot']['effective'] ?? [];
        $policy = ['cancellationRulesEnabled' => $stored['cancellationRulesEnabled'] ?? false,
            'cancellationFeeType' => $stored['cancellationFeeType'] ?? 'fixed', 'cancellationFeeValue' => $stored['cancellationFeeValue'] ?? '0.00'];
        $fee = 0;
        if ($initiator === 'customer' && $policy['cancellationRulesEnabled']) {
            foreach ($policy as $key => $value) $policy[$key] = RentalPolicyDefinition::value($key, $value);
            $value = WorkspacePricingMoney::cents($policy['cancellationFeeValue'], false);
            $base = WorkspacePricingMoney::cents($agreement['quote']['estimatedTotal'] ?? '0.00', false);
            $fee = $policy['cancellationFeeType'] === 'fixed' ? $value
                : intdiv($base, 10000) * $value + intdiv(($base % 10000) * $value + 5000, 10000);
            if ($fee > WorkspacePricingMoney::MAX) throw new UnprocessableEntityHttpException('Cancellation fee exceeds supported monetary limits.');
        }
        return ['policy' => $policy, 'calculatedFee' => WorkspacePricingMoney::format($fee), 'financialReviewRequired' => $fee > 0];
    }
}
