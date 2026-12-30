# Increment 2.96 — actual bank early payouts and bank-restatement checkpoints

Approved V3 decisions 117–119 require an actual early payout to be recorded once,
with its source cash/bank account, amount, time and independent permission. POST
/api/workspaces/vehicle-financing/{id}/early-payments requires the exact reviewed
proposal, request key, reason and confirmedActualPayment=true. Current membership,
vehicle viewing and explicit financing.payment_record authority are rechecked.
No role automatically obtains payout authority from table-management rights.

The financing and company-money locks serialize the fresh review and save.
Immutable VehicleBankPayment evidence links the original financing agency,
accepted schedule version, sequential payout and a single negative account entry.
Identical historical retries return the original result; stale proposals, changed
reason/data or reused keys conflict. There is no Paiement/customer receipt,
supplier expense, operating cost or automatic allocation to future bank rows.
Entry and proof/audit commit or roll back together. Archived/transferred vehicles
retain the original financing attribution; shared-bank funds stay globally checked
without exposing other-agency balances.

The live repayment state preserves total actual paid separately from the current
bank obligation. Each accepted bank-table restatement carries paymentCheckpoint:
all payouts that bank version already reflects. Only later payouts reduce its
remaining obligation. Example: pay 1000, bank confirms remaining 1500, then pay
500: total actual paid 1500, current remaining 1000. Saving the bank restatement
creates no new cash entry and never subtracts the first 1000 twice. A table review
from before a new payout becomes stale even if its schedule number is unchanged.
Original schedules and actual payments remain intact. A zero remaining amount
still awaits explicit bank-confirmed closure, not an inferred closed status.

VehicleBankScheduleEvidence now supplies common immutable-table checks without
ledger dependencies. VehicleBankPaymentEvidence reconstructs sequential payouts,
source bank versions/checkpoints, amount arithmetic, scope and account entries.
The account ledger validates the new vehicle_bank_payment kind and rejects missing,
corrupt or orphan proof. Account entries classify it independently of rental
revenue. Current financing detail/list include repayment state; historical schedule
details remain the original accepted rows.

Migration Version20261230135632 adds only immutable payout evidence, scoped request
and sequence uniqueness, a unique ledger link and RESTRICT foreign keys. It runs
only in the disposable test schema; downgrade refuses saved payouts. No production
migration or external bank integration. Actual bank documents, installment-specific
partial payments and explicit closure remain separate remaining work.

Verification: initial 10 tests / 99 assertions and final affected-module checks
103 tests / 676 assertions passed, exit 0, zero errors/failures/skips. Final suite
covers the full bank financing module/helpers plus selected existing account,
shared-bank and supplier-expense ledger regressions. It is not the whole backend
regression. Schema preflight and container lint passed. New coverage includes
once-only payouts, stale-proposal rejection, historical JSON-order retries,
restatement checkpoints, immutable old cash, full payout without implicit closure,
rollback, shared funds, archive/transfer, revocation, orphan/corrupt proof and
protected downgrade. Evidence: /workspace/phase-2-logs/bank-payment-execution-final.*.
