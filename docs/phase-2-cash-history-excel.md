# Increment 2.60 — Excel-compatible cash correction history

GET /api/financial-accounts/{id}/cash-settlements/corrections/export/excel
returns native SpreadsheetML 2003 (Excel XML), with the truthful .xml extension
and application/vnd.ms-excel content type. It is not an XLSX/CSV file and adds
no external spreadsheet dependency. Interactive Excel/LibreOffice opening has
not been verified in this environment; automated checks parse the native XML.

Uses the same reconciled all-matching-row history as PDF, with both financial
view and list.export, tenant/account restrictions, server-selected calendar and
all existing filters. Page/limit remain rejected. The new action is explicitly
registered as read-only in the workspace boundary. No permission defaults change.

The workbook identifies company/agency/account, UTC generation time, MAD,
local date bounds/timezone, filters and matching group count. Rows include
IDs, UTC time, actor, settlement effect, signed amounts and complete reasons;
matching totals are included. Text cells are explicitly String, without formulas,
links or external assets, including values beginning =,+,-,@. Amounts are numeric
with two decimal places when within Excel's 15-digit precision; wider amounts
are exact text. XML escaping preserves Unicode/text; forbidden XML controls are
removed. A 100-group or 32767-character cell limit rejects the entire export
with 413 instead of truncating it. Large queued exports remain pending.

Private no-store, authorization/company/agency Vary, nosniff, numeric attachment
filename. No saved workbook, audit, receipt-print, money or historical data write.
It is a corrections report, not a payment/refund receipt. Frontend unchanged.

V3 decision 92 supplies the approved export scope. Final verification: 9 focused/
connected tests, 143 assertions, plus 2 affected boundary checks, 8 assertions;
all exit 0 with zero errors/failures/skips. The first focused attempt exposed the
missing read-only boundary registration; corrected before final checks. Dedicated
test-database preflights/schema and final container lint passed. Evidence retained
in /workspace/phase-2-logs/cash-history-excel-* (logs, exits, JUnit).

No schema, canonical V3 or frontend changes. No full backend regression: counter
9/20 after 2.60, next expected after 2.71; last successful full baseline is 2.45.
Wider operational correction flows, V3 reports/exports and frontend remain pending.
