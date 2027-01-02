# 3.77 — Explicit expense definition with optional known sources

Frontend412c2ef93b99a18a01ed6510db7f11db7e1fa4f5 backup/frontend-3.77 verified.
Real expense destination mounts a separate definition form under selected company/agency,
financial view and expense.record. No ownership/aggregate union, customer/rental/policy view
or vehicle access is inferred. Unlinked expense creation needs only the native write grants.
Explicit positive decimal amount/category, actual incurred local time converted to offset
UTC and confirmation are required. Description and due date are optional; nothing is prefilled.

Optional supplier picker includes only listed active scoped IDs and retains names/IDs rather
than private profile/bank data. Vehicle options reuse the existing scoped fleet reader with
no rental availability/date restriction and an explicit sold-vehicle option; no vehicle query
or linking without vehicle.view. Source pagination/change clears choices and confirmation.
Native server validates sources again. Shared expense validators preserve directory/detail
behavior; valid due dates allow native year9999 while list filter bounds remain at9998.

Freeze exact definition/UUID for uncertain retry. Submitted immutable fields must match a
complete scoped registered native expense before emitting a saved record. Native creation
retry may return later independent payment/TVA state; preserve it rather than fabricating an
unpaid/current-zero snapshot. No payment account, paid-total or TVA injection is sent. No cash,
payment or classification is initiated by creation. Parent waits for financial reads before
submission, locks navigation through unknown outcome, then refreshes native filtered totals.
A newly verified created ID stays readable even outside the current page/filter; no manual
arbitrary-ID access or local balance/cost arithmetic. Scope changes erase/cancel private work.

72 clean Chrome cases including real expense definition/current-list/known-ID integration;
18 native creation/source/time/strict-payload/idempotency/rollback cases65 assertions passed.
Evidence expense-definition-ui / ui-contract (.xml/.log/.exit). Browser assertions uncounted.
Production frontend build passed at3.77 with only existing legacy CSS/CommonJS warnings. No native/schema/full regression,
API restart or deployment. Next3.78 actual partial/full expense payments and retained history.
