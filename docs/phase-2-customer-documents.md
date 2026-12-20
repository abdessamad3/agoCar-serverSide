# Phase 2.5 — private customer documents

Historical scope of 2.5; [increment 2.6](phase-2-operational-reads.md) subsequently
converts the basic fleet/reservation read actions. Other pending work remains pending.

Customer document listing, upload, download and archival now enforce the selected
company and agency. Each action has a separate permission: document_view and
document_upload default to owner/manager/rental employee; document_archive defaults
to owner/manager. Accountants/mechanics need explicit grants. General customer
viewing or financial-report permission does not grant access to identity files.
Explicit denials and live membership revocation apply to every request, including
requests using an already-known document URL and an existing JWT.

## Storage and URLs

The default directory is **backend `var/private/client-documents`**, outside
`public/`. Set `CUSTOMER_DOCUMENT_STORAGE` to an absolute private persistent path
when deploying. This stays on the application's backend host and domain; there
is no external storage service or bank integration. Existing project file names
are retained in the database; no database schema migration is needed here.

New scoped uploads have server-generated names, verified content MIME types,
10 MB file limits and a single allowed document type. Only JPEG/PNG/WEBP/PDF are
accepted. Body fields cannot choose the owner, file path or storage key. The
original display name is sanitized; download extensions/types come from the
actual MIME type. Storage rejects public-root configurations, traversal names,
symlink files and paths escaping its private root. Files are written with mode
0600; newly created storage directories use 0700.

URLs are `GET /api/client/{id}/documents/{docId}/download`, authenticated through
the normal API. Workspace requests require X-Company-ID and X-Agency-ID. Neither
foreign/sibling-agency clients, mismatched customer/document pairs, archived
records nor missing files can be downloaded. Downloads are attachments with
`nosniff`, `private, no-store` and authorization/context Vary headers. The API
returns no physical path or stored filename. Frontend integration must fetch the
binary with authorization/context headers, then use a browser blob for previews
or downloads; putting these URLs directly in a public img tag is insufficient.

The unused Vich Symfony Form integration is disabled: this API does not install
or use Symfony Form. This resolves a development container-lint failure without
adding an unused dependency. The Vich customer mapping also points to the private directory and disables
physical deletion on removal/update. Legacy customer document responses now use
the authenticated download URL; their uploads use the same private storage and
legacy deletion archives metadata rather than deleting the file. Other V1 upload
categories remain pending; this increment does not secure every project file.

## Retention and failure behavior

Replacing CIN/passport/licence archives the previous current record and retains
its private file. Other document uploads accumulate normally. DELETE archives the
document; it does not physically erase it. Archived files remain unavailable
through the normal endpoint. An authorized archive/history viewer is a future
feature; retention alone does not grant access to archived files.

Scoped changes, replacements and their activity history are one DB transaction.
Uploads are reauthorized under the account/agency/customer lock order before
writing. On a normal transaction/audit failure, records roll back and the new
file is removed; previous files remain. A host/process crash can still leave an
unreferenced private file because filesystem and database commits are not a
single atomic storage system. Reconciliation, storage quotas/80% notices and
backup/retention automation remain later-stage work.

## Deployment boundary

No files were present in the local old public customer directory. No production
file relocation or server configuration change was performed.

For an installation with existing files, first restrict the old static URL at the
web server, back up database + files, then relocate existing files out of
`public/uploads/client-documents` into the configured private directory, preserving
stored basenames and verifying contents. Do not overwrite a conflicting existing
file or delete historical data. A Symfony route alone cannot protect old files
because Nginx/Apache serves static files before PHP. For example, inside the Nginx
server configuration:

```nginx
location ^~ /uploads/client-documents/ { return 404; }
```

For Apache, add the equivalent deny rule to the active virtual host. No public
alias or static location may expose the private directory. Run
`php scripts/check-private-customer-documents.php` before release: it refuses a
public customer directory containing files or symlinks. The same preflight now
runs in the local/CI test script; it is a guard, not an automatic migration tool.

Set PHP `upload_max_filesize=10M`, `post_max_size=12M`, and the upstream request
limit consistently (for example Nginx `client_max_body_size 12m`). The development
API and test runner use those PHP limits. Oversized PHP upload errors return 413.

Use a shared persistent backend directory/volume across releases; never replace
or wipe it when uploading a new application version. Include it with the database
in backups. The code's default var path is not, by itself, a backup or a guarantee
that a deployment tool preserves runtime data. Test files are isolated under
`var/test-customer-documents` and guarded DB fixtures clear their metadata.

This is intermediate Phase 2 work. The frontend, broader protected uploads,
archive/history UI, entitlements, security flows and remaining operational APIs
must be completed before enabling production workspace cutover.

## Verified result

The document-focused suite passed **16 tests / 77 assertions**. After disabling
the unused form integration, development container lint passed and the final full
backend regression suite passed **360 tests / 885 assertions**, exit 0. Doctrine
mapping/schema validation, the PHP-entrypoint check and private-storage preflight
passed. No schema migration was needed; this builds on the existing 77 migrations.

Coverage includes cross-company/sibling-agency denial, wrong customer/document
pairs, anonymous download denial, live revocation, separate action permissions,
private storage, old static URL rejection, archive/replacement retention, invalid
and oversized uploads, MIME-derived filenames/headers, traversal/symlink rejection,
public storage misconfiguration and injected upload/archive audit failures. The
old closed-action regression now leaves documents to these converted-action tests.

The initial focused failures included PHP upload-size classification and two test
fixture lifecycle issues; they were corrected before the passing final runs. The
first development container lint exposed an existing enabled-but-unused Symfony
Form integration; the final configuration disables it and passes container lint.
The earlier full run is superseded by the passing full run on that configuration.

Task workspace logs: `phase-2-logs/customer-documents-final-focused.log`,
`customer-documents-final-full.log`, `customer-documents-dev-container-final.log`
and `customer-documents-dev-start.log`. Frontend source and the original V3
specification remain unchanged. No remote push, remote CI, live file relocation
or production deployment was performed.
