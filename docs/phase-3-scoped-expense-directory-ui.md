# 3.74 — Selected-agency expenses, native filtered totals and known detail

Frontend0142485690b924e490ab371455c00084a5c87a34 backup/frontend-3.74 verified.
Actual workspace navigation exposes expenses alongside financial accounts, under the same
selected-agency financial-read grant. Choosing expenses does not instantiate accounts or
request legacy expense endpoints. Operational/account navigation and company changes cancel
private expense work and reset the financial destination; aggregate grants are not combined.

Initial list includes every native status/date. Explicit search, exact category, payment
status and calendar-day filters apply on submit; pagination retains applied criteria despite
unsubmitted edits. Validate native response filters and display server timezone. Calendar
strings stay unchanged so native local-day/DST boundaries apply. Invalid dates/ranges fail
before requests. Totals include all filtered pages and remain exact strings, including large
aggregates; no browser sum or supplier/customer debt netting is performed.

Show gross, actually paid, outstanding supplier liability and native operating cost separately.
Read registered expenses and original transfer bank-fee expenses without inventing provenance,
versions or payments. Known listed-ID detail may show a fresher payment/version and exposes
native recoverable VAT separately from outstanding supplier debt. Source/agency/company,
amount/time/status/metadata validation and field whitelisting reject incomplete/foreign data.
Vehicle references are independently masked without vehicle.view. Unknown/reconciliation
failures remain absent instead of becoming empty zero financial results. No creation,
payment, VAT classification, export or supplier mutation is inferred from viewing.

45 clean Chrome cases including real navigation and shell;25 native source/filter/calendar/
DST/permission/archival/cost/reconciliation cases293 assertions passed. Evidence
expense-directory-ui / ui-contract (.xml/.log/.exit). No native/schema/full regression/build/
deploy/API restart. Last production frontend build3.72. Next3.75 scoped supplier directory
and explicit supplier creation, preserving its independent profile-management grant.
