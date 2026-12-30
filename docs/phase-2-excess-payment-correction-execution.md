# Increment 2.84 — execute supported excess-receipt corrections atomically

POST /api/reservation/{id}/payments/{receiptId}/corrections/excess consumes an exact
fresh reviewed proposal with current rental/credit versions, unique key and reason.
It supports corrections that preserve the original rental principal allocation.
Principal changes, credit shortfalls, dependent unavailable funds, counted-cash
links, archive and operational dependencies remain blocked for dedicated review.

The original receipt, payment and original credit amount stay unchanged. An
immutable ExcessPaymentCorrection records before/after actual receipt and credit
capacity, source versions, actor/reason/time, reviewed proposal and one distinct
signed correction ledger entry. It creates no new payment or actual customer
refund. Credit capacity has a separately reconstructed adjustment cache; uses,
restorations, refunds and fee allocations validate capacity at each event version.
A 700 to 650 correction preserves 600 rental principal and changes credit from
100 to 50, while 800 supports 200 credit. Returning capacity to its original value
does not erase earlier corrections. Repeated corrections can interleave with credit
use/refund; already committed credit cannot be retracted below those obligations.

Independent source proof validates correction chains against original receipt
backing and their ledger entries, with no circular credit/ledger dependency. Credit,
rental, fee and account histories retain coherent amounts. Exact retries return
the original event after current source/ledger reconciliation; current authority
is still required. All financial changes and audit are one transaction and roll
back together on audit failure. Populated financial proofs/capacity cannot be
removed through migration downgrade. Only agocar_test was migrated.

The advisory preview also now hides both balance fields for shared-bank channels.
Global funds are checked internally, preserving the established separate global
visibility grant rather than exposing aggregate bank money through this preview.

Verification:
- Initial focused execution: 13 tests / 283 assertions, exit 0.
- Final connected credit/refund/fee and legacy paths: 47 tests / 1256 assertions, exit 0.
- Additional increased-capacity use, restoration and refund beyond the original
  credit value: 1 tests / 27 assertions, exit 0. Overlapping initial/final suites
  are not additive. Final suites have zero errors/failures/skips.
- Dedicated-test migration/schema and final container lint passed. No full run.
- Logs/XML: /workspace/phase-2-logs/excess-payment-correction-* and
  /workspace/phase-2-logs/excess-credit-increased-capacity*.

Next: surface these immutable old/new correction rows in the existing rental
payment correction history with readonly viewing and current credit state.
No frontend or production deployment. Continue under the latest no-pause rule.
