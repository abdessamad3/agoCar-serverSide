# Increment3.28 — frontend shared refresh/session lifecycle

Frontend6726189262043494e72da7c1ed48d3c09330b5e0 (backup/frontend-3.28) makes credential
rotation independent of cancelled view subscribers while retaining same-session
checks. Concurrent callers share the real result; failures release the job before
propagation. Login/logout generations and captured refresh credentials prevent late
responses from restoring a logged-out identity or overwriting/retrying under a new
one. Old completed observables cannot replay rotated credentials. Proactive timers
use the same source; late completion cannot clear a newer active refresh job.

JWT handling catches rotation errors separately from retried business requests.
A403 after successful rotation no longer logs out the user. Queued failures do not
retry work with expired credentials or trigger repeated logout. New refresh tokens
are validated together before saving; optional fields missing from a fresh login
clear previous identity/refresh values instead of mixing sessions.

Verification:38 affected Chrome cases /exit0, no errors/failures/skips:12 lifecycle,
6 JWT API boundary,12 private-document UI,7 workspace context and1 basic auth case.
Initial33 also passed, but overlaps are not added as extra cases. Compiled in the
affected browser bundle; last production UI build remains3.24. No full regression,
backend data/schema change, API restart/deploy or new scheduler. Evidence under
/workspace/phase-2-logs/auth-refresh-lifecycle.{log,xml,exit}; overlapping earlier
run saved as auth-refresh-lifecycle-initial.*. CI=true avoids persistent cache growth.

Next is live workspace bootstrap/switcher/transport integration with previous-tenant
view and Blob cancellation. Company-scoped permissions must remain separate from
global JWT/platform roles. No complete frontend/workspace or market-readiness claim.
