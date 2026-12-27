# Phase 2 increment 2.47 — private expense attachments

Approved V3 destination 23 includes supporting expense attachments. This increment
adds scoped upload/list/download to registered expense records and actual linked
bank-fee expense records. An upload appends evidence; it does not create another
expense, alter a supplier balance or change any payment/account entry.

## API and authority

- `POST /api/expenses/{id}/attachments`: multipart `file`, `requestKey` and optional
  `reason` (an optional note, not another financial field). The frontend can keep
  the request key internal. No amount or financial version is requested.
- `GET /api/expenses/{id}/attachments?page=1&limit=20`: newest first, scoped count
  and pagination; bounded limit 100.
- `GET /api/expenses/{id}/attachments/{attachmentId}/download`: authorized file
  download; metadata never exposes a storage path or stored filename.

Financial-view permission plus `expense.attachment_view` is required for listing
and downloading. Uploading requires financial viewing plus the independent
`expense.attachment_upload`. Both new actions default to no roles under V3
168, including owners/accountants, until explicitly granted through platform
membership controls. Expense recording alone does not grant file access. Upload
without view authority does not grant later download rights. Current authority
and source ownership are rechecked under the established write locks.

A known scoped expense origin is required. Other-company/agency or nonexistent
expenses/documents remain hidden; owned legacy expenses without converted origin
need provenance review. Bank-fee attachments use the existing transfer-linked
expense without creating another cost. These origin checks do not require
rewriting/reconciling financial amounts just to access supporting evidence.

## File storage and retained records

Storage defaults to `var/private/expense-attachments` inside the backend, outside
`public`. `EXPENSE_ATTACHMENT_STORAGE` can point to an absolute persistent private
backend data directory. Test storage is isolated in `var/test-expense-attachments`.
Production release/backup configuration must preserve and include this directory
alongside the other private data; deploying a code release must not replace it.
This increment does not perform a deployment, configure production storage mounts,
add quota/80% notifications or move old V1 public files.

Detected MIME must be JPEG, PNG, WEBP or PDF; the initial technical limit matches
the existing customer-document workflow (10 MiB/file, 12 MiB request). Empty,
invalid, unsupported or oversized uploads are rejected before storing a file.
Stored extensions follow actual detected MIME, independent of the supplied name.
Random private filenames, 0600 files, non-public directory validation, realpath and
symlink/path checks are applied. Download checks retained size/MIME/digest against
the current file and returns an attachment disposition, no-store/nosniff headers
and authorization/workspace Vary. Digests are for integrity/retry matching and are
not returned in metadata. The original name is sanitized for display/download.

Metadata retains expense/company/agency/actor, optional note, original filename,
size/MIME/digest and time. Multiple documents append rather than replace old
ones. An exact key/name/content/note retry returns the original metadata without
another file, database row or audit, including after payment or expense archive.
Changed key reuse is rejected. New uploads to archived expenses are rejected;
previous authorized downloads/listing and exact retries remain available.

A transaction retains metadata and audit together; an audit/database failure
removes the newly stored uncommitted file. A process crash can still require
operator reconciliation of an orphan file; no automatic historical deletion is
introduced. Physical attachment deletion/replacement, legacy file migration and
sensitive deletion approval remain part of the broader storage/review work.

Migration 109 (`Version20261222190000`, 2 SQL) creates the immutable metadata table,
agency request-key uniqueness and restricted expense FK, refusing downgrade with
attachment records. Legacy setup/reset safeguards include the attachment table.

## Verification

Final focused verification passed 31 tests / 187 assertions, exit 0. Expanded
affected verification passed 107 tests / 545 assertions, exit 0, zero errors/
failures/skips. Coverage includes private PDF/image upload/download, permissions
and agency boundaries, current committed source/archive/grant changes overriding
an older snapshot, retries after payment/archive, optional notes, MIME/size/path/
symlink validation, altered/missing files, audit rollback cleanup, bank-fee records,
read-only metadata retention, and existing expenses/customer documents/setup.
The 501-expense supplier balance used ~27 SQL statements (limit below 80).
Dedicated test DB/schema/public PHP/private customer document preflights passed.
Development migration (2 SQL), mapping/schema validation and container lint passed.
Logs/JUnit: `/workspace/phase-2-logs/expense-attachment-*`. Initial iteration corrected
a missing required date/status in a legacy-expense fixture and a multipart test
that incorrectly expected an integer form value to remain numeric after HTTP
normalization. Unknown-field rejection was aligned to the expense API
(422) without storing any upload. Optional notes were retained as nullable metadata before any
production/development migration; only the dedicated test schema was adjusted.
No test expectation was weakened to permit a scope or upload-validation failure.

This is functional change 2/6 after full baseline 2.45 / 7e09aad (1628 tests /
10480 assertions). No full backend run here. Frontend integration, legacy expense
adoption/files, specialized sources, correction/refund flows, reports and broader
V3 storage/admin features remain pending. Canonical V3 and frontend are unchanged;
no remote push/PR/deployment or public file publication.
