# Increment 3.19 — reviewed idempotent private-file registry backfill

POST /api/platform/companies/{companyId}/storage-registry-backfill records one
existing private customer/expense/bank reference after a current preview fingerprint,
explicit reviewed confirmation, request key and reason. A customer reference with
only current parent attribution also requires acceptCurrentAttribution=true.
StoredPrivateFile.origin distinguishes new uploads, saved-document-scope backfill
and reviewed current customer attribution. The latter remains explicitly uncertain;
it never becomes claimed historical ownership or an inferred original uploader.
The recording actor is the administrator who performed the import.

The native file, parent document and financial records are preserved. Registration,
immutable execution/file-evidence snapshot and activity log commit together; an
audit failure rolls back all new database evidence. Current source/agency/parent,
recorded namespace ownership and native content are revalidated under the same
source-before-global-upload-policy lock order as document uploads. Existing bytes
can be registered after the new-upload limit was lowered; no new upload occurs.

The active actual platform role is checked again under a current user lock. Missing
execution-key reads follow the upload-policy mutex, avoiding a pre-mutex missing-key
gap-lock cycle. Current locked candidate reads override earlier repeatable-read
snapshots. A committed retry loads fresh immutable registry evidence by identifier,
without depending on an invisible lazy-loaded row from an older snapshot. JSON object
key order does not change request identity; scalar types/content remain strict.
Changed request content, source, namespace ownership or bytes require fresh review.

Exact retries return the saved historical execution without re-registering or
rewriting file evidence, even if the current file later disappears. Current file
health belongs to the separate integrity audit. Stored evidence is compared against
the saved private snapshot before replay. Responses/activity DTOs omit stored names,
raw file digests and contents. POST is platform-only; tenant owners cannot import.

Company usage now labels the ledger as recorded_company_all_agencies and separates
currentAttributionRecords from originalScopeRecords. Their byte subtotal remains
separate from native reference sizes. New native uploads retain origin=upload.
Migration Version20261230224304 preserves provenance and execution history with
protected downgrade; only the dedicated test database was migrated.

Verification:31 affected tests /211 assertions passed, then4 focused current-state/
JSON-retry checks /19 assertions passed (one overlaps), for34 distinct cases. All
final checks exit0, no errors/failures/skips; schema/container lint passed. Covers
reviewed customer uncertainty, bank/expense imports, retry/no double allocation,
changed source/content, lowered upload limits, privilege/input denial, audit rollback,
downgrade protection, existing upload registry/card archive paths and two-connection
old-snapshot registration/retry/revocation cases. An added test initially referenced
the guard's wrong namespace; corrected the fixture and reran all four successfully.
No production migration, live file import, quota activation or full regression.
Evidence: /workspace/phase-2-logs/private-backfill-execution.* and
private-backfill-current-state-final.*.

Coverage is these three private categories only. Legacy/public/global/embedded
sources and unresolved ownership still require their own migration/provenance.
This does not complete quotas/plans, HEIC/display renditions or remote backups.
