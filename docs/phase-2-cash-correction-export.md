# Increment 2.58 — scoped cash correction PDF export

V3 decision 92 permits bulk PDF/Excel export only with the separate export grant
and the underlying viewing permissions. This increment implements PDF for the
existing correction history: `GET .../cash-settlements/corrections/export`.

Current `report.financial_view` plus `list.export` are required in the selected
company/agency. Explicit denials apply to owners; employees need delegation. The
same complete account/ledger/correction proof is reconciled before filtering or
rendering. Foreign/missing accounts, bank channels and corrupt proof stay guarded.
No default grant, schema or money-write change is introduced.

Export uses every matching group, with the history's effect/settlement/actor/literal
reason filters and exact signed totals. Page/limit parameters are rejected to
avoid silently exporting only a page. This synchronous renderer accepts at most
100 groups; larger selections return 413 requesting narrower filters. Large queued
exports and Excel remain pending, not silently truncated or presented as complete.

The PDF identifies the scoped company/agency/account, UTC generation time, filters,
actors, group IDs, signed amounts and totals. Full reasons flow outside table cells
to avoid unsplittable long rows. It clearly distinguishes book corrections from
payment/refund receipts. No saved PDF copy, receipt-print count, payment or audit
write is created. Responses use attachment/PDF type, private no-store, scope Vary
headers and nosniff. All text is escaped; remote assets, embedded PHP and JavaScript
are disabled in Dompdf.

Verification: initial 6 tests / 111 assertions; final focused/selected connected
9 / 166, exit 0, zero errors/failures/skips. Covers real and empty PDF responses,
no-write snapshots, independent permissions/employee delegation, all matching rows,
filtered totals, HTML escaping, long-reason layout, resource bounds, scoped/corrupt
sources and unchanged JSON history behavior. Dedicated-test preflights/schema and
container lint passed. No full backend run; counter 7/20, next expected after 2.71,
last successful full baseline 2.45. Logs/JUnit: `/workspace/phase-2-logs/cash-history-pdf-*`.
Frontend integration and broader financial exports remain pending.
