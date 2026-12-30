# Increment 2.99 — bank-confirmed zero-obligation restatement

Approved V3 decisions 117/118 keep the bank authoritative after an actual early
payout while preserving old payments. A bank may confirm no remaining obligation;
that confirmation must not be represented by an invented extra cash payment.

Existing bank schedule preview/update accepts scheduleInput.bankConfirmedZero=true
as an explicit empty bank table: zero rows, zero obligation, no invented due date
or installment. Saving requires zeroObligationConfirmation with bankReference,
actual confirmedAt and confirmedZeroObligation=true. Ordinary zero-valued rows or
missing/false confirmations cannot bypass this workflow. An initial financing
record still requires positive obligations; a zero restatement requires prior
actual payout evidence and confirmation at/after those actual payment times.

The reviewed bank version preserves its bank reference, confirmation time and
payment checkpoint. Exact retries compare both bank rows and normalized confirmation;
changed/unreviewed bank references conflict even with an otherwise identical key.
The original positive table, original financing basis and actual cash payouts
remain untouched. Current remaining becomes zero, actual paid stays as recorded,
and financing remains open until separate explicit bank closure confirmation.
There is no loan-interest inference, operating expense, fake receipt or automatic
close. Existing bank-table authority, current scope, locks and atomic audit apply.

Common table evidence validates empty-zero mode, actual payout checkpoint and bank
confirmation on read/retry. History/detail expose the scoped confirmation reference
and time alongside the bank version. Positive ordinary schedules keep their
existing input shape; no new database migration or role default is introduced.

Verification: initial 12 tests / 83 assertions and final affected checks 20 / 175
passed, exit 0, zero errors/failures/skips; schema preflight and container lint
passed. Covers explicit empty zero table, actual payout/checkpoint requirement,
initial-positive financing restriction, future/earlier/false/absent confirmation,
forged review and changed-bank-reference retry, corrupt evidence, no cash writes,
subsequent separate closure with retained old payout retry, and ordinary bank
calendar/update/restatement/closure regressions. No full regression.
Evidence: /workspace/phase-2-logs/bank-zero-restatement-final.*.
