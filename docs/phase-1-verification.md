# Phase 1 verification

Local PHP 8.3.38 / MariaDB 10.11 verification completed:

| Check | Result |
|---|---|
| Fresh migration replay | 73 migrations, 395 SQL statements |
| Doctrine mappings | Valid |
| Database schema | In sync |
| Backend PHPUnit | 224 tests / 409 assertions, exit 0 |
| Included reset-guard cases | 11 passed |
| Independent dev DB migration | All 73 passed |
| Direct public API | HTTP 200 |
| Same API through Angular proxy | HTTP 200, matching JSON |
| Anonymous protected route | Rejected, HTTP 403 |
| Angular app browser rendering | Login route rendered |
| Frontend tests / types / production build | 55 passed / passed / passed |

The final test run began from a recreated disposable test database. Old migration
files were neither edited nor skipped. `Version20261219000001` aligns missing
schema metadata/constraints without deleting legacy contract data. Legacy contract
extension history is mapped read-only, its original table is retained, and the
old conditions reference is preserved.

The new migration rejects orphan ownership references before applying DDL and is
forward-only. An existing real database needs a reviewed backup/restore plan and
orphan review before deployment; no live migration has been performed here.

This validates the development/test foundation, not V3 tenant isolation or market
readiness. Stage 2 implements those new company/agency/membership boundaries.
GitHub workflow files are present but no remote CI run is claimed.
