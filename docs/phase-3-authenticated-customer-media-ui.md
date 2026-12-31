# Increment 3.24 — authenticated customer document previews/downloads

Frontend commit 65b850640f2c716f74773ed30c2d53d08cecb985, independently backed up as
backup/frontend-3.24 in abdessamad3/agorentalCarFrontEnd, integrates the approved
original/display image workflow into the customer document component. HttpClient
fetches private bytes through the JWT interceptor; temporary local Blob URLs are
the only preview sources. Original downloads use authenticated requests and a
MIME-derived file extension. HEIC/HEIF selection is enabled.

The shared service accepts only known server-relative document download routes
at the configured API server and explicit valid company/agency scope when supplied.
Customer/workspace changes, logout and destruction cancel pending operations,
remove old records and revoke preview URLs. Replaced cards release old previews.
A denied/broken display leaves the name/original-download action without public
fallback. Wrong-parent or external metadata is rejected before fetching bytes.

Verification: 12 focused ChromeHeadless cases /exit0, zero errors/failures/skips;
TypeScript validation and production Angular build passed (157.933s). Jasmine
assertion totals are not available, so JUnit records0 rather than inventing counts.
Production build warns about the existing unchanged138.68kB vehicle-detail CSS
budget and CommonJS dependencies; neither became a build error. No backend/full
frontend regression, preview server or deployment. A preview can be offered/opened
on request; the existing cloud API was not restarted.

Scope boundary: the component supports an explicit workspace input; its legacy
parent still needs the wider V3 workspace-selector integration. Without that input
it keeps prior authenticated behavior; server workspace requirements remain in
force. Expense/bank screen integration, full workspace/role UX, fleet/inspection
private media and quota/plan enforcement remain. No automatic legacy preview
backfill or claim of complete product readiness.

Evidence: /workspace/phase-2-logs/private-documents-frontend.{log,xml,exit},
private-documents-frontend-types.log and private-documents-frontend-build.log.
Frontend detail: docs/private-customer-document-media.md in the frontend backup.
