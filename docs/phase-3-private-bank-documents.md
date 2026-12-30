# Increment 3.01 — private bank financing documents

Approved V3 decision117 allows bank tables, payout receipts and closure evidence
as optional documents. POST/GET /api/workspaces/vehicle-financing/{id}/documents
upload/list files; GET .../documents/{documentId}/download streams an authorized
file. A document targets the financing, an immutable schedule version, an actual
payment or the bank closure. Each optional event FK is RESTRICT and must belong
to the selected original financing scope. Other-loan/agency targets cannot attach.

Independent financing.document_view and financing.document_upload permissions
have no implicit role grants, including owners. Platform administration controls
them; vehicle viewing and current workspace membership remain required. A narrowly
delegated document user needs no unrelated global financial-report rights. Fresh
write authority, original company/agency identifiers and parent locks protect
uploads/retries. Archived/transferred vehicles and closed financing can retain
and receive bank evidence without changing financial or vehicle state.

Binary bytes stay under backend var/private/bank-documents by default, configurable
through BANK_DOCUMENT_STORAGE, outside the public web root. The DB stores metadata,
content digest and attribution, not binary content. Random server filenames, 0600
file mode, protected paths, safe download names, server MIME/size/digest checks,
attachment disposition, private/no-store/nosniff and authorization/scope Vary apply.
Only JPG/PNG/WEBP/PDF, maximum10MB, are accepted. Public/relative storage and public
symlink roots are rejected; missing, changed or symlinked files are never streamed.
Public static file URLs are not created or returned.

Scoped request keys compare target, original name, content digest/size/MIME and
note. Identical retry retains one file/metadata/audit, with existing file integrity
verified; conflicting reuse cannot add another file. Failure of DB/audit save
rolls back metadata and removes the new uncommitted file. No payment, cash entry,
expense, bank-table revision or closure is created by uploading documents. Listing
has bounded pagination and optional exact-target filtering without private paths
or content digests. Current workspace authorization also protects downloads.

Migration Version20261230173116 adds only immutable bank document metadata and
scoped event links/uniqueness. It runs only in the disposable test schema; downgrade
refuses saved attribution. Existing customer/expense storage is unchanged. Quota/
80-percent notification and file-backup integration remain separate approved work;
Git backup covers tracked code, not private uploaded bytes.

Verification: final26 tests /215 assertions, exit0, zero errors/failures/skips;
schema preflight and container lint passed. Initial4 /61 overlaps final tests.
Coverage includes private upload/list/download, unchanged money/history, exact/
changed retries, schedule/payment/closure targets, cross-loan/agency isolation,
archive/transfer, independent owner grants/denials, inactive membership, invalid/
oversized MIME, safe names, content tampering/missing/symlink handling, rollback
cleanup, unsafe storage paths and protected downgrade, plus permission and selected
existing partial-bank-update/closure checks. No full regression or production
migration. Evidence: /workspace/phase-2-logs/bank-documents-final.*.
