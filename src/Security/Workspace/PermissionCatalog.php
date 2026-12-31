<?php

declare(strict_types=1);

namespace App\Security\Workspace;

/** Approved defaults only. Unknown operations remain denied, including for owners. */
final class PermissionCatalog
{
    private const DEFAULTS = [
        'storage.company_usage_view' => ['owner'],
        'financing.schedule_manage' => ['owner', 'accountant'],
        'financing.payment_record' => [],
        'financing.document_view' => [],
        'financing.document_upload' => [],
        'financial.cash_settlement_request' => [],
        'financial.cash_settlement_decide' => ['owner'],
        'financial.cash_review_record' => ['owner', 'manager', 'accountant'],
        'expense.attachment_view' => [],
        'expense.attachment_upload' => [],
        'supplier.state_manage' => [],
        'supplier.profile_manage' => [],
        'financial.account_correct_opening' => [],
        'receipt.extra_copy' => [],
        'financial.account_manage_state' => ['owner', 'accountant'],
        'financial.account_open' => ['owner', 'accountant'],
        'financial.transfer_record' => ['owner', 'accountant'],
        'rental.cancellation_fee_decide' => ['owner'],
        'rental.cancel_confirmed' => ['owner', 'manager'],
        'rental.cancel' => ['owner', 'manager', 'employee'],
        'rental.cancel_company' => ['owner', 'manager'],
        'rental.agreement_revise' => ['owner', 'manager'],
        'rental.agreement_history_view' => ['owner', 'manager', 'accountant', 'employee'],
        'rental.alternatives_view' => ['owner', 'manager', 'employee'],
        'rental.confirm' => ['owner', 'manager', 'employee'],
        'rental.follow_up_view' => ['owner', 'manager', 'employee'],
        'rental.follow_up_record' => ['owner', 'manager', 'employee'],
        'rental.customer_validate' => ['owner', 'manager', 'employee'],
        'rental.price_accept' => ['owner', 'manager', 'employee'],
        'policy.view' => ['owner', 'manager', 'accountant', 'employee'],
        'policy.manage' => ['owner', 'manager'],
        'pricing.view' => ['owner', 'manager', 'accountant', 'employee'],
        'pricing.manage' => ['owner', 'manager'],
        'rental.create' => ['owner', 'manager', 'employee'],
        'rental.update' => ['owner', 'manager', 'employee'],
        'vehicle.image_upload' => [],
        'vehicle.create' => ['owner', 'manager'],
        'vehicle.update' => ['owner', 'manager'],
        'vehicle.view' => ['owner', 'manager', 'accountant', 'employee', 'mechanic'],
        'rental.view' => ['owner', 'manager', 'accountant', 'employee'],
        'customer.document_view' => ['owner', 'manager', 'employee'],
        'customer.document_upload' => ['owner', 'manager', 'employee'],
        'customer.document_archive' => ['owner', 'manager'],
        'customer.create' => ['owner', 'manager', 'employee'],
        'customer.update' => ['owner', 'manager', 'employee'],
        'customer.view' => ['owner', 'manager', 'accountant', 'employee'],
        'rental.price_override' => ['owner', 'manager'],
        'payment.credit_restore' => ['owner'],
        'payment.credit_use' => ['owner'],
        'payment.refund' => ['owner'],
        'report.financial_view' => ['owner', 'manager', 'accountant'],
        'payment.record' => ['owner', 'manager', 'accountant', 'employee'],
        'payment.correct' => ['owner', 'manager', 'accountant'],
        'payment.cancel' => ['owner', 'manager', 'accountant'],
        'expense.vat_classify' => ['accountant'],
        'expense.record' => ['owner', 'manager', 'accountant'],
        'list.export' => ['owner', 'manager', 'accountant'],
        'customer.archive' => ['owner', 'manager'],
        'vehicle.archive' => ['owner', 'manager'],
        'team.manage' => ['owner'],
    ];

    public function names(): array { return array_keys(self::DEFAULTS); }

    public function allowed(string $permission, array $roles, array $grants, array $denials): bool
    {
        if (!array_key_exists($permission, self::DEFAULTS) || in_array($permission, $denials, true)) {
            return false;
        }
        return in_array($permission, $grants, true)
            || array_intersect($roles, self::DEFAULTS[$permission]) !== [];
    }
}
