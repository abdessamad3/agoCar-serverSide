# Increment 2.64 — scoped expense-list Excel XML export

V3 decision 92: GET /api/expenses/export/excel exports all matching expense rows
and the listing's exact totals in native SpreadsheetML 2003 (.xml, not XLSX/CSV).
Independent list.export and report.financial_view are mandatory. Vehicle filters
still require vehicle.view and hidden vehicle IDs remain masked in output. Other
view rules, explicit denials and tenant/agency scope are unchanged. The workspace
boundary registers the new read-only action. No permission defaults change.

The existing listing reconciliation is reused inside its read transaction,
including original supplier names, historical vehicle attribution, archived
expenses, actual payments, bank-transfer fees and retained VAT cost. The same
supplier/vehicle/status/category/literal-search/local-day filters apply. Unsupported
filters, client timezone and page/limit are rejected for export. The normal JSON
listing and supplier-detail calls remain compatible. All matching rows and totals
are taken before pagination; synchronous export stops at 100 matching expenses
with 413, never silently truncates. Existing evidence is checked before rendering.

Workbook identifies company/agency, generation UTC, MAD, period/timezone, filters,
row count, source kind, expense/supplier/vehicle IDs, stored supplier name,
category/complete description, payment state, gross/paid/outstanding/operating
amounts, recoverable VAT, due date and archival flag. Summary uses the existing
four totals; no unsupported VAT total is invented. Amount and operating cost
remain separate. No new payment, financial/history/audit/receipt-print write or
saved report; workbook is not a payment receipt.

Shared SpreadsheetXmlDocument retains literal text (no formulas/links), XML
escaping, Unicode/control handling, 32767-character cell bound, numeric amounts
with two decimals and exact text beyond Excel precision. Private no-store Excel
attachment, scope Vary and nosniff. Native XML parsed automatically; interactive
Excel/LibreOffice opening not verified. No schema, frontend or canonical V3 edits.
PDF/XLSX/large queued expense exports and frontend integration remain pending.

Verification: 9 focused/affected tests, 132 assertions, exit 0, zero errors,
failures/skips. Covers native workbook/header parsing, all sources and matching
totals, calendar and literal-search filtering, retained VAT operating cost,
independent grants/delegation, hidden vehicle masks/filter denial, agency scope,
invalid/partial query rejection, inconsistent bank-fee proof, no-write snapshots,
literal text/wide values/resource bound and unchanged listing/supplier-detail paths.
An initial test incorrectly assumed the employee role lacks vehicle.view; fixed
the fixture to explicitly deny it, then verified both masking and filter denial.
Dedicated-test preflights/schema and container lint passed. Evidence retained in
/workspace/phase-2-logs/expense-excel-* (logs, exits, final JUnit).

No full backend regression: counter 13/20 after 2.64, next expected after 2.71;
last successful full baseline remains 2.45. Broader operational corrections,
remaining V3 scope and frontend still pending.
