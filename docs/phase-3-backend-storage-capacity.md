# Increment 3.03 — backend storage capacity and exact80-percent warnings

Approved V3 section11 and platform destination7 need actual backend capacity,
separate from company file allowances. GET /api/platform/storage-usage reports
filesystem total/free/used bytes for the configured private customer, expense and
bank roots. Only fresh active ROLE_PLATFORM_ADMIN authority can read it; tenant
owners and stale revoked platform tokens cannot inspect server capacity.

Roots sharing one filesystem are grouped once, not added three times. Missing
new private folders are measured through their existing safe ancestor without
creating folders. Relative/public/non-directory/invalid capacity sources report
unavailability and require attention rather than claiming healthy zero usage.
Only logical categories and opaque volume IDs appear; private server paths,
filenames, company files and account data are absent. API responses are no-store.

StorageCapacityThreshold applies an exact80-percent comparison before rounding
presentation, including fractional boundaries and very large disks without
integer overflow. An unavailable category produces a diagnostic warning. These
are filesystem-capacity signals, including other data on that volume, not company
quota consumption, database-size accounting or uploaded-file inventory totals.

app:storage:usage offers the same read-only report as JSON for a local server
operator. It returns failure when capacity cannot be measured; a measured high-
usage warning is valid data rather than a failed probe. This step does not create
notification records, send messages, install a cron job, enforce quotas, delete
files or reserve storage. Persisted platform alert delivery is the next step;
company quotas/backup integration remain other approved work.

Verification:11 tests /42 assertions, exit0, zero errors/failures/skips; schema
preflight and container lint passed. Tests cover exact/rounded80-percent edges,
very large capacities, volume grouping, missing folders without creation, unsafe
locations, invalid samples, JSON operator command, platform-only/no-write API,
revoked role and arbitrary-path rejection. The initial API assertion compared
JSON's integer82 to82.0; corrected its numeric comparison, with no production
calculation change. A read-only native development-container run also succeeded
and reported about85.57-percent usage with the80-percent warning. That sample is
development-volume usage, not production/customer uploads. No full regression.
Evidence: storage-capacity-final.*, storage-capacity-native.log and lint log.
