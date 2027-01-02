# 3.83 — Per-vehicle bank financing and current bank-supplied table

Actual vehicle detail mounts an on-demand bank financing directory filtered by the known
vehicle. Native source authority requires vehicle.view plus report.financial_view OR an
explicit financing.schedule_manage grant. Ownership, payment recording and aggregate unions
do not substitute; a delegated schedule manager may read without gaining payouts. No bank
connection, invented interest calculation, schedule write, financial account read or payment.

Validate company/agency/vehicle IDs, bank identity, immutable source metadata and optional
original declared purchase/down-payment/financed basis. Native table total, actual recorded
payments and outstanding obligation are independent values. Do not subtract all historical
payments from a newer bank table or infer its purchase principal/interest. Whitelist visible
fields and drop unrelated global balances, account IDs or storage metadata. Pagination keeps
the exact vehicle filter; original recorded registration/scope remains historical.

Only listed financing opens fresh native current detail, allowing a newer legitimate table
version. Validate table ownership/version/currency, bounded regular/manual/confirmed-zero
shape, each supplied date/sequence/amount and integer total integrity. Display exact bank
rows including a different final installment, without deriving payment allocation. Native
zero outstanding or a zero-obligation table does not imply bank closure: show closure only
with explicit native bank reference/time/evidence. Pending bank-table-update status stays
separate. Accessible horizontal table scroll handles small screens. Parent vehicle editing/
upload temporarily disables interactions while retaining a loaded read; context/source/
destruction cancels requests and clears private financing data.

Evidence vehicle-bank-financing-ui / ui-contract. Native focused financing list/source/read/
corruption/grant contracts:8 cases81 assertions passed. Final Chrome outcome and frontendSHA
recorded below. No native/schema/full regression/build/deploy/API restart. Last production
build3.81; next3.84 bank table version history and historical exact rows, independently of
current repayment state.

Frontend eee46563c8d4ecbb0034c09833e6c5872630edd9 backup/frontend-3.83 verified.
42 clean Chrome cases passed, including actual vehicle detail integration and exact native
rows/permissions/closure boundaries. Production build remains3.81; bank history milestone next.
