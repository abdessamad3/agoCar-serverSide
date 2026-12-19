# Phase 2 — company access foundation

Historical scope of increment 2.1; see [increment 2.2](phase-2-boundary.md) for
the subsequent audited provisioning and permanent platform cutover.

This is increment 2.1. It adds the persisted membership/context model and its
self-only discovery API. It does **not** complete tenant isolation for the
existing V1 business controllers. Do not publish this intermediate state as a
multi-tenant product or treat a new workspace selection as scoping those old APIs.

## Implemented boundary

- `CompanyMembership`: one explicit, active/revocable membership per company/user.
  Company ownership is scoped to that membership; it is not a global JWT role.
- `AgencyMembership`: several validated roles on a specific company membership
  and agency, with explicit permission grants/denials and independent revocation.
- A cross-company assignment is rejected at construction. The resolver additionally
  checks company ownership when reading agencies, so an invalid direct SQL link
  cannot expose an agency from another company.
- Owners have company-wide agency access. Other members require an active agency
  assignment. Suspended accounts/memberships/assignments and deleted/inactive
  agencies cannot establish a context.
- Permission roles combine only in the selected agency. Explicit denials at the
  company or agency scope override role and explicit grants; unknown actions are
  denied, including for owners.
- Initial catalog defaults implement approvals 86–95 only. This is a **role
  authorization** result, not plan entitlements, field-level access, support
  session authorization or a promise that every business operation is converted.
  Those layers still need to be combined before dispatching real operations.

The resolver uses persisted membership queries on every request, not stored JWT
roles as membership authority. Existing global `ROLE_ADMIN` grants no implicit
workspace membership. No existing user is automatically promoted or backfilled
by this migration; the ownership migration/provisioning policy will be explicit.
There is no public grant/ownership-changing endpoint in this increment.

## API contract

All endpoints require authentication and return only the current user's scope:

- `GET /api/workspaces`: own active company memberships.
- `GET /api/workspaces/{companyId}/agencies`: active permitted agencies in that company.
- `GET /api/workspaces/{companyId}/agencies/{bureauId}/access`: scoped role names
  and known role permissions. Unknown/inaccessible company or agency returns 404.

The new authentication rule applies only to `/api/workspaces` and its children.
It does not widen the old staff API access-control rule. No global user roles,
company manager/staff legacy links or `bureauId` query parameter can grant access
to these new routes without an explicit persisted membership.

## Acceptance tests

`WorkspaceAccessTest` exercises multiple companies and agencies with the same
user; company-owner isolation; explicit denials; self-only discovery; account and
membership revocation during a logged-in session; soft-deleted agencies; and a
corrupt cross-company assignment inserted directly into the test DB.
`PermissionCatalogTest` covers role union, deny precedence and unknown actions.
These integration tests reuse a real JWT across requests (including after revocation); test-only session login is not used to simulate stateless authentication. The existing API fixture reset clears both new tables to prevent stale grants
from attaching to reused IDs across tests.

## Remaining Phase 2 work

1. Explicit, audited provisioning/backfill and company/agency/team management;
   platform administrator separated from company owner, no self-elevation.
2. Request-wide company/agency context, backend enforcement on every read/write,
   relation assignment, export and file; replace legacy global/sentinel fallbacks.
3. Tenant-scoped settings and support-session access with logged reason, explicit
   target, one-hour default expiry and revocation; no silent platform data access.
4. Frontend workspace picker and scoped navigation/role handling, switched on
   only when the corresponding business endpoints enforce that context.
5. Password recovery, two-factor flows, protected uploads and removal of public
   maintenance scripts from deployed paths.
6. Full company/agency/permission regression matrix and deployment review.

Both new tables are additive. Downgrade refuses to discard populated access
records. No production database, account or remote repository was changed.

## Verified result for increment 2.1

The membership migration applied to the isolated test DB and Doctrine mapping/schema validation passed. The focused workspace run passed 21 tests/35 assertions using real JWTs; the final full backend run passed **245 tests/444 assertions**, exit 0. No frontend source was changed in this increment, and no production migration or remote CI run is claimed. Logs are recorded under `/workspace/phase-2-logs/` in the task workspace.
