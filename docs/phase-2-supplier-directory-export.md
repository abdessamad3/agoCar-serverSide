# Increment 2.70 — supplier directory exports

V3.92: GET /api/expenses/suppliers/export/{pdf|excel} exports the scoped supplier
directory with independent export/financial view permissions. Existing active/
archived/all status and name/phone search retained; no caller pagination or
unsupported filters. All matching rows up to 100; 413 rather than truncation.
Includes scoped context/time, selected filters, supplier name/ID, phone, email,
city, state and complete address. Does not manufacture a supplier balance or expose
banking details beyond the chosen directory fields. Normal listing unchanged.
Safe shared PDF/Excel XML renderer, no external resources/executable cells,
private no-store attachment with scope Vary/nosniff. No saved report or audit/
financial write. Tests cover both formats, contact/name filtering, empty archived
selection, independent denials, agency separation and no audit changes, plus
connected supplier-detail and renderer cases. Container lint passed separately.

Verification: 4 focused/affected tests / 50 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/supplier-directory-export.*. No full backend run. Counter 19/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
