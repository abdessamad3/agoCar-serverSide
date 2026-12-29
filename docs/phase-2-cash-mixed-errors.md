# Phase 2 increment 2.55 — opposite receipt errors in one linked cash review

Increment 2.56 adds zero-net related groups and explicit keep-settlement review;
see [no-reversal corrections](phase-2-cash-no-reversal.md). The description below
retains the 2.55 checkpoint context.

V3 decision 140 permits reviewing several explicitly identified receipt errors
against an earlier cash settlement. The approved group now supports receipt
reductions and increases together, including a linked zero-amount void where
authorized. Only the net explicitly related error reverses the old settlement.
The system does not discover the actual amounts or infer their relationship.

## Calculation and safe execution order

Existing preview and recording routes/body fields are unchanged. Each selected
receipt retains a positive `settlementPortion` magnitude, bounded by that receipt's
actual proposed correction. Its signed contribution follows the payment adjustment;
its per-item `settlementReversal` has the opposite sign. The group adds these
contributions and reverses only their net amount. The net must be nonzero, match
the remaining settlement direction and not exceed its remaining magnitude. Gross
opposing portions can exceed the remaining residual while their net fits it.

Example: receipt A 500 should be 400 (-100), receipt B 250 should be 300 (+50),
on separate confirmed rentals. If both whole errors belong to an earlier -50 cash
settlement, preview shows +100/-50 component reversals, one +50 group reversal,
net payment adjustment -50 and net cash change zero. Both rental paid totals are
corrected, and original receipts/count/settlement stay retained. Partial explicit
portions preserve the unrelated net residual. Surplus settlements use the same
signed arithmetic with the opposite net direction.

The preview stably orders reductions before increases, preserving relative order
within each sign. This keeps every per-rental intermediate paid amount inside
zero and the retained agreed total. Rental summary order follows the resulting
receipt order so recalculation of a returned plan is deterministic even if the
original selection listed increases first. The user must approve the complete
returned plan; changing its order/values after review cannot authorize posting.
All monetary calculations use integer cents/exact decimal strings.

## Recording, permissions and proof

The existing atomic recorder, current authority/source locks, exact original
retries, one group reversal, allocation uniqueness, source heads, version checks
and audit rollback remain in use. Same-rental corrections advance sequential
versions; different rentals retain independent versions. Ordinary all-reduction,
all-increase and correction/void groups keep their prior stable order and result
shape. No table, migration, permission catalogue or frontend change is introduced.

Positive corrected amounts require `payment.correct`; zero requires
`payment.cancel`. A group containing both operation types still requires both
alongside financial-view, cash-decision and context-view grants. Directions do
not grant any permission. A void remains a mistaken-entry correction, not a real
customer refund. No customer payment, operating expense or bank transfer is created.

History now validates each signed component against its own payment error, then
checks the net consumed residual and original group movement. It also validates
reduction-before-increase journal order and every per-rental intermediate paid
total, alongside existing scope, source, timestamps, contiguous boundaries and
immutable evidence checks. Old same-direction groups remain valid without a data
rewrite. Altering component signs/allocations or net proof fails closed.

## Supported scope and remaining work

Current confirmed pre-delivery source, latest approved settlement, current account/
review boundaries, positive explicit portions and no pending conflicting request
rules remain. Zero net related contribution, a net opposite to the residual,
fully consumed residuals or explicitly unrelated old errors require the broader
reviewed no-reversal/new-review workflow; no dummy zero reversal is created.
Dependent delivered/returned/cancelled, refund/excess credit sources, broader
multi-settlement review, frontend and reports remain pending. Overall decision
140/V3 and market-readiness completion are not claimed.

## Verification

Initial new-path checks passed 14 tests / 448 assertions. Final focused checks
passed 33 / 943, exit 0, with zero errors/failures/skips, including shortage/
surplus, both input orders, same/different rentals, partial signed allocation,
zero/opposite/excess net rejection, explicit voids, changed plans/proof, and rollback
when a later increase or audit fails after the earlier reduction/void was flushed.
Representative existing correction/void and repeated-allocation groups pass in
the same run. Development schema and dependency-container checks passed.

Complete affected JUnit confirms 422 executed tests / 5280 assertions with zero
errors/failures/skips. The wrapper stdout ended before the CLI summary and its exit
file was not retained after execution interruption; no exit code is inferred. The
complete 422-case XML is preserved with a recovered-result JSON documenting this
limitation. A fresh run of all 22 new-path tests passed 607 assertions, exit 0, with
zero errors/failures/skips. Current schema/container checks also passed, exit 0.
Verification/checkpoint is recorded in `/workspace/phase-2-status.md`; logs/JUnit use
`/workspace/phase-2-logs/cash-mixed-errors-*`.
This is one functional increment in the user's 20-change interval; the counter
is now 4/20 after complete affected JUnit and the fresh focused run were verified. No full backend run;
last successful full baseline remains 2.45 / 7e09aad.
