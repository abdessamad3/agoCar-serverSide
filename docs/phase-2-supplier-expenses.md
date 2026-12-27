# Phase 2 increment 2.38 — supplier expense balances and actual payments (V3 173)

The scoped expense workflow records the expense once and pays it through separate
actual outgoings. An 800 expense initially shows paid 0 / remaining 800; paying
300 gives paid 300 / remaining 500, then paying 500 settles the same expense.
Neither payment creates another expense or customer collection. Full expense
recognition is separate from payment timing, consistent with V3 32/173.

## Scoped sources and APIs

- POST/GET /api/expenses/suppliers creates and lists agency-owned suppliers.
- GET /api/expenses/suppliers/{id} exposes that supplier's expense balances.
- POST/GET /api/expenses records and lists registered expenses.
- GET /api/expenses/{id} exposes total, paid, remaining, payment status and current
  expense VAT/operating-cost breakdown.
- POST/GET /api/expenses/{id}/payments records actual payments and retained history.

Financial visibility is required; writes additionally require existing
expense.record authority (owner/manager/accountant defaults, explicit grants for
others). Action grants do not implicitly grant financial report/bank visibility.
Optional vehicle assignment requires vehicle.view and selected-agency ownership;
explicit denial suppresses the vehicle ID in expense reads. Supplier contact
creation supports name and optional phone/email/address; supplier profile editing,
archive controls and the rest of supplier-field management remain pending.

Fournisseur now has nullable agency ownership and retained creation request data.
Legacy unowned suppliers remain unassigned/invisible to scoped lookups; no company
is inferred from a caller or old global record. Supplier search groups its OR
conditions within the agency constraint. Retried supplier creation uses retained
input and can find the original archived supplier without recreating it. Archived
suppliers cannot receive new expense definitions, but their old balances remain
readable/payable. Current contact edits cannot rewrite frozen supplier labels on
old expense definitions.

## Definition and payment integrity

WorkspaceExpenseRecord freezes the expense total/category/description, supplier
and label, optional vehicle, incurred date, optional due date, selected policy
timezone and creation request key. The current version advances only with actual
payments in this workflow. Unknown due dates stay null/unknown; overdue uses the
explicit due date and frozen IANA timezone, and disappears when the balance is
settled. No unprovided due date or recurring installment is generated.

ExpensePaymentReceipt retains one PaiementDepense, one negative expense_payment
account entry, actual paid time, scope, actor/reason, source version and paid-after
snapshot. Current user/agency/membership/assignment, definition/expense and account
are refreshed under locks. Amounts use exact cents; account funds, opening time,
current expense balance/version and actual-payment confirmation are checked.
Account archival and state reconciliation remain enforced by the shared ledger.

An 800 expense can be paid 300 cash then 500 bank; cache/status/version are updated
once from persisted proof. The last actual payment date is the maximum actual
time, not blindly the last entered row. Historical retries after later settlement
return their original proof even when current funds/outstanding are smaller.
Changed reuse conflicts and live revocation still denies. Failure of expense,
supplier or payment audit rolls back all corresponding new records and projections.

WorkspaceExpenseEvidence validates immutable definition scope/content, all actual
expense payments and their account/ledger links, sequential payment versions,
prefix paid snapshots and current paid/status/date caches. Missing/altered evidence
blocks reads and further payments. The account ledger invokes the same evidence
review before accepting outgoing expense entries. Legacy float-based recalculation
and global expense/supplier controllers are not enabled for workspace operations.

## Related financial behavior

Supplier liabilities are separate from customer receivables. List totals reflect
the applied supplier/payment-status filters and all matching records; payment
history is paginated. Bank transfer fee expenses share the expense listing through
their existing retained proof, without a second expense or payable payment path.
Their fully paid source cannot be paid again through the generic registered path.

VAT classification changes operating cost/recoverable VAT only. For gross 800,
paid 300 and recoverable VAT 100, operating cost is 700 while supplier debt is
still 500. Historical VAT reads now retain the same classification on archived
expenses; settlement of an old registered expense or archived supplier does not
erase the debt or tax snapshot. Original cash movements remain unchanged.

Unregistered legacy expenses are not silently adopted: direct access requires
provenance review, and the new list covers registered definitions plus validated
bank fee expenses. Conversion of specialized maintenance/insurance/recurring
expense sources, attachments, supplier profile/lifecycle controls and expense/
payment correction/refund workflows remain pending. Expense evidence and VAT
cost summaries use bounded batches of 400 sources; supplier lists reconcile all
matching records before pagination rather than trusting unchecked legacy totals.
A 501-expense supplier balance request used approximately 25 SQL statements,
including scope and financial validation, within the regression limit of 80.
Broader financial/report acceptance remains pending. No claim of complete V1
expense conversion or production cutover is made.

## Storage and verification

Migration 101 creates definition/payment evidence and supplier ownership with
restrictive references and unique scoped request keys. Down refuses scoped
suppliers, definitions, payment proof or orphan expense entries. Legacy reset
also checks scoped suppliers even without membership rows. Fixture cleanup covers
the new evidence and suppliers. No frontend or canonical V3 change.

Initial focused verification passed 37 tests / 186 assertions. Expanded expense/
VAT/transfer/account-state/reset verification passed 183 tests / 864 assertions.
Final supplier/archive/migration/reset guards passed 59 tests / 275 assertions.
After batching, focused expense verification passed 49 tests / 244 assertions.
Final expense/VAT/transfer/account-state/reset compatibility, including the
501-expense performance check, passed 187 tests / 882 assertions, exit 0.
Development migration 101, schema validation and container lint passed; schema
validation and container lint passed again after the batch refactor.
Full backend regression passed 1426 tests / 9305 assertions, exit 0, with zero
errors, failures or skipped tests. Dedicated test database/schema, public PHP
entrypoint and private document storage preflights passed. Canonical V3 SHA256
remains cbcbff48bd63717980abec6a0821099cc495b0a79dc2462f7770d7fbafe98668;
frontend working tree remains clean and unchanged.

Verification artifacts are retained outside the repository in
/workspace/phase-2-logs/supplier-expense-*.log and .xml. Full regression also
retains supplier-expense-full.exit to distinguish a completed successful run
from interrupted terminal output. No remote push, deployment, frontend change
or direct bank operation is part of this increment.
