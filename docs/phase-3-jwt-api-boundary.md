# Increment3.25 — application JWT/API origin boundary

Frontend5e98744fa251695721587bb839a4600721441228 (backup/frontend-3.25) restricts JWT
attachment and session-error handling to the configured API origin/path. External
media, other ports or similarly named paths cannot receive the app access token
from the interceptor, affect session activity or trigger app refresh/logout on401.
The configured separate API origin is supported. Actual API auth pathnames exclude
JWT attachment; arbitrary query text mentioning /auth/login cannot bypass it.

Verification:19 affected ChromeHeadless cases /exit0, zero errors/failures/skips;
6 origin/auth boundary cases,12 protected-document UI cases and1 auth-service case.
Jasmine assertion count is unavailable (JUnit0, not an invented number). Initial
activity-count assertion corrected to account for established HTTP sent/response
events. A subsequent run hit full cloud disk/Chrome startup failure; generated
Angular cache alone was removed, then CI=true avoided persistent cache growth.
No database, uploads, backup, browser profile or Docker volume was removed. These
failed attempts are retained separately; the final19-case report is clean.

This change was compiled in the affected browser bundle.3.24's successful
production build is the last full UI build. No full regression, deployment or API
restart. Backend fleet-image work3.26 is in progress and unverified, independently
of this saved frontend change. Evidence: jwt-api-boundary.{log,xml,exit} under
/workspace/phase-2-logs; frontend docs/jwt-api-boundary.md has further detail.
