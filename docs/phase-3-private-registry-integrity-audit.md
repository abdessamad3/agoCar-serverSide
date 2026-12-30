# Increment 3.17 — bounded platform-only private file registry integrity audit

GET /api/platform/companies/{companyId}/storage-registry-audit independently checks
native size, SHA-256 and MIME against registered file evidence. Missing, unsafe,
unreadable, mis-sized, changed-content and changed-MIME records are findings.
Only opaque record IDs/kinds and aggregate counts/bytes are returned, never file
names, digests, paths, document contents or financial details. A check does not
repair metadata, delete bytes, release quota or create audit/notification rows.

The endpoint requires a freshly active actual platform administrator. Tenant
owners cannot run it, even though they may see their company usage summary.
StorageUsageAccess now shares the existing unchanged company-usage permission and
platform-role rules between summary and integrity reads. Unknown query/body/path
inputs and out-of-range cursors/limits are rejected. Responses are private/no-store.

Pages default to20 records, maximum50, with ascending original-company IDs and
explicit throughId. Later uploads are excluded from that snapshot and flagged.
A last page does not falsely claim that its response covered the entire snapshot;
wholeSnapshotCoveredByThisResponse is true only for a single complete first page.
Callers must collect every page with the same throughId for a larger audit and
consider newerRecordsExcluded before a current-registry claim. These checks are
point-in-time file reads, not an atomic filesystem snapshot or a completed
backfill/all-upload audit. Empty registered scope does not mean no legacy files.

Verification:35 affected tests /198 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. Covers independent size/same-size-content/MIME/link/
missing detection, original-company isolation, read-only/private responses, stable
pagination while new files arrive, owner/revoked-platform denial, malformed/path/
unbounded inputs, empty scope and all existing company-usage authorization/native/
registry regression cases. No live file repair/deletion, production migration,
quota enforcement or full backend regression.
Evidence: /workspace/phase-2-logs/private-registry-integrity-audit.*.
