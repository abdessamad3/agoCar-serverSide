# 3.81 — Filtered native expense and supplier document exports

Expense and supplier directories mount a shared scoped export component. Financial viewing
and list.export are both required in the selected agency; ownership, supplier management,
expense/payment recording or aggregate agency grants do not substitute. Nothing downloads
in the background. Native PDF and Excel XML routes include all matching rows (maximum100),
not a client-side merge of paginated rows or recalculated cost/debt totals.

Export is available only after a valid list load and when the visible filter draft matches
its applied snapshot. Expense payment status, category, literal search and calendar dates
map to the native parameters; supplier status/search use their independent route. Omit page,
limit, native internal filter names and financial amounts. Pending financial actions disable
exports. Changed applied filters or scope cancel old private requests and revoke old URLs.

Validate bounded nonempty Blob response plus exact native header and Blob MIME, use fixed
safe filenames (.pdf or native Excel .xml), authenticate company/agency headers and revoke
URLs after30 seconds or destruction/context change. Unexpected HTML, empty/oversized files,
unsupported filters/formats and foreign contexts cannot create downloads. Native413 asks
for narrower filters. Refusal never triggers an automatic retry or a financial write.

Focused UI evidence: expense-supplier-exports-ui. Native report/filter/scope/grant/document
contracts: expense-supplier-exports-ui-contract (36 cases471 assertions). Initial browser
cohort found five error-response test fixtures used JSON for Blob requests; changed those
fixtures to null error bodies and reran affected cohort. Initial failed evidence retained as
expense-supplier-exports-initial-ui. Final browser/build result and frontend SHA recorded below.
No native/schema/full regression/deploy/API restart. Next3.82 supplier-specific expense/debt
review and navigation to known actual expense detail, retaining archived and old snapshots.

Frontend 7a2f98eedb111360a19642b02068a4be6d111f4c backup/frontend-3.81 verified.
Final82 clean Chrome cases passed; production build financial-exports-production-build
passed (existing legacy vehicle stylesheet/CommonJS warnings). This final source build
also covers3.80 per-type attachment limit changes.
