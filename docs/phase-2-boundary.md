# Phase 2.2 — audited enrollment and the legacy access boundary

Historical scope of 2.2; [increment 2.3](phase-2-customer-reads.md) subsequently
converts the three customer read actions. Other operational actions remain pending.

This increment does not finish Phase 2. It provides an explicit provisioning
path, permanently retires legacy global-role authority once workspace mode is
activated, and converts the company/agency read directories. Unconverted
operational and public-catalog APIs are intentionally unavailable after that
cutover until they acquire server-side workspace enforcement. Existing legacy
accounts are not silently given company memberships.

## Enrollment and platform administration

`PUT /api/platform/companies/{companyId}/members/{userId}` requires a current,
active **ROLE_PLATFORM_ADMIN** account, checked from database authority, with a
nonblank reason. It accepts explicit owner/active changes, company permission
denials, and a list of agency assignment updates. Omitted fields/assignments are
preserved; assignment removal uses `active:false`, not deletion.

Only declared scoped roles and known permissions are accepted. Global role
changes, unknown fields, mismatched companies, malformed values and duplicate
agency IDs are rejected before a grant is persisted. The endpoint never changes
the target's global roles or enables its global account.

Grant changes and before/after audit snapshots are one transaction. User/agency
rows are locked in stable order, actor authority is checked again inside the
transaction, and reapplying identical state does not duplicate audit history.
An injected audit failure is tested to roll back grants and account enrollment.

Platform accounts cannot obtain ordinary tenant ownership through this endpoint
as a substitute for support access. A platform role also marks the account as
scoped, even if legacy roles coexist; removing that role does not restore legacy
access. Temporary, explicit support sessions remain a separate pending feature.
There is no automatic promotion of existing ROLE_ADMIN users to platform admin
and no company-side endpoint can mint the platform role. No real platform user
or membership was provisioned as part of this implementation.

## Permanent platform cutover

`workspace_mode_state` is a singleton, one-way activation record. The migration
activates it when a scoped account, membership or access audit already exists.
Subsequent API requests also detect those markers and latch activation, recording
its timestamp. There is no application operation to disable it. Removing the last
grant or platform role never restores global V1 authority, including for users
who have not yet been enrolled. Missing activation state returns 503 rather than
opening legacy access.

After activation, every API controller action must appear in the converted
allowlist, including anonymous public-catalog actions and subrequests. Identity
login/registration/refresh/logout and client error reporting remain available.
Unassigned users discover an empty company list. Existing authenticated sessions
are constrained on their next request; a legacy administrator cannot edit a
platform account through old user-management endpoints.

## Sticky account boundary

Creating an explicit company membership permanently enables the account's
`scoped_access_enabled` boundary. Revoking or deleting its last membership does
not turn global V1 access back on. The new migration protects pre-existing
explicit memberships/platform accounts, without inferring grants from legacy
manager/staff/bureau links. Migration-origin audit records use actor ID 0;
company ID 0 identifies a platform-wide boundary change.

The controller subscriber allowlists individually converted class/method pairs,
including subrequests; an API path prefix alone cannot grant permission. New
legacy writes, unconverted business reads and user administration stay denied
after global activation. The shared bureau trait returns no bureau without a
validated request context, regardless of a legacy ROLE_ADMIN claim.

## Converted directories

- `GET /api/company` lists only the user's active company memberships.
- `GET /api/company/{id}` requires membership; an optional X-Company-ID must
  agree with the route. Responses omit other users' manager/staff details.
- `GET /api/bureau` requires a positive **X-Company-ID**. Only permitted active
  agencies, counts, search/sort and pagination are returned. An optional
  **X-Agency-ID** narrows to a validated permitted agency. Query company IDs
  never override those headers.
- `GET /api/bureau/{id}` validates company, agency membership and any explicit
  X-Agency-ID. An unrelated or mismatched agency returns 404.
- Login/self-profile responses do not expose the old bureau/company association
  after global activation or account enrollment. Responses also expose the
  `workspaceMode` flag. Workspace discovery supplies the current choices.

Before global activation, the directory voter preserves old staff gating; a
bare self-registered account does not gain old staff API access. After activation,
membership is the authority regardless of global staff roles. Foreign and
nonexistent company/agency detail IDs receive the same 404 response.

## Operations hardening

Nine legacy PHP helpers were moved from `public/` to
`tools/legacy-maintenance/` as non-executed references. No application/frontend
source references their former URLs. Their relative paths are not supported;
use reviewed console commands. `scripts/check-public-entrypoints.php` runs in
the test pipeline and allows only public/index.php as a PHP entrypoint.

The old single-client reset command refuses to run, including with --force, if
any workspace grants, access history, sticky account boundary or enabled
platform cutover record exists. This prevents destructive reset/ID reuse from reattaching old authorization rows.
Only explicitly guarded disposable-test fixtures truncate those new tables.

## Remaining before tenant-ready deployment

- Convert operational reads/writes, relation assignments, reports, exports and
  private files to request-wide workspace enforcement; retire remaining legacy
  accounts through explicit reviewed provisioning.
- Complete agency/team management and scoped company settings without the old
  global/user-bureau authority model.
- Wire the frontend workspace picker/scoped navigation, then support sessions,
  password recovery, 2FA and the final isolation matrix.
- Combine action permissions with plan entitlements and field restrictions.

Do not deploy this cutover to live customers while their operational endpoints
remain deliberately blocked. No platform user or membership was created in the
local development database. This is an intermediate local implementation, not a
release. The public website integrations and every operational API still need
conversion before production activation.

## Verified result

The focused boundary suite passed **92 tests / 238 assertions**. The disposable
test database was then recreated independently of the development database:
all **76 migrations / 411 SQL statements** replayed successfully, Doctrine
mapping/schema validation passed, and the full backend suite passed
**291 tests / 612 assertions**, exit 0. This includes failed-audit rollback,
same-JWT revocation, global cutover persistence, and legacy access regressions.

Both new migrations also applied to the local development database and its
Doctrine mapping/schema validation passed. No platform account or tenant grant
was created there. Frontend source and the original V3 specification were
unchanged. These are local checks; no remote CI or production deployment ran.

Logs in the task workspace: `phase-2-logs/global-mode-tests.log`,
`full-boundary-fresh-tests.log`, `dev-boundary-migrations.log`, and
`dev-boundary-schema.log`.
