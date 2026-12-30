# Increment 2.97 — bounded financing payout history and detail

Approved V3 financing history now has GET
/api/workspaces/vehicle-financing/{id}/payments and GET .../payments/{paymentId}.
The list defaults to 20 items, maximum 50, newest payment sequence first. Detail
requires both the financing and payment identity; an identifier from another loan
cannot cross that boundary, including within the same agency.

Current selected-agency membership and vehicle viewing remain mandatory. Existing
financial-report or bank-table management authority can read without obtaining
payout rights. An explicitly delegated payout user can review this specific
financing's history without global financial-report access. No new role defaults
or broad shared-bank visibility are introduced. Original company/agency attribution
survives vehicle archive or transfer.

Historical events distinguish recordedCashMovement and
awaitingBankScheduleUpdateAtPayment from currentRepayment. Thus an old payment
keeps its original remaining obligation while a later bank restatement shows the
current bank obligation separately. Restricted account balances and raw reviewed
proposals never appear in history/detail. Top-level read-only responses mark no
new payment or cash movement and remain private/no-store.

History/detail use a database snapshot for consistent pagination, immutable events
and current repayment state. Payment/schedule evidence is checked before display;
corruption conflicts rather than silently publishing an unreliable balance.
No schema migration, account write, audit event or full regression is introduced.

Verification: initial 6 tests / 102 assertions, then final 7 / 114 passed, exit 0,
zero errors/failures/skips; schema preflight and container lint passed. Final
coverage includes bounded history, historical versus current bank obligations,
read/write grant separation, narrow employee access, archive/transfer, foreign
agency and same-agency cross-loan detail isolation, corruption and no writes,
plus the existing payout/restatement scenarios. The final run follows snapshot
wrapping and additional cross-loan isolation coverage. No full regression.
Evidence: /workspace/phase-2-logs/bank-payment-history-final.*.
