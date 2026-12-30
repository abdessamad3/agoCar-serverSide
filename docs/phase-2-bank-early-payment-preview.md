# Increment 2.95 — scoped early bank payment preview

Approved V3 decision 117 separates manual actual early payout from bank-table
updates. POST /api/workspaces/vehicle-financing/{id}/early-payment-preview checks
the current schedule version, positive amount, explicit-offset actual date and
selected-agency source account. It validates the full account ledger/global shared
bank funds, account opening time/state, financing scope and remaining scheduled
obligation. Preview records no payment, cash entry, expense, schedule or audit.
Company money-lock bookkeeping may be established to serialize the review.

An independent financing.payment_record permission is registered with no implicit
role grants; the platform administrator controls delegation. Table-management
permission alone does not authorize payout. Vehicle viewing and fresh agency /
company membership are required. Explicit denials apply even to owners. Narrowly
granted employees need no unrelated global financial-report permission; their
account balances are hidden. Shared-company bank balances are always hidden here.

The result distinguishes proposed cash/bank reduction from the unchanged bank
installments and marks the upcoming need for a bank-table update. No automatic
allocation, amortization or closure is inferred, including a full-amount proposal.
The original agency and vehicle reference survive archive/transfer. Responses are
private/no-store. Execution and actual repayment evidence remain the next step.

Verification: 22 tests / 106 assertions, exit 0, zero errors/failures/skips;
schema preflight and container lint passed. Coverage includes authority/denials,
limited employee visibility, shared-bank hiding, foreign accounts, transfer,
archive/inactive membership, stale bank table, insufficient funds, overpayment,
invalid actual dates/money, corrupted ledger and no financial writes. One initial
foreign-agency assertion expected 404 while that agency lacked the independent
grant; corrected to its established 403 without expanding authority. No schema
migration or full regression. Evidence: bank-early-payment-preview-final.*.
