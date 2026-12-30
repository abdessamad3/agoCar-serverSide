# Increment 2.92 — versioned bank schedule updates and history

Approved V3 decisions 117–119 require bank-supplied table replacements to keep
older schedules and actual payments separate. This step adds reviewed versioned
updates to the initial scoped financing record. Actual bank payments are still a
separate remaining implementation; these endpoints never post a cash movement.

POST /api/workspaces/vehicle-financing/{id}/schedule-preview accepts expectedVersion
and scheduleInput. POST .../{id}/schedule also requires reviewedSchedule, a stable
requestKey and reason. An updated table is appended, never edited in place.
The financing row is locked while checking the current version and committing
the version/audit together. A stale version conflicts instead of overwriting a
newer table. Retrying the identical accepted key returns its historical version,
even after another update; mismatched data or reason cannot reuse the key.

GET .../{id} returns the latest accepted schedule. GET .../{id}/schedule-history
returns bounded summaries (default 20, maximum 50 per page). GET
.../{id}/schedule-history/{version} returns the full historical bank rows.
All responses remain private/no-store and scoped to the original financing
company/agency. The original vehicle reference survives archival/transfer;
preview/update never reads the new agency's vehicle details.

Only current vehicle-view and financing.schedule_manage authority permits table
updates. Owner/accountant defaults and explicit manager/employee delegation are
unchanged; write authority and membership are rechecked before every retry.
Reads require vehicle viewing and schedule management or financial reporting.
Stored rows, totals and attribution are verified before being returned/reused.
A zero obligation cannot silently close financing; bank confirmation remains a
separate workflow. No early-payment allocation or amortization is inferred.

Migration Version20261230133222 adds a nullable request key and financing-scoped
unique index to immutable schedule versions. Original records remain compatible.
Downgrade refuses to remove recorded update retry keys. Only the disposable test
schema is migrated. Future actual-payment work must preserve paid portions and
update only remaining bank obligations, never reinterpret a bank adjustment as
cash or subtract the same payment twice.

Verification: 49 tests / 255 assertions passed, exit 0, zero failures/errors/skips;
dedicated test schema preflight and container lint passed. Covered immutable
history, stale-review rejection, historical idempotence, JSON map order, bounded
pagination, missing/corrupt versions, rollback, archive/transfer, explicit denial,
zero-closure rejection and downgrade protection. Initial permission test fixture
kept a stale ORM identity after direct SQL grant; cleared its identity map before
the first request, without changing production permission defaults. Evidence:
/workspace/phase-2-logs/bank-schedule-versioning-final.*. No full regression.
