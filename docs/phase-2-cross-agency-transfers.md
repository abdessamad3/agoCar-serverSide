# Phase 2 increment 2.41 — actual same-company cross-agency transfers (V3 170)

One confirmed actual transfer can debit an account in agency A and credit an
account in agency B of the same company. The selected workspace is the source
agency. The source and destination retain their own posting agency; no rental
income, customer payment or second transfer is created. No bank connection or
external bank operation is initiated.

## Authority and source validation

POST /api/financial-accounts/transfers keeps the existing payload. Agency/company
attribution comes from server-owned accounts, not submitted agency IDs. Current
financial visibility and financial.transfer_record are required in both agencies.
Owner/accountant defaults remain unchanged; managers/employees need explicit
transfer grants. Having full shared-bank visibility alone does not grant transfer
authority or another agency's business membership. Cross-company and unassigned
accounts are inaccessible. A source outside the selected agency is rejected.

The actor and membership/assignments are refreshed under locks. Both posting
agencies and account scopes are checked again; stale authority/scope cannot
authorize a write. Exact retries still require live authority on both sides.
They return original proof without new entries/audit even after later spending.
Changed reuse conflicts; archived accounts reject new movements, with rollback
of both sides and fees when any write/audit fails.

## Money and history

FinancialAccountTransfer freezes source agency (existing bureauId) and destination
agency (new targetBureauId). Each entry uses its account's posting agency. Retained
pair checks validate both companies/agencies, amounts, dates, actor/reason, keys,
fees and source links even when only one side is being viewed or spent.

Source funds and destination bounds use their proper agency contexts. Shared
banks still use reconciled whole-bank funds internally and keep per-agency
visibility. Two channels of the same physical shared bank are rejected as a
transfer: no fictitious money movement or allocation is recorded.

Optional bank fees remain exactly one paid expense/payment and extra source debit
in the source agency. Expense list/detail/VAT validation can internally reconcile
the destination counterpart without exposing its balance or unrelated records.
Paying transfer principal is neither operating income nor an operating expense.

GET /api/financial-accounts/transfers now includes incoming transfers attributed
to the selected destination agency. Its destination_transfer projection shows
the principal/counterparty/source/destination IDs but suppresses source bank-fee
amount, expense/payment/entry IDs, debit total and VAT classification path.
Ordinary account and shared-bank entry reads remain scoped by posting agency;
an incoming transfer does not reveal unrelated source movements or bank balance.

GET /api/financial-accounts/transfers/options returns paginated account ID, name,
kind, agency and shared-bank ID only for agencies where the actor can currently
transfer and view finances. It returns no balances/openings. Optional
sourceAccountId excludes that source and all channels of the same physical bank.
The UI can choose permitted counterpart accounts without changing workspaces to
submit a transfer. Frontend integration is still pending.

## Company transaction mutex and migration

All converted money writers already acquire shared-bank locks before agency/
account locks. That existing gateway now first upserts/locks one
financial_company_lock row per company, including companies without shared banks.
This prevents two cross-agency writers or later ordinary writers from taking
opposite counterpart locks concurrently. It holds no amount, authorization grant
or historical business data. It deliberately has no company foreign key to avoid
introducing a parent company lock in the opposite order to policy writers.
The row is recreated as needed and test cleanup includes it.

Migration 104 adds the mutex table, nullable destination agency, backfills old
transfers from their frozen source agency (old transfers were same-agency), and
indexes destination reads: 4 SQL statements. Original money entries/amounts are
unchanged. Legacy nullable destination metadata means the same source agency;
it never silently adopts a cross-agency destination. New constructors always
record the destination explicitly. A downgrade refuses any cross-agency proof;
empty/same-agency rollback and replay preserve old entries.

## Verification and remaining work

Initial transfer/cross-agency verification passed 78 tests / 408 assertions, exit 0,
including test migration/schema validation. Expanded affected-path verification
passed 208 tests / 1147 assertions, exit 0, including committed-snapshot retries,
current funds/revocation/scope, mutex contention without shared banks, old migration
replay, audit rollback, correction/archive interoperability, shared bank funds,
fees/VAT, ordinary rental collections/refunds and existing financial guards.
Development migration 104 (4 statements), schema validation and container lint
passed. Final history/expense/VAT verification passed 102 tests / 509 assertions,
exit 0, including an archived destination agency: historical source reads/VAT
remain valid while new transfers to the archived agency fail. Successful runs
have zero errors/failures/skips. Dedicated test database/schema, public PHP
entrypoint and private document storage preflights passed. Logs/JUnit:
/workspace/phase-2-logs/cross-agency-*.

This is functional change 2/6 after the full 2.39 baseline (df9a36d, 1464 tests /
9449 assertions). Full regression is scheduled only after six functional changes,
per docs/verification-policy.md. No full backend run is claimed for this increment.

Whole shared-bank lifecycle/opening corrections, later bank association changes,
broader report/export adapters, other financial V3 modules and frontend integration
remain pending. No new reversal or unapproved reconciliation feature is added.

Canonical V3 SHA256 remains cbcbff48bd63717980abec6a0821099cc495b0a79dc2462f7770d7fbafe98668.
Frontend source unchanged; no remote push, PR or deployment.
