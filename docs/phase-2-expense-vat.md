# Phase 2 increment 2.36 — expense VAT classification (V3 143 / 171)

V3 143 permits the accountant or explicitly authorized user to classify expense
VAT as recoverable; the default is nonrecoverable until confirmed. Independent
expense.vat_classify defaults only to accountant. Owner/manager/employee need an
explicit platform-controlled grant; financial report visibility is also required.

GET /api/expenses/{id}/vat shows the current cost/recoverable VAT breakdown and
retained assessment history for the selected company/agency. Without an assessment,
operating cost remains the full recorded expense and recoverable VAT is zero.
POST requires current expectedVersion (initially 0), requestKey, reviewed
grossAmount, documented vatAmount and reason. recoverable is a strict boolean,
default false. VAT must fit the positive gross expense. No default 20% rate or
supplier VAT amount is inferred from the legacy global settings.

For gross 1200 and VAT 200, recoverable classification gives net/operating cost
1000 and recoverable VAT 200. Nonrecoverable classification keeps operating cost
1200, with the documented net/VAT split retained. Neither records a payment,
cash/bank movement, VAT refund or legal filing, nor changes the recorded expense
or its paid amount. This is a derived expense summary; overall profit/tax reports
and invoice/rental VAT pricing remain separate pending integrations.

Company VAT is disabled by default. Platform-only GET/PUT
/api/platform/companies/{companyId}/vat-policy controls the company gate using
expectedVersion, enabled and reason. GET /api/expenses/vat-settings exposes its
scoped state to financial viewers. The response explicitly lists enforcement in
expense_vat_classification only; rental/invoice rates and inclusive/exclusive
pricing from V3 8.6 are not implemented or claimed by this increment. Existing
global V1 settings are not reused. Policy writes and their before/after audit
are atomic; current persisted platform authority is checked under locks.

Each classification is an immutable ExpenseVatAssessment with company/agency,
expense, gross/VAT/recoverability, sequential version, policy version, actor,
reason and server timestamp. Later classifications retain earlier ones. Exact
old retries return their original event; changed reuse conflicts. Disabling the
company gate blocks new classifications without rewriting older assessments.
Exact old retries still return retained evidence while current user authority
is required. Changed expense amounts or inconsistent retained scope/version/
amounts fail closed for reconciliation rather than silently excluding VAT.

Writes refresh user, agency, membership/assignment, company policy and expense
under locks. Current rows override an older repeatable-read snapshot. Expenses
must have explicit selected-agency ownership; foreign-company vehicles are
rejected while same-company vehicle transfers do not move expense ownership.
Bank fee expenses additionally reconcile their underlying transfer/expense/
payment/ledger evidence before tax classification. Classification never weakens
those retained financial invariants.

Transfer response bankFeeVatRecoverable remains its immutable recording default,
now explicitly aliased as bankFeeVatRecoverableAtRecording. The added
bankFeeVatClassificationPath links to the current expense VAT summary. The live
classification must be read from that summary, not inferred from old transfer
recording metadata. Exact transfer retries retain their original cash proof.

Migration 99 adds CompanyVatPolicy and ExpenseVatAssessment with restrictive
references and unique expense versions/agency request keys. Legacy reset and
downgrade refuse retained settings/assessments; both test cleanup paths include
the new tables. No frontend or canonical V3 change; no production cutover.
## Verification

Initial verification exposed a missing converted-route access-control entry;
corrected without granting unconverted endpoints. Focused verification then passed
23 tests / 90 assertions. Expanded verification passed 133 tests / 531 assertions,
covering exact calculations/defaults, strict inputs, historical retries, company
enable/disable, grant/denial/scope, audit rollback of both policy and assessment,
downgrade protection, current locks against old snapshots, unchanged actual bank
fee/transfer cash evidence and existing authorization/boundary/transfer/catalog
compatibility. Development migration 99 (4 SQL statements), schema validation
and container lint passed. Completed full-regression JUnit reports 1345 tests /
8891 assertions, zero errors/failures/skips. The original command session was
unavailable after environment resume; complete XML is retained without claiming
a shell exit code. Dedicated test database/schema, public PHP entrypoint and
private document storage preflights passed. No full fresh-schema replay.
Logs/JUnit are retained under /workspace/phase-2-logs/expense-vat-*.
Frontend and original V3 unchanged; no remote push, deployment or bank operation.
Whole Phase 2 remains incomplete.
