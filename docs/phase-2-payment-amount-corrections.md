# Phase 2 increment 2.31 — atomic payment amount corrections

POST /api/reservation/{id}/payments/{receiptId}/corrections uses independent
payment.correct authority (existing owner/manager/accountant defaults; explicit
employee grant) and related scoped views. Current rental version, agency request
key, positive correctedAmount and reason are required. It cannot replace the
account, customer, rental, currency or original receipt time. A zero amount uses
the separately authorized full void operation. The initial scope is an ordinary
active receipt on a confirmed pre-delivery rental in its current agency; excess
credit, archived/transferred and settled operational sources remain guarded.

One immutable RentalPaymentCorrection retains old/new amounts, signed difference,
previous correction, original receipt/rental/account, actor/time/reason and source
version. The original Paiement and receipt amount/date remain unchanged. A signed
payment_correction ledger entry adjusts only the booked difference in the current
recording period. There is no new Paiement, cash receipt, customer refund, fee,
rental price change or additional rental income. The receipt's nullable active
correction pointer and target paid/version cache update atomically. Audit failure
rolls back both the correction and its projections, including a prior head.

Repeated corrections form an ordered immutable chain. History verifies scope,
original ordinary allocation, old/new continuity, previous IDs, increasing source
versions, ledger differences and active pointer before trusting effective amounts.
Exact retries retain their original event after later corrections; changed reuse
and live revocation conflict/deny. Increases cannot exceed agreed principal;
reductions cannot overdraw recorded account funds. Independent recording, full
void and actual-refund permissions are not implicitly granted.

Payment lists retain original amount/allocation and expose effectiveAmount,
last corrected amount and activeCorrectionId. Correction history paginates before/
after evidence. Retried original creation keys cannot collect again. Full void
and later cancellation/refund reconcile the corrected effective amount rather
than the historical original, while applied customer credit remains independent.

Migration 96 creates correction evidence and the restrictive active pointer.
Legacy reset/downgrade preserve history. The existing receipt backfill test now
unwinds/replays 96 around 95/94/93/92/91 in the disposable test database.

Pending: excess-backed credit retraction/amount correction, historical/operational
settlements, nonzero credit/cash fee allocation, other payment kinds, frontend
and remaining Phase 2 work. No production cutover.

## Verification

Focused verification passed 43 tests / 542 assertions, covering repeated and
current-snapshot corrections/retries, live permission revocation, independent
authority, strict input, principal/account bounds, chain/ledger corruption,
audit rollback, corrected voids and later cancellation/refunds. Development
migration 96 (9 SQL statements), Doctrine mapping/schema validation and container
lint passed. The receipt backfill test unwinds/replays 96/95/94/93/92/91; no full
fresh-schema replay is claimed. Final full regression passed 1219 tests / 7934
assertions, exit 0, with zero errors/failures/skips in the retained JUnit report.
Test database/schema, public PHP entrypoint and private document storage
preflights passed. Logs and JUnit are retained under
/workspace/phase-2-logs/payment-correction-*. Frontend and original V3 are unchanged;
no remote push, deployment or bank operation was performed. Phase 2 remains
incomplete.

## Subsequent increment 2.32

[Historical payment scope](phase-2-historical-payment-corrections.md) permits
the original confirmed agency to correct ordinary pre-delivery receipts after
soft archives or an internal vehicle transfer. It retains the existing amount,
ledger and authority checks; operational/excess-backed settlements remain pending.
