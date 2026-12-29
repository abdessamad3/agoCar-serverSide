# Increment 2.69 — scoped transfer PDF and Excel XML exports

V3.92: GET /api/financial-accounts/transfers/export/{pdf|excel} exports every
matching transfer up to 100 rows, with independent list.export/financial view.
Existing calendar/tenant/agency/account evidence checks reused; unknown or page/
limit inputs rejected. Matching count checked before fetch; no truncation.

Uses existing dataForAgency: destination output never receives source fee amount
or source debit details. No totals are invented across internal transfers or
classified as rental revenue. Scope/time/calendar, counterpart IDs, transferred
amount, visible fee and complete reason included. Shared safe renderer provides
escaped PDF and literal Excel XML, full reasons outside table, no remote/PHP/JS,
private no-store attachments with scope Vary/nosniff. No report files or financial/
audit/receipt writes. Tests cover both formats, source/destination fee mask,
empty period, export/view denials, pagination rejection and no-write snapshots,
plus connected calendar and renderer cases. Container lint passed separately.

Verification: 4 focused/affected tests / 46 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/transfer-export.*. No full backend run. Counter 18/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
