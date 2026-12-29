# Increment 2.66 — company-local calendar filters for account entries

V3 account/history report periods: optional dateFrom/dateTo on account entries
use the effective company/agency timezone and the shared strict day parser.
Whole local days, next-midnight exclusive UTC, either bound optional. Client
timezone rejected. Response adds public calendar only when dates are supplied;
legacy unfiltered response retained. Full account evidence is reconciled before
filtering; shared-bank opening restrictions and agency scope remain enforced.
No new financial/history/audit writes or account balance change. The existing
amounts are movements, not rental income. Focused checks cover local midnight,
empty period, invalid/reversed/client-zone inputs, no writes and financial denial,
plus shared DST/leap/open-boundary parser tests. Container lint passed separately.

Continuous-work instruction persisted: continue until test failure or 20 changes;
notify the user before any full regression. Documentation-only saves do not count.

Verification: 10 focused/affected tests / 28 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/account-entry-calendar.*. No full backend run. Counter 15/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
