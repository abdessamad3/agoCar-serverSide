#3.33 — Live verified workspace entry

Frontend f2861cf2220a15bfbd88a17d916f5c09a3a49d9d, backup/frontend-3.33; docs/live-workspace-entry.md
in frontend describes behavior and remaining scope. Protected routes use fresh
self bootstrap. Forced password before company discovery. Explicit legacy mode
preserves V1; tenant/platform identities enter /workspace without a global-role
cast. Root verifies route/mode before mounting, clears previous branding and
cancels old branding fetches. Identity changes unmount previous protected views.

Company/agency chooser with separate fresh authority per agency. Aggregate reads
show only permitted tabs; writes never receive combined permission. Converted
fleet/customer/rental lists carry explicit headers and cancel on context change,
including refresh retries. Record scope/amount visibility checked per row. Search,
server pagination and period availability; responsive en/fr/ar CSS-token-based UI.
No global tenant interceptor. Unconverted V1 tenant routes redirect to the hub.
Platform landing currently only personal/password/logout; console/detail/forms
and other modules remain. No claim all44 destinations are complete.

Evidence: live-workspace-final-ui.xml75 Chrome cases plus
workspace-shell-private-ui.xml14 distinct cases =89;0 errors/failures/skips.
Reporter assertions0 means uncounted. Production build exit0:
/workspace/phase-2-logs/live-workspace-production-build.log/.exit. Existing legacy
vehicle CSS budget/CommonJS warnings remain. No preview started, deploy, backend
full regression, API restart or production migration. Full regression cancelled.
