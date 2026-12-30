# Increment 3.05 — company registered private file usage

Authenticated GET /api/workspaces/storage-usage measures all agencies of the
selected company. Independent storage.company_usage_view permission defaults to
owner only; explicit denial wins and a manager needs an explicit grant. This
company aggregate does not grant access to document contents. Platform-only GET
/api/platform/companies/{companyId}/storage-usage rechecks the active platform
role. Arbitrary path/query inputs are rejected; responses are private/no-store.

Counts include archived customer documents and archived customers, private
expense attachments and bank documents. Database references are scanned in
bounded keyset chunks of 500. Canonical registered paths are deduplicated across
references/categories; actual file sizes, rather than trusted metadata totals,
are counted once. Missing/unsafe/unreadable/empty files, contradictory ownership
or changed sizes make the result explicitly incomplete. No files/directories,
financial entries or audit records are created by reads. Names, paths, customer
identities and content are never returned.

This is deliberately a registered private customer/expense/bank-file subtotal.
Legacy/public vehicle and inspection media, unregistered files, database and
backups are outside its scope and flagged as such in the response. This does
not enforce quotas or claim that all V3 uploads are covered. Plan assignment,
complete media inventory, quota enforcement and inspection grace remain pending.
A database read transaction stabilizes metadata; filesystem changes during a
report cannot be atomically snapshotted with database rows.

Verification: 16 focused tests / 63 assertions, exit 0, zero failures/errors/skips;
container lint and schema validation passed. Covers same-file/archive accounting,
company-wide agency totals and foreign-company isolation, missing/changed/unsafe
files, denied/default/delegated access, revoked platform role, protected roots,
read-only behavior and a 501-extra-reference chunk boundary. The first denied
owner fixture updated SQL behind a managed entity; changed the fixture to flush
the managed permission change before its first request. No permission relaxation.
Evidence: /workspace/phase-2-logs/company-file-usage-final.*. No schema migration,
production deployment or full backend regression.
