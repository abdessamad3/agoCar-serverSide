# Increment 2.71 — scoped account directory exports

V3.92: GET /api/financial-accounts/export/{pdf|excel} exports every matching
agency account up to 100 rows, with independent export/financial view grants.
Existing status/kind/name filters and account evidence reconciliation reused;
pagination/unsupported inputs rejected. Ordinary account balances are exact
visible recorded balances, not rental income or total cash across all accounts.
Shared-bank channels keep their existing masking: no parent/global opening or
balance is returned, even when other accounts in the same export show balances.
No cross-company/agency scope expansion or invented combined total.

Context/time, filters, name/ID/type/state, shared flag and visible balance included.
Safe shared PDF/Excel XML renderer; private no-store attachments with scope Vary/
nosniff, no external resources/formulas. No report files, audit or financial writes.
Tests cover both formats, kind/status filters, empty selection, independent grant
denials, agency scope, no writes, shared-bank global balance masking and connected
account-entry/renderer paths. Container lint passed separately. Both formats form
one functional increment. Desktop Excel opening unverified; large/XLSX exports
and frontend integration remain pending. The user must be notified before any
full backend run; no full run is included in the focused evidence below.

Verification: 5 focused/affected tests / 63 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/account-directory-export.*. No full backend run. Counter 20/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
