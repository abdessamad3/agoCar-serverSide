# Increment 2.85 — excess corrections in existing rental payment history

The existing GET payment-corrections history now reads the appropriate immutable
excess correction rows for receipts that originally retained credit. It shows each
before/after actual receipt and credit capacity, actor, reason, time, source
versions and signed difference, without mixing the old original amount into the
current totals. Newest rows are paged; total count and current head/capacity are
computed independently of the selected page.

Current received money, rental allocation, original/current credit capacity,
availability, use (including fees), actual refunds and credit version are explicit.
Ordinary payment-correction history keeps its existing shape. Historical agency
attribution remains after rental archive and internal vehicle transfer. Current
credit projections and source proofs must reconcile before returning these values.

History uses the existing independent viewing rule; a payment recorder can read
permitted history after correction/financial-report authority is denied. It grants
no correction rights and exposes neither the recorded preview account balances
nor its raw proposal. Viewing changes no financial, audit, proof or version rows.

Verification: 12 tests / 293 assertions passed, exit 0, zero errors/failures/skips,
with dedicated-test schema preflight. Covers paging/head/current totals, readonly
authority, denied viewing, archived/transfer scope, corrupt projection and affected
ordinary historical correction paths. No constructor/schema changes or full run.
Logs/XML: /workspace/phase-2-logs/excess-payment-correction-history*.

Next: supported principal-changing excess corrections with true remaining rental
debt, current other payments/credit and subsequent collection/refund reconciliation.
Continue under the latest instruction; no twenty-change or repaired-failure pause.
