#3.61 — Explicit pre-delivery unpaid cancellation UI

Frontend6756fcd73c5ca51a81d4b27193097abfe41b4018 backup/frontend-3.61 verified.
Actual rental-detail child requires selected agency, current draft version, all native
source/policy views, rental.cancel and quote access (update or financial view).
Confirmed cancellation independently requires rental.cancel_confirmed; company initiator
requires rental.cancel_company. Initiator starts blank, reason and confirmation required.

Pending unpaid request can cancel without financial-view or confirmed-cancellation
permission. Confirmed UI first requests native financial advisory preview; needs
financial view to inspect it. Ready exact zero recorded/reconciled cash, zero active
payment records/refund/retention and no reconciliation issues required for this route.
Paid/applied-credit/dependent operational cases remain on their dedicated workflows;
server independently rejects delivery, actual collections, stale/foreign sources and
pending earlier agreed fees. Calculated fees await separate authorized decision;
preview never refunds cash or posts fee debt. No client fee or balance calculation.

Native minimal expectedVersion/initiator/reason payload; no invented UUID field.
Freeze exact request for manual uncertain retry using retained native cancellation
proof. Verify source/next versions, reason/initiator, original status/posted agreement,
reviewed identifiers/fee and zero actual refund before fresh parent GET. Separately
decided later fee state may differ on replay without changing original cancellation.
4xx forces reload; malformed success stays uncertain; context/input erases/cancels.

36 clean Chrome cases (20 cancellation,16 real rental detail);63 native cancellation/
advisory/permission/version/operational/no-money cases428 assertions passed. Evidence
phase-2-logs/unpaid-cancellation-ui and unpaid-cancellation-ui-contract (.xml/.log/.exit).
Browser assertions uncounted. No PHP/schema/full regression/deploy/build. Last production
UI build3.58. Next3.62 reviewed paid cash-advance cancellation, keeping actual refunds
and applied-credit fee allocation separate and explicit.
