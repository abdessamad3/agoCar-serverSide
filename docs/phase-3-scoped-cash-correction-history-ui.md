#3.55 — Linked cash correction history and private exports

Frontend52f36be82fd4a1dd0737133b4a2c315058f83e10 backup/frontend-3.55 verified.
On-demand selected ordinary cash history, including archived accounts, requires native
financial view without granting correction or settlement authority. Calendar dates,
effect and reason filters reset pagination; all-filtered totals come from server,
including exact wide strings, never from a page sum. Original settlement, receipt
before/after values, linked correction groups and remaining adjustment remain distinct.
Related-zero, reversal and explicitly retained settlement effects are shown separately.
No financial writes, actual customer refund or automatic corrective action.

PDF/Excel XML require separate list.export, applied filters, native private requests,
matching MIME, bounded bytes and fixed safe filenames. Exports omit pagination and
handle server limits without truncation. Context/input/destruction clear private rows,
requests and temporary URLs. Actual statement child integration verified.

68 clean Chrome cases:21 correction history,20 statement,27 directory;28 native
history/filter/calendar/private export/document cases490 assertions passed. Evidence
phase-2-logs/cash-correction-history-ui and cash-correction-history-ui-contract
(.xml/.log/.exit). Browser assertions uncounted. No PHP/schema changes/full regression.

Production UI milestone build of3.54 passed (cash-settlement-production-build.log/exit0),
existing legacy vehicle CSS budget/CommonJS warnings. This build precedes3.55 source;
no new production build claimed for3.55. No deploy/API restart/preview opened.
Next3.56 selected receipt correction history/export, supporting exact receipt review
before independent correction execution/linked settlement workflows.
