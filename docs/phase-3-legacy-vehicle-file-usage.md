# Increment 3.10 — legacy vehicle/gallery/company-logo byte inventory

The scoped company file-usage report now includes registered legacy vehicle main
images, gallery entries and company logos. Both basename and the category's exact
/uploads/cars/ or /uploads/logos/ prefix are accepted for metadata inspection;
URLs, another category, traversal, linked files/directories and unknown sources
are rejected. Missing category directories are reported without creating them.
The meter does not serve public bytes or change their current access behavior.

Archived vehicles remain counted. A main image referenced again in the gallery
uses one canonical file size in the company total. Foreign-company images do not
enter the selected company's result. Public/private canonical keys share the
same report deduplication set. Company logos are attributed directly to Company;
legacy global ParametresSociete branding has no company ownership and is not
guessed into a tenant total. No filenames, URLs or absolute paths are returned.

Response scope is now registered_private_and_legacy_vehicle_company_files, with
includesLegacyPublicFiles=true and includesEmbeddedDatabaseMedia=false. Existing
privacy/owner/default/denial/delegation rules remain. includesAllUploadedMedia is
still false: inspection/damage, maintenance/compliance, old expense/credit media,
unregistered uploads and embedded DB signatures remain inventory work. This is
not complete quota enforcement, a private media migration or a backup.

Test cleanup now includes voiture_image, avoiding stale gallery rows after test
vehicle IDs are reused. Verification:16 affected tests /79 assertions, exit0,
zero errors/failures/skips; schema/container lint passed. Covers same-image gallery
reuse, archived vehicles, foreign scope, logos, exact-prefix/traversal/URL/link
rejection, missing-directory read-only behavior and prior private-file usage/
permission/keyset tests. Disposable fixtures only; no real uploads moved/deleted,
production migration or full backend regression.
Evidence: /workspace/phase-2-logs/legacy-vehicle-file-usage.*.
