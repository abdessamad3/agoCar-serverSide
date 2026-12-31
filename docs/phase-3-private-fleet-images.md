# Increment3.26 — private fleet gallery originals and displays

Scoped vehicle gallery API supports real JPEG/PNG/WebP/HEIC/HEIF originals and
protected WebP displays. The new vehicle.image_upload operation has no default
role grant; vehicle.view is required for every gallery/read/write request. A
request-key replay is resolved before current size limits or decoding. Rendering
runs outside write locks; final user/membership/agency/source/key/policy checks are
fresh. Original/display allocations, immutable source evidence and audit commit
atomically, with both-file/scratch rollback. Upload never changes the car's status,
legacy public main/gallery fields, rental availability or financial ledgers.

VehicleImageRecord retains immutable original registry evidence and upload scope.
Read access follows the vehicle's current agency inside the same company while
recorded allocation stays with its original company/agency. Cross-company vehicle
moves cannot expose prior-company media to the new company. Archived vehicles
block normal gallery access but retain files/evidence/allocated bytes. There is no
permanent delete, automatic migration or public URL fallback in this adapter.

vehicle_images uses private backend storage (VEHICLE_IMAGE_STORAGE, default
var/private/vehicle-images) with protected filesystem permissions. Its registered
files automatically count in company native/recorded subtotals; its private root is
included in backend capacity probing and configured backup-staging sources.
The generic registry auditor can inspect it. Complete quotas/all-media coverage
and automatic legacy migration/backfill are not claimed. A new RESTRICT schema
protects vehicle/source references; downgrade refuses retained image records.

This gallery API does not yet select the main fleet-card image, reorder/archive a
gallery entry or connect existing frontend vehicle pages. Those are subsequent
approved integration work. Existing public legacy uploads are untouched and remain
subject to the existing scoped-write guard. No new UI page or default authority.

Verification:20 focused fleet cases /189 assertions and59 affected cases /461
assertions passed (79 distinct clean-report cases /650 assertions), zero errors,
failures or skips. Affected checks cover workspace boundaries, permission catalog,
capacity probe/API, private backup staging and all four raster formats through the
existing customer/expense/bank adapters. Container lint and test schema validation
passed. Before the new-controller allowlist was corrected, the initial run passed
50 company-usage cases /319 assertions and8 registry cases /13 assertions, then
stopped on the missing workspace boundary entry; that failed run is retained and
not counted as a clean report. A separate initial fleet-only run exposed a test
fixture's stale managed grant after a raw SQL update; the fixture now sets and
flushes its mapped permission property. Production permission checks were kept.

Only disposable agocar_test was migrated (Version20261231000708). No production
migration, API restart/deploy or full regression. Evidence under
/workspace/phase-2-logs: private-fleet-adapter.{log,xml,exit},
fleet-media-affected.{log,xml,exit}, private-fleet-container-lint.*. Failed attempts
are retained as private-fleet-images-before-boundary-fix.* and
private-fleet-adapter-before-fixture-fix.*. Source content mismatch and changed
registry pointers fail closed; retained companion/original independence is tested.
