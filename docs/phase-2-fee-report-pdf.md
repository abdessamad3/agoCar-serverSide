# Increment 2.62 — cancellation-fee report PDF

V3 decision 92: GET /api/workspaces/cancellation-fees/export returns a PDF of
all matching scoped fee-recognition events. Financial/rental/customer/vehicle/
pricing/policy viewing plus the independent list.export grant are required.
Owner denials apply; employees need all required viewing and export grants.
The workspace boundary explicitly registers the new action as read-only.

Reuses the report's original scoped event query and snapshot summary, preserving
recognition dates, exact decimal totals and original-agency attribution. Calendar
and explicit-offset period modes match JSON; no period means all dates. Export
rejects page/limit and unsupported filters rather than returning only a page.
Synchronous export is limited to 100 matching events, checked before row fetching
and again by the renderer; larger selections return 413 without truncation.

PDF identifies company/agency, UTC generation time, date-bound semantics, matching
event count, recognition type/time, source reservation/cancellation/decision,
client/vehicle IDs, recognized income and waived amounts. Totals distinguish
retained advances, approved differences and waived differences. Fee recognition
is separate from cash collection and rental revenue. It is not a payment or
refund receipt. The export creates no financial/history/audit/receipt-print write
and stores no report copy.

Text is HTML-escaped; Dompdf remote assets, PHP and JavaScript are disabled.
Landscape A4, repeated table headers, fixed small scalar rows. Private no-store
PDF attachment with scope Vary and nosniff headers. Schema, canonical V3 and
frontend unchanged. Excel and large queued fee exports remain pending.

Verification: 12 focused/affected tests, 273 assertions, exit 0, zero errors,
failures/skips. Covers real and empty PDFs, matching all-event/filtered DTOs,
local/instant bounds, scoped summaries, seven independent denials, employee
delegation, agency isolation, rejected partial/unsupported filters, escaped
metadata, exact wide totals, oversized renderer input and no-write snapshots.
Existing local-day, recognition/waiver and legacy-offset cases also passed.
Dedicated-test preflights/schema and container lint passed. Logs/exits/JUnit:
/workspace/phase-2-logs/fee-report-pdf-*.

No full backend regression: counter 11/20 after 2.62; next expected after 2.71,
last successful full baseline 2.45. Broader operational corrections, remaining
V3 scope and frontend integration remain pending.
