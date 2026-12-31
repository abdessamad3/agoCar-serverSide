#3.46 — Actual rental receipt entry and scoped receiving options UI

Frontend793de5462327b90d910f6fc8652ec672544fa0b4 backup/frontend-3.46 verified.
See frontend docs/scoped-rental-payments-ui.md. On-demand selected-agency payment
history with native relation/pricing and record-or-financial-view authority. Write
requires payment.record, confirmed/priced status and freshly matching history version.
Minimal receiving-options only, separately paginated; store ID/name/kind and discard
other properties. No account balance query/retention or bank connection.

Actual positive exact decimal string/decimal comma, actual past explicit-offset
receipt time from labelled device timezone, mandatory reason. Amounts are never
rounded or locally summed into an outstanding balance. No excess-credit consent in
this form. History distinguishes original/corrected gross receipt, effective rental
allocation and void status; historical remaining-after-receipt is not current due.

Frozen UUID/version/account/amount/time/reason/false-excess command; busy guard and
only explicit identical retry after uncertain responses, never a new payment command
from changed inputs.4xx/unexpected proof requires reload. Verify retained allocation,
amount, time, account, version and reason before fresh parent GET. No automatic
collection/retry/pickup, general balance authority or false claim of HTTP cancellation
undo. Native ledger/idempotency/permissions remain authoritative and unchanged.

51 distinct clean focused Chrome cases:50 core+35 final,34 overlap. Evidence external
rental-payments-core-ui.xml/log/exit and rental-payments-final-ui.xml/log/exit. Includes
actual parent receipt -> fresh rental version with no account balance grant. Browser
assertions0 means uncounted.34 narrowly selected native payment API cases345 assertions
passed: rental-payments-native-ui-contract.xml/log/exit (whole large financial test
class deliberately not rerun). No production PHP/schema changes or full regression.
Production frontend build3.46 is running; current-checkpoint tracks its result once
complete. Last completed production UI build3.43 passed. No deploy/API restart/preview.
Next3.47 financial account directory/opening UI; remaining credit/refund/correction/
receipt-print workflows follow, alongside broader V3 scope.
