# Increment3.27 — verified frontend workspace context client

Frontend004918715e716e9ebbd858264a5bc1db302f3c37 (backup/frontend-3.27) adds the
client/state layer for the approved same-login company/agency UX. Discovery is
self-only through existing WorkspaceController routes. A single company is entered
directly; multiple companies require a choice. A single agency fetches fresh access;
multiple agencies allow company-wide read scope while explicit verified agency
scope is required when generating mutation headers. Exact server permissions, not
owner labels/global roles/cached bureau IDs, determine allows().

Context changes cancel prior requests and remove previous authority. Logout resets
all state. Unknown choices, duplicate/invalid directory entries, access-scope
mismatch, wildcard permissions, denied requests or empty membership cannot produce
usable headers. No previous-company or legacy bureau fallback is introduced.

Verification:7 focused ChromeHeadless cases /exit0, zero errors/failures/skips;
TypeScript compiled in the affected browser bundle. No production build repetition,
full regression, backend change or deployment. Last production UI build remains3.24.
CI=true avoids recreating the persistent Angular cache that filled the cloud disk.
Evidence: /workspace/phase-2-logs/workspace-context-frontend.{log,xml,exit}.

Boundary: this is a working/tested internal service foundation, not a live shell
switcher. App startup/header/global request interception and permission-route UX
are next. They must coordinate clearing old screen/Blob state on scope change.
Platform administration stays separate; tenant discovery grants no platform rights.
Legacy CompanyService/screens are untouched until that integration is implemented.
