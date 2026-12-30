# Increment 3.02 — approved configurable image/PDF upload limits

V3 section11 specifies default10MB images and20MB PDFs. Existing customer/expense
uploaders and new bank documents previously used10MB for both. This increment
corrects PDF allowance and centralizes limits across those three private flows.
The earlier3.01 PDF10MB note is a historical implementation state superseded here.

GET/PUT /api/platform/upload-limits manages platform defaults. GET/PUT
/api/platform/companies/{id}/upload-limits manages an individual company's override.
Only fresh active ROLE_PLATFORM_ADMIN authority permits changes; tenant owners
cannot change platform policy. Updates require current version and reason, with
atomic audit/rollback. Null fields inherit platform values (or approved built-in
defaults); company overrides remain independent of subsequent platform changes.
The plan-specific layer awaits the subscription/plan configuration work; no
subscription plan is guessed or assigned by these settings.

GET /api/workspaces/upload-limits exposes only effective upload sizes for the
selected active workspace. Uploads recheck fresh limits under a shared policy
lock immediately before writing a new file. Lowering a limit leaves existing
files readable; bank/expense exact accepted retries retain their original file
without consuming another slot even if the new limit is smaller. MIME/privacy,
original attribution and existing scope checks remain enforced.

RuntimeUploadLimits parses PHP file/post limits and caps application settings at
the actual transport/configured ceiling; administrators cannot promise a larger
upload than the deployment supports. The configurable application ceiling defaults
to64MB via UPLOAD_TRANSPORT_CEILING_BYTES. Development Compose and the focused test
runner now request64MB file/68MB post transport so the approved20MB PDF default
can be accepted. These are prepared development startup settings, not a production
deployment or a restart/migration of a running production server. Gateways/PHP in
an eventual deployment must use matching transport settings.

Migration Version20261230174530 adds platform/company upload policy rows and one
lockable platform defaults seed. Defaults do not assign a subscription or storage
quota. Downgrade refuses configured overrides; the disposable test fixture restores
the zero-version seed between cases. No file deletion, cash movement, quota
notification or HEIC/preview conversion is introduced. Storage capacity/80-percent
monitoring, plan inheritance, private file backup and HEIC renditions remain work.

Verification:83 tests /490 assertions passed, exit0, zero errors/failures/skips;
schema, container lint, Compose validation and diff checks passed. Scope: upload
policy/runtime helpers plus customer, expense and bank private document modules.
An initial affected run stopped at a detached Bureau test-fixture relationship
when creating a platform administrator after client reboots; reloaded its managed
reference and reran all affected checks. Production mapping/permissions were not
weakened. Public legacy-document URLs intentionally return404 in a security case;
its logged router error is expected, not a failed test. Tests cover actual11MB PDFs
in all three flows, image10MB bound, lower-limit old reads/retries, tenant isolation,
inheritance/reset, stale policy, owner denial, revoked platform role, runtime caps,
rollback, protected downgrade and existing file privacy/retention behavior.
No full backend regression. Evidence: upload-limits-final-fixed.*.
