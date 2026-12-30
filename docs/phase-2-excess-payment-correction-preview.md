# Increment 2.83 — review excess-backed receipt corrections before execution

POST /api/reservation/{id}/payments/{receiptId}/corrections/excess-preview reviews
an original positive receipt whose excess became customer credit. It requires
current payment.correct plus financial/source viewing, current rental and credit
versions, original agreement/receipt/credit backing and current account ledger.
Authority is refreshed under locks, including revocation with an existing JWT.

The preview separates actual received money, original rental allocation, proposed
rental allocation/debt, credit capacity/availability and real account difference.
For 700 received / 600 principal / 100 credit, correcting to 650 proposes unchanged
600 principal and 50 credit. Correcting below principal shows the separate rental
debt effect; increasing the receipt shows additional proposed retained credit.
Existing used/refunded credit (including cancellation-fee consumption) is protected:
insufficient proposed capacity yields an explicit shortfall and null availability.
Independent payouts, account limits/archive, rental archive and approved counted
cash identify additional review requirements. No cash, debt, credit, audit, source
record or version is changed. Execution is always unavailable in this advisory
increment; ordinary correction guards for excess receipts remain intact.

Delivered/returned/cancelled sources and dependent rental refunds still require
their dedicated operational/financial workflows. No new schema or deployment.
The preview is an internal API for the existing review/confirm interaction, not
a new screen or a requirement for separate customer consent to correct an error.

Verification: 12 tests / 269 assertions passed, exit 0, zero errors/failures/skips,
dedicated-test schema and container lint pass. Initial approved-cash-link fixture
lacked owner decision authority; corrected the fixture to use a company owner.
Actual authority guards were preserved. Earlier archive/transfer tests were also
strengthened to move the actual target rental vehicle, and both pass.
Logs/XML: /workspace/phase-2-logs/excess-payment-correction-preview*.
Full regression remains cancelled; last completed full baseline is still 2.45.

Next: immutable dedicated execution proof and versioned credit capacity adjustment
for supported excess corrections, with ledger/credit/rental histories kept coherent.
Preserve existing guards until complete proof and affected-path tests pass.
Continue without a count-based or repaired-failure pause.
