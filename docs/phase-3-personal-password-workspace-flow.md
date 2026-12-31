# Increment3.31 — personal password change before tenant entry

/api/password/change is now a converted personal action under the active-self
security voter. It does not require company/agency selection and cannot target
another user. Scoped, forced-change and platform accounts use a locked fresh
current-user/password check, strict bounded JSON, the existing strength rules and
bcrypt's72-byte input ceiling. Reusing the current password cannot clear a forced
change. Wrong-password attempt state commits without changing credentials; success
clears existing forced/failed-attempt fields and records UTC timing. Password and
redacted audit commit atomically; an audit failure rolls both back. No password,
hash or token is included in audit data or success output.

Mandatory password change is enforced before tenant/controller actions and by the
shared workspace access resolver. Personal auth/profile/change/error-report flows
remain reachable. The gate also works before any tenant activation for an ordinary
legacy administrator; platform-admin assignment itself enables scoped access, so
changing its password never grants tenant authority. Legacy non-forced staff change
keeps its existing path; administrative reset remains unconverted/closed in V3.
Existing session-token/revocation policy is unchanged. Recovery and2FA remain
separate work, not claims of this change.

Frontend00f3eb5c70d7303545f2f7337a0c3c6a3ded48c2 (backup/frontend-3.31) handles scoped
error messages, cancels destroyed-view requests and checks session version before
clearing the forced flag/navigation. A late prior-account response resets its form
instead of changing a newer login's state.

Verification:39 final backend cases /139 assertions and16 affected Chrome cases
passed, exit0, no errors/failures/skips. Backend covers18 scoped/personal cases,
6 legacy password cases and15 boundary cases. Browser covers4 password-page and
12 refresh-lifecycle cases. An earlier64-case backend run also passed (including
27 operational-read cases), but overlaps are not added. The added pre-activation
fixture initially used a platform role, which intentionally latches scoped mode;
its expectation was corrected to separate the legacy pre-activation and platform
no-tenant-authority cases, without weakening production scoping. Failed evidence
is retained as scoped-password-before-fixture-scope-fix.*. Container lint/test
schema validation passed. No schema migration, production mutation, API restart,
deployment or full regression. Evidence: scoped-password-final.*, scoped-password-ui.*,
scoped-password-lint.* under /workspace/phase-2-logs. CI=true for frontend runs.

Next workspace bootstrap must inspect fresh /auth/me first: when mandatory change
is set, use the personal route before tenant discovery; after successful change,
revalidate the profile. Tenant transport must exempt this personal action from
company/agency selection while preserving authentication/session cancellation.
