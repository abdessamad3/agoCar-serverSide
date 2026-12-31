#3.34 — Scoped vehicle detail/private gallery UI

Frontend d0a87a20f476ef8367cea8b90b77713f9958a60c, backup/frontend-3.34. See frontend
docs/scoped-vehicle-gallery-ui.md for details/limits. Fleet row opens a verified
basic car response and bounded gallery, with explicit record company/agency even
from aggregate lists. Known private fleet paths added to PrivateDocumentService;
JWT Blob previews only, original MIME/extension checked, HEIC unchanged. Image
captured under a previous agency in the same company can follow the car, without
rewriting retained allocation evidence. No public image fallback or external URLs.

Selected matching agency plus vehicle.view/image_upload required for uploading;
owner label alone grants nothing. File/note retry key retained in view. Scope
change cancels callbacks, clears forms/results and revokes URLs/timers. Cancelling
client HTTP does not undo a committed backend upload. Main selection/archive,
legacy public-image migration and complete quota enforcement remain pending.

31 clean distinct Chrome cases:10 new gallery,7 parent chooser,2 root integration,
12 affected customer document checks.0 errors/failures/skips. Reporter assertion0
means uncounted. Evidence /workspace/phase-2-logs/vehicle-gallery-final-ui.xml/log/exit.
Earlier20 cases overlap; do not add them. Last production build3.33 successful;
this increment compiled in focused browser bundles. No full backend regression,
API restart, migration/deploy or preview server. Continue to customer detail/grants.
