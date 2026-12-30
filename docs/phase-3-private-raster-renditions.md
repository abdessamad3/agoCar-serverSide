# Increment 3.20 — private original-preserving raster display preparation

PrivateImageRendition prepares a bounded WebP display artifact from actual JPEG,
PNG, WebP or HEIC/HEIF bytes. The source remains unchanged; source and artifact
sizes/digests and dimensions are returned internally for transactional adoption.
The display applies orientation, strips metadata, never upscales and has a1600px
long-edge limit at quality82. No PDF/SVG/URL/general document rasterization occurs.
Unsupported input, unsafe/symlinked source/work storage, excessive input/pixels,
invalid output or unavailable/failed workers leave no staged job behind.

Jobs live in a private0700 directory with0600 files. The temporary source copy is
removed before a successful artifact is returned; the caller adopts/discards the
artifact with its opaque job ID. Arbitrary cleanup paths/tokens cannot delete
neighboring files. IMAGE_WORK_STORAGE can point at an absolute private operational
location; it defaults to backend var/private/image-work. This is scratch storage,
not retained upload ownership or a backup. Callers must discard after adoption.
A PHP/process crash still needs operational orphan-job cleanup integration.

The development/test image now installs ImageMagick with explicit JPEG, WebP and
HEIC decoder packages. Its raster-only policy disables delegates/filters/indirect
paths, allows only approved raster readers and WebP output, and bounds memory,
map/disk, dimensions, frames, threads and time. The service additionally applies
memory/map/disk/thread/time command limits and a20-second timeout, uses argument
arrays, caps worker output and rejects inputs above40MP/16000px. It never uses a
user filename as a command/format. Absolute executable paths and PATH names work.
No external service, image model or user/company photograph was used in testing.

Symfony Process7.2.9 was promoted from development to an explicit production
requirement. Every existing dependency version remains unchanged; production
--no-dev installation was checked with a dry run (no vendor removal). Native
packages were built in the test/development image, not deployed to production or
used to restart the existing API. HEIC encoding was used only in a disposable
fixture-generation container; the application needs read support and WebP output.

Verification:18 native focused tests /94 assertions passed, exit0, no errors/
failures/skips; schema/container lint passed. Tests decode real procedural fixtures
in all four formats, preserve originals, apply EXIF orientation/strip display tags,
resize, enforce a streamed48MP PNG pixel boundary, protect paths/permissions,
reject missing workers/invalid images, cap noisy-worker output, clean failed jobs
and prove effective native PNG-write denial. An early test found that executable
resolution accepted PATH names but not absolute paths; corrected that production
case and reran successfully. New raster fixtures are project-generated, with no
external/copyrighted photograph or private customer material.
Evidence: /workspace/phase-2-logs/private-image-rendition-resource-final.*,
image-runtime-final-build.log, image-production-dependencies.log. No full regression.

This increment is the tested internal processor/runtime foundation. Existing HTTP
upload adapters have NOT yet gained HEIC/display companion persistence or URLs;
that integration must atomically register both retained files and preserve source
permissions, idempotency, rollback and upload limits. No quota/blocking, live media
migration, frontend readiness or completed production HEIC feature is claimed.
