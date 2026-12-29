# Phase 2 increment 2.54 — linked mistaken-payment voids

Subsequent increment 2.55 supports receipt increases and reductions together when
their nonzero net related amount fits the remaining settlement; see
[opposite receipt errors](phase-2-cash-mixed-errors.md). The text below retains
the 2.54 checkpoint context.

V3 decision 140 includes reviewing a mistakenly recorded receipt and its related
cash settlement before correction. A corrected amount of zero now produces the
existing retained payment-void operation inside the atomic linked group. It never
records an actual customer refund, negative customer payment or operating expense.

## API and permissions

The existing cash settlement `payment-correction-preview` and `payment-corrections`
POST routes are reused. Select `correctedAmount: "0.00"` with a positive explicit
`settlementPortion`; the preview returns `operation: "void"` on that receipt row.
The complete reviewed plan, reason, key and `confirmedLinkedCorrection=true` are
still required for recording. Client-injected operation metadata cannot override
the recalculated amount/operation or current authority.

Each zero row requires `payment.cancel`; each positive corrected amount requires
`payment.correct`. These permissions are independent, and a group containing both
operation types requires both. Existing financial viewing, settlement decision
and rental/customer/vehicle/pricing viewing permissions remain required. Current
denials/revocation are rechecked under locks, including on original exact retries.
No role defaults or permission catalogue entries change.

## Atomic recording and retained evidence

The void uses the effective amount actually covered by the selected count, which
can come from an earlier retained correction. The group records that source head,
void, positive related portion, one linked settlement reversal, rental paid total/
version changes, payment status `annulee` and audit in one transaction. The original
payment amount/date, receipt, earlier correction, count and settlement stay retained.
The receipt's existing positive correction head stays unchanged by a void. No zero
`RentalPaymentCorrection` is created and no bank/customer transfer is performed.

Example: opening cash 1000, a mistaken receipt 300 and an approved settlement -300
produced counted cash 1000. The reviewed void adds -300 and the explicitly linked
reversal adds +300: cash stays 1000, paid becomes zero and the agreed rental debt
reopens. If the counted effective receipt was previously corrected to 250, the
void/reversal use 250 and retain that source correction. Partial related portions
retain the unrelated residual and only offset the explicitly approved portion.

One group can contain positive-amount corrections and voids, in either order,
within one rental or across rentals. Per-rental versions advance sequentially.
History merges child operations by journal entry identity, not by unrelated table
IDs, preserving batch order and preventing duplicate receipt consumption. All
entries share the server approval timestamp; any child or audit failure rolls
the entire group and payment status back. Original exact retries do not post twice.

Ledger and rental payment history validate the nullable void links, source heads,
amounts, actors/timestamps, operation markers, entry kind/key and original count
cutoffs. Detached/orphan void proof, mismatched status, source or allocation, and
bank recasting fail closed. Ordinary historical void guards stay in place; regular
new receipts retain their existing independently authorized void workflow.

## Schema and remaining scope

Migration 114 (`Version20261222240000`, 5 SQL) adds nullable restricted batch/source
correction references and a portion to existing voids. Existing ordinary voids keep
null metadata. Downgrade refuses linked evidence. Earlier empty cash-review replay
removes/restores the dependent schema in order.

Supported sources remain retained confirmed pre-delivery receipts at the selected
latest approved cash settlement, with current boundaries, available residual and
explicit same-direction portions. Positive-amount corrections and zero voids may
share a group; mixed-direction errors and unrelated old errors still require the
broader reviewed workflow. Delivered/returned/cancelled sources, dependent refunds/
excess credit, broader multi-settlement review, frontend and reports remain pending.
Voiding a wrong receipt is distinct from cancelling the rental or returning money.

## Verification

Initial posting verification passed 6 tests / 189 assertions, including prior
correction heads and both child-operation orders in one/multiple rentals. Expanded
focused verification passed 110 / 1939, and committed-state/selection bounds
checks passed 9 / 168. A final source-head guard rejects an older equal-amount
correction even if the stored plan was changed to match; its focused interop run
passed 7 / 210. Each completed run exited 0 with no errors/failures/skips.
An initial affected run was intentionally stopped (exit 137) before completion to
add that final guard; it is not a completed verification result. The fresh final
affected run on candidate 0109abe passed 400 tests / 4673
assertions, exit 0, zero errors/failures/skips. It includes all new preview,
recording and committed-state cases, ordinary void/correction and historical
payment paths, cash review/request/approval, account state/opening/reset, and
representative cash/bank collections, transfers, expenses and shared banks.
Development migration/schema/container validation passed. Dedicated test schema
and container validation also passed after the dependent migration replay checks.
Completed focused,
committed-state and affected verification/checkpoint results are recorded in
`/workspace/phase-2-status.md`; logs/JUnit use
`/workspace/phase-2-logs/cash-linked-void-*`.

This is one functional increment under the user's 20-change cadence; no full
backend run. The scheduling counter is now 3/20 after its final affected checks
passed. Last successful full baseline remains 2.45 / 7e09aad.
