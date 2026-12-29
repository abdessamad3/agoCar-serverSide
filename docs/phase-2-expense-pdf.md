# Increment 2.65 — scoped expense-list PDF export

V3 decision 92: GET /api/expenses/export exports the same all-matching-row DTO
as the expense Excel XML endpoint. Financial view plus list.export are required;
explicit denials, employee delegation, vehicle filter permissions/masking and
original company/agency scope remain enforced. The workspace boundary registers
the new action as read-only. No permission defaults or listing changes.

Existing local-day, supplier/vehicle, category/status and literal-search filters,
reconciliation, original supplier snapshots, archived sources, retained VAT costs
and matching totals are reused. Page/limit and unsupported export filters remain
rejected. Existing 100-row synchronous export bound applies, also checked by the
renderer; larger reports fail 413 rather than truncate. No new financial,
history, audit, receipt-print write or saved report copy is created.

PDF identifies scope, UTC generation time, inclusive local dates/timezone, all
filters and matching row count. Table includes sources, IDs, UTC times, payment
state, amount/paid/outstanding/operating cost/recoverable VAT. Four exact matching
totals remain separate; no unsupported VAT total is invented. Full supplier names,
categories, due/archive data and descriptions flow in paragraphs outside table
cells, avoiding unsplittable long-description rows. It is not a payment receipt.

Escaped text, landscape A4, repeated table headings. Dompdf remote assets, PHP
and JavaScript disabled. Private no-store PDF attachment, scope Vary and nosniff.
No schema/frontend/canonical V3 changes. XLSX/large queued expense exports and
frontend integration remain pending.

Verification: 7 focused/affected tests, 115 assertions, exit 0, zero errors,
failures/skips. Covers real/empty PDFs, all-source DTO and matching filtered VAT
costs, source labels/descriptions, private headers, financial no-write snapshots,
independent grants/delegation, vehicle-filter denial, agency scope, invalid/
partial filters, inconsistent fee proof, escaped metadata, exact wide amounts,
long descriptions outside table cells and renderer count bound. Existing expense
Excel API cases also pass. Dedicated-test preflights/schema and container lint
passed. Evidence: /workspace/phase-2-logs/expense-pdf-* (logs, exits, JUnit).

No full backend regression: counter 14/20 after 2.65, next expected after 2.71;
last successful full baseline remains 2.45. Broader operational corrections,
remaining V3 scope and frontend integration remain pending.
