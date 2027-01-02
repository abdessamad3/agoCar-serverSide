# 3.82 — Supplier-specific actual expenses and native all-page liabilities

Frontend 12152fe9b7c9caea101ed9a9b5fc6e84db216470 backup/frontend-3.82 verified.
Listed supplier detail mounts on-demand expense/debt review under selected-agency financial
viewing. No ownership, profile-management or aggregate permissions substitute. Default all
payment states and no date restriction; explicit literal search/category/payment status/local
calendar dates map to native supplier endpoint. Applied filters remain stable across pages.

Validate owned supplier profile identity, matching filters/timezone, scoped registered-expense
rows and exact supplier relation, pagination and native all-page totals. Drop unrelated private
bank metadata and independently hide vehicle IDs. Original invoice supplier names and amounts
remain historical; archived suppliers/expenses retain actual payments and outstanding debts.
Gross, paid, outstanding and operating cost remain separate native totals, never browser sums.

Selecting only a loaded known expense navigates through actual supplier and expense components
to fresh native detail, even outside the current main expense page. It records no payment or
new expense. Pending root financial commands disable selection; temporary locks preserve loaded
supplier balances and creation drafts. Supplier profile/state pending work disables its debt
reader. Source/context/destruction cancels requests and clears private data.

79 clean Chrome cases include actual nested supplier selection, root detail refresh and pending
command protection;50 native expense/supplier/source/grant/payment/archive/rollback/performance
cases250 assertions passed. Native filter contract also verified unchanged in3.81. Evidence
supplier-expenses-ui / ui-contract (.xml/.log/.exit). No native/schema/full regression/build/
deploy/API restart. Last final production build3.81. Next3.83 per-vehicle bank financing
summary/current-table reading with native independent authority and original bank scope.
