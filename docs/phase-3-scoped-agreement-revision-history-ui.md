#3.45 — Accepted-pending revisions and retained agreement history UI

Frontend710d9af8c3bd29746a34ae3899baa3ff0cd9f22a backup/frontend-3.45 verified.
See frontend docs/scoped-agreement-revision-history-ui.md. Dedicated revision mode,
selected scope/version/price and all native permissions; current customer fixed,
explicit reason, proposed changed vehicle/dates/places only. Separate POST, never
ordinary PUT of accepted terms. Whole-period car lookup after date change; empty
geometry proposal allowed for explicit review. Server retains immutable old accepted
price/calls, reopens review; the UI validates resulting version/price/geometry/reason
then reloads authoritative detail. New terms need fresh acceptance/customer approval.

Independent on-demand paginated history read; current/previous price IDs consistent
with server active reference. Fetch only a listed saved-price ID, verify scoped proof
before showing original amount/time/reason/date/timezone/places. Revisions show old
price and before/after vehicle/dates/places. Financial read does not imply revision
permission. No current vehicle-rate lookup or old snapshot rewrite. Context changes
cancel/erase; uncertainty requires reload; no silent reprice/call/confirm/payment.

80 distinct focused clean Chrome cases:66 core +27 final history/parent,13 overlap.
Evidence rental-revision-core-ui.xml/log/exit and rental-agreement-history-final-ui.xml/
log/exit; latter contains actual parent revision/reload integration and13 history
cases. Browser assertions0 means uncounted.36 native API revision/history cases213
assertions passed: rental-agreement-contract.xml/log/exit. No production PHP/schema
changes. Last production UI build3.43 passed; no new production build claimed.
No full backend regression/deploy/API restart/preview. Next3.46 scoped payment UI.
