# Phase 2 increment 2.30 — full mistaken rental payment void

V3 8.6/19.95 distinguishes cancelling a mistaken/duplicate payment entry from an
actual customer refund. POST /api/reservation/{id}/payments/{receiptId}/void uses
payment.cancel (owner/manager/accountant defaults, employee only by explicit
platform grant) plus rental/customer/vehicle/pricing views. The current rental
version, agency request key and correction reason are required. The date is the
server recording time; clients cannot replace the amount, account, scope or date.
No global account balance viewing permission is granted or required.

The initial scope is one full ordinary receipt of an active confirmed pre-delivery
rental in the selected agency, with matching accepted agreement and no cancellation
settlement. An excess-backed receipt remains guarded until customer credit
retraction/dependency review exists. Already delivered, archived/transferred or
cancelled sources, dependent actual refunds and corrections that would overdraw
the recorded account require their separate settlement workflows. This does not
edit an amount in place or implement partial correction. A corrected replacement
can subsequently be recorded with a new key and current version.

One immutable RentalPaymentVoid links the original receipt, rental, original
account and compensating negative payment_void ledger entry. It retains the full
amount, source version, paid-after snapshot, actor, time and reason. The original
positive Paiement amount/date/note stay retained; its status becomes annulee.
The target paid cache decreases once and its version advances. Rental price,
status, accepted agreement, customer credit balances and income remain unchanged.
There is no negative Paiement, cash handover or refund receipt. The compensating
ledger amount corrects the booked account balance in the current recording period.
Audit failure rolls back the payment status, evidence, entry and rental caches.

Exact retries return original void evidence after later collections; changed
reuse or live revoked authority conflicts/denies. Repeating the original payment
creation key cannot collect again: its retained receipt now exposes cancelled
status and linked void. New confirmed collections use the reopened principal.
Current locking history reconciles both cancelled positive originals and linked
compensations; only active principal receipts enter cash cancellation/refund
snapshots. Applied customer credit remains independent. Account balances reject
unlinked, mismatched or wrongly scoped compensation rather than showing invented
funds. Ordinary payment lists now reconcile their snapshot before display.
GET /api/reservation/{id}/payment-voids paginates scoped evidence, and the existing
payment history keeps the original line with its status/linked correction.
Current void evidence is attached explicitly on original-payment retries, avoiding
lazy status loads from an older transaction snapshot. When all recorded payments
are validly voided, reconciled zero-collection history permits ordinary unpaid
cancellation. Its advisory preview excludes verified voids, and frozen positive
fees still go through the existing explicit approval/collection workflow.

Migration 95 adds restrictive unique original-receipt/entry evidence. Downgrade
and legacy reset preserve corrections. Existing receipt backfill checks now
unwind/replay 95 around 94/93/92/91 in the disposable test database.

Pending: partial amount edits/corrected replacement as one operation, excess credit
retraction, corrections after delivery/cancellation or historical source changes,
other payment kinds, fee allocation between credit/cash, other Phase 2 operations
and frontend integration. No production cutover.

## Verification

Compatibility passed 276 tests / 4084 assertions. Final void guards passed
35 tests / 467 assertions, including current-snapshot void/original-creation
retries, revocation, ledger corruption, applied credit, dependent outgoing funds,
zero-collection cancellation, frozen fee review and audit rollback. Completed
full-regression JUnit reports 1176 tests / 7392 assertions, zero errors/failures
or skips. The original shell output was unavailable after an interrupted wait;
the complete JUnit XML is retained instead. Test runner preflights and schema
validation preceded that completed run. Development migration 95, schema validation
and container lint passed. Existing receipt backfill exercised down/up around
95/94/93/92/91; no full fresh-schema replay claimed. Logs are retained under
/workspace/phase-2-logs/payment-void-*. Frontend and original V3 unchanged; no
remote push/deployment, outbound communication or bank operation was performed.
Whole Phase 2 remains incomplete.

## Subsequent increment 2.31

[Atomic payment amount corrections](phase-2-payment-amount-corrections.md) now
cover ordinary active receipt amount changes. A later full void reverses the
verified corrected amount while retaining the original payment and correction
chain. Excess-backed and historical/operational settlements remain pending.

## Subsequent increment 2.32

[Historical payment scope](phase-2-historical-payment-corrections.md) now keeps
ordinary pre-delivery payment voids and retained history accessible to the
original confirmed agency across soft archives and internal vehicle transfers.
No account movement or authority is transferred to the receiving agency.
