# Increment 2.67 — scoped account movement exports

V3.92: GET /api/financial-accounts/{id}/entries/export/{pdf|excel} exports all
matching agency movements with independent list.export plus financial view.
Underlying account/ledger reconciliation and shared-bank opening restrictions
are preserved; no full shared-bank balance is exposed. Existing local calendar
filters apply; partial pagination and unsupported inputs rejected. Max 100 rows
checked before fetch and render, 413 without truncation.

Context, period, signed amounts, kinds/times/actors and complete reasons retained.
Movements are not rental revenue. Generic ScopedTableDocument renders internally
scoped tables only: escaped PDF, remote/PHP/JS off, full details outside table;
Excel XML uses existing safe literal encoder. Private no-store attachments with
scope Vary/nosniff, no saved reports, financial/audit writes or receipt counts.
Tests cover both formats, empty period, permissions, agency scope, no writes,
calendar compatibility, literal/wide data, long details and count bound.
Container lint passed; desktop Excel opening unverified. Both PDF/Excel supplied
in this single functional increment. General/large queued reports remain pending.

Verification: 4 focused/affected tests / 43 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/account-entry-export.*. No full backend run. Counter 16/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
