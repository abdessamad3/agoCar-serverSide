# 3.87 — Current installment allocations and retained original bank rows

Known financing detail mounts an on-demand native installment projection. Selected-agency
vehicle viewing plus financial viewing OR schedule management OR financing.payment_record
matches native read authority. The parent financing source picker retains its own permissions;
no payout, account listing or broader source discovery is inferred by this read-only child.

Display native original bank amount, amount in the current revised table, cumulative assigned
payments and remaining row debt separately. Stable original version/sequence is available on
demand. Do not subtract old payments twice when a new bank table already lists only the
remaining amounts. Early payouts remain unallocated: native global outstanding may be zero
while a row still awaits a revised bank table. No row automatically becomes paid or a financing
closed because an early payout was recorded.

Validate the exact source/read-only wrapper, current repayment, native calendar/as-of day,
sequential current rows, unique stable origins, supported amounts/statuses and overdue proof.
Native zero bank rows remain distinct from settled paid rows. Retained original rows absent
from the current table keep their original amounts/dates and assigned payments, explicitly
historical with no invented present debt. Origins cannot be duplicated, moved into the future
or simultaneously current/historical. Drop private balances, policy and origin extras.

Native current table is bounded to600 rows; render in an accessible horizontally scrolling
region. Retained historical metadata is displayed20 rows at a time without a client monetary
sum or another network request. Explicit parent refresh alone loads the latest bank source;
reading history does not replace current header amounts. Pending definition disables actions
while preserving loaded metadata. Context/source/destruction cancels requests and clears data.
EN/FR/AR text checked. No browser-day overdue calculation or inferred allocation.

79 clean Chrome cases include actual nested projection/current refresh, definition and vehicle
regressions;9 native installment/origin/partial/revision/zero/unallocated/grant/corruption cases
138 assertions passed. Evidence bank-installment-status-ui / ui-contract (.xml/.log/.exit).
Production outcome and frontend SHA recorded below. No native/schema/full regression/deploy/
API restart. Next approved integration: explicit actual bank payouts with current native review,
source-account selection, independent permission, confirmation and identical uncertain retry.

Frontend 7a005428e2e662b01f3e9e68d4e260b65fc83369 backup/frontend-3.87 verified.
Final production build bank-installment-status-production-build passed (existing legacy
stylesheet/CommonJS warnings). No full regression, deploy or native API restart.
