# Phase 2 increment 2.53 — atomic linked receipt corrections and cash reversal

Subsequent increment 2.54 adds linked zero-amount mistaken-payment voids, including
groups containing both operation types; see [linked voids](phase-2-cash-linked-voids.md).
The description below retains the 2.53 checkpoint context.

V3 decision 140 requires correcting explicitly selected receipt errors while
reversing only their related portion of an earlier cash settlement. This increment
records that approved group atomically, retaining the original payment, receipt,
count, settlement request and original decision. It extends increment 2.52's
preview; it does not infer a cause or perform a bank/customer transfer.

## API and authority

`POST /api/financial-accounts/{id}/cash-settlements/{settlementId}/payment-corrections`

The body contains `requestKey`, a nonempty `reason`, `reviewedPlan` (the complete
current preview response), and `confirmedLinkedCorrection=true`. No injected
actor, company, arbitrary posting amount or backdated approval time is accepted.
All current financial-view, cash-settlement-decision, payment-correction and
rental/customer/vehicle/pricing-view grants are required. Explicit denials and
revocation apply even to owners. Other users require the existing explicit
delegation; no new permission or automatic default is introduced.

User, company financial serialization, agency, membership/assignment, account and
source evidence are locked/refreshed before posting. The preview is recalculated
against current locked proof, receipt correction heads, rental versions, entry
and review boundaries, available settlement amount and link version. Its complete
values and list order must match the reviewed plan; JSON object member order has
no meaning. The preview never acts as a saved authorization token.

## Posting and history

One immutable `CashSettlementCorrection` records the reviewed plan, actor, reason,
time, source version and linked reversal entry. Each `RentalPaymentCorrection`
links to that batch and a positive explicitly related settlement portion. Unique
agency request keys, settlement correction versions, batch/receipt allocations and
entry links prevent duplicate posting or consumption. Amounts remain integer
cents/exact decimal strings. The original settlement entry is never edited.

The transaction records one `cash_settlement_reversal` and one ordinary
`payment_correction` entry per selected receipt. Rental paid totals and receipt
correction heads advance together. Several receipts in one rental use successive
rental versions; several rentals have independent versions. All entries share the
server approval timestamp and responsible actor/reason. The batch is either fully
committed, including audit, or fully rolled back.

Example: entered receipt 500 should be 400 and a -100 cash settlement was already
approved. Correcting the receipt adds -100 while the linked reversal adds +100:
cash stays unchanged and rental paid becomes 400. A partial link preserves the
unrelated residual. Different still-eligible receipts can consume the remaining
settlement amount in later approved batches, without consuming it twice. Separate
source/portion sums, rental totals and final account bounds are checked.

The settlement detail/history retains `correctionVersion`, signed `remainingAmount`
and immutable `linkedCorrections`; correction listing exposes the batch and portion
on linked rows. Original decision versions/status stay unchanged. Original exact
retries return the retained batch result even after later movement, further batches
or account archival, provided current permissions and proof remain valid. Changed
keys, reasons or plans cannot replay the old posting under different terms.

Cash history validates batch versions, scope, actors, timestamps, original count
cutoffs, previously effective receipt amounts/heads, explicit allocation amounts,
individual correction versions, combined rental totals, balances and contiguous
account entry boundaries. Missing/altered/orphan reversal or allocation evidence
fails closed. Financial ledger reads/spending validate the new entry kind only
with linked proof; bank/shared-bank channels cannot accept it. Rental correction
history also validates linked proof and detects counted corrections with their
link removed. Ordinary post-count new receipts retain their existing correction
path; the historical correction/void guard is not bypassed globally.

These are book corrections, not new customer money, actual refunds, operating
expenses, rental income entries or direct bank access. Private no-store responses
and existing tenant boundaries apply.

## Supported scope and remaining work

The supported sources match the current preview: positive corrected amounts for
active receipts on retained confirmed pre-delivery rentals, against the most recent
approved settlement for that cash account. A pending cash settlement request must
be resolved before preparing/posting a linked correction. Later approved
settlements require a broader review. A receipt amount already corrected after
the selected count is not silently linked to that earlier count again. A future
count/settlement can explicitly establish a new boundary; old links remain intact.

Mixed-direction errors and old corrections explicitly unrelated to the residual
need their broader reviewed workflow; this increment keeps the preview's same-
direction, positive explicitly related portions. Linked zero-amount voids,
dependent delivered/returned/cancelled, refund/excess
credit workflows, and broader simultaneous linkage across several settlements
remain pending. Frontend, reports and overall V3 completion are not claimed.

## Schema and verification

Migration 113 (`Version20261222230000`, 8 SQL) creates the immutable batch table,
restricted account/request/entry references and unique request/version indexes,
then adds nullable batch/portion links and unique per-batch receipt allocation to
existing corrections. Ordinary correction records remain unchanged. Downgrade
refuses retained link evidence; empty earlier cash-review replay temporarily
removes/restores this dependent schema. Legacy reset now protects this table;
the dedicated test fixture cleanup includes it.

Initial posting verification passed 5 tests / 147 assertions. Expanded focused
preview/posting verification passed 74 tests / 1240 assertions, exit 0, with zero
errors/failures/skips. Additional committed-state checks passed 4 / 72, covering
revocation, account scope changes, a newer count with an unchanged entry boundary,
and an independently committed exact retry against an older repeatable-read
snapshot. Development migration/schema/container checks passed. Expanded affected verification passed 327 tests / 3462 assertions, exit 0, with
zero errors/failures/skips, including new preview/posting/concurrency paths,
existing ordinary/historical payment corrections, cash reviews/request/approval,
account state/opening/reset protection and representative collection, expense,
transfer and shared-bank paths. The checkpoint is recorded in
/workspace/phase-2-status.md.

Dedicated test schema/mapping validation also passed after the migration replay
checks, confirming restoration of the dependent schema.

No full backend run: this is the second functional change of the user's 20-change
interval after 2.51: the counter is now 2/20 after affected checks passed. Last successful full
baseline remains 2.45 / 7e09aad. Logs/JUnit:
`/workspace/phase-2-logs/cash-linked-record-*`.
