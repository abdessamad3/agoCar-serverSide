# Increment 2.63 — cancellation-fee Excel XML export

V3 decision 92: GET /api/workspaces/cancellation-fees/export/excel returns a
native SpreadsheetML 2003 workbook with truthful .xml extension and Excel MIME.
Not XLSX/CSV. No external dependency added. Interactive opening in desktop Excel
or LibreOffice has not been verified; automated checks parse the native XML.

Reuses the same scoped all-event DTO and exact matching summaries as PDF,
requiring list.export and all six underlying view grants. Explicit denials and
employee delegation remain enforced. Read-only boundary action registered.
Calendar/explicit-offset/all-date modes match PDF and JSON. Partial pagination,
unsupported filters and client timezone overrides stay rejected.

Scope, generation time, MAD, period semantics and matching count identify the
workbook. Rows include recognition type/time and original source IDs, recognized
income and waived amounts. Summary distinguishes retained advances, approved
fees and waived differences. No new cash movement, financial/history/audit or
receipt-print write, saved copy or payment/refund receipt is created.

The proven literal-cell encoder is extracted as SpreadsheetXmlDocument and reused
by cash correction history without changing its report data or guards. Text stays
String (including formula-looking values), never formulas/links. XML escaping,
Unicode/control handling, 32767-character cell bound, two-decimal numeric amounts
and exact-text fallback beyond Excel's 15-digit precision are retained. Both
reports enforce 100 events/groups before encoding; fee report additionally checks
the matching count before fetching rows. Limits reject rather than truncate.
Private no-store attachment, scope Vary, nosniff. Schema, canonical V3 and frontend
unchanged. Large queued exports, XLSX and frontend integration remain pending.

Verification: 13 focused/affected tests, 217 assertions, exit 0, zero errors,
failures/skips. Covers native workbook parsing, complete event sets, matching
income/waiver totals, local and explicit-offset periods, empty export, seven
denials, employee delegation, agency isolation, invalid/partial filters, no-write
snapshots, literal metadata, wide values and resource limits. The existing cash
correction spreadsheet unit/API cases and connected fee PDF export also pass.
Dedicated-test preflights/schema and container lint passed. Evidence retained in
/workspace/phase-2-logs/fee-report-excel-* (logs, exits, JUnit).

No full backend regression: counter 12/20 after 2.63; next expected after 2.71,
last successful full baseline 2.45. Operational correction extensions, remaining
V3 scope and frontend integration remain pending.
