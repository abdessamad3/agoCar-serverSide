<?php

declare(strict_types=1);

namespace App\Service;

use Symfony\Component\HttpKernel\Exception\UnprocessableEntityHttpException;

/** Advisory reconciliation of recorded payments; never records a refund or debt. */
final class RentalCancellationSettlement
{
    public function review(string $recordedPaid, array $assessment, array $payments): array
    {
        $paid = WorkspacePricingMoney::cents($recordedPaid, false);
        $fee = WorkspacePricingMoney::cents($assessment['calculatedFee'], false);
        $collected = 0;
        $issues = [];
        foreach ($payments as $payment) {
            if ($payment['deleted_at'] !== null || $payment['statut'] !== 'payee') {
                $issues[] = 'archived_or_unsettled_payment_history';
                continue;
            }
            try {
                $amount = WorkspacePricingMoney::cents($payment['montant'], false);
            } catch (UnprocessableEntityHttpException) {
                $issues[] = 'unsupported_payment_amount';
                continue;
            }
            if ($amount > WorkspacePricingMoney::MAX - $collected) {
                $issues[] = 'payment_sum_exceeds_supported_limit';
                continue;
            }
            $collected += $amount;
        }
        if ($collected !== $paid) $issues[] = 'paid_total_does_not_match_payment_history';
        $issues = array_values(array_unique($issues));
        $reconciled = $issues === [];
        return [
            'reviewStatus' => $reconciled ? 'ready_for_financial_review' : 'payment_reconciliation_required',
            'recordedPaidAmount' => WorkspacePricingMoney::format($paid),
            'paymentRecordCount' => count($payments),
            'reconciliationIssues' => $issues,
            'reconciledCollectedAmount' => $reconciled ? WorkspacePricingMoney::format($collected) : null,
            'calculatedFee' => WorkspacePricingMoney::format($fee),
            'retainedFromAdvance' => $reconciled ? WorkspacePricingMoney::format(min($fee, $collected)) : null,
            'refundableAmount' => $reconciled ? WorkspacePricingMoney::format(max(0, $collected - $fee)) : null,
            'feeDifferencePendingReview' => $reconciled ? WorkspacePricingMoney::format(max(0, $fee - $collected)) : null,
            'financialReviewRequired' => true,
        ];
    }
}
