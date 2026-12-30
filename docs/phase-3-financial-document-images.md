# Increment 3.23 — original/display images for expense and bank evidence

Expense attachments and bank financing documents use the shared private raster
worker and immutable image companions. Actual JPEG/PNG/WebP/HEIC/HEIF originals
are retained unchanged, with a protected WebP display. PDF stays original-only.
List/upload/exact-retry responses expose the same optional displayImage metadata;
?variant=display uses the existing scoped download endpoint and read permission.
Neither private filename, digest nor scratch path is returned. Original download
keeps the existing native size/hash/MIME checks and safe MIME-derived filename.

A short locked preflight resolves image request-key retries before decoding or
applying current size limits. New rasters are decoded outside the write/financial
locks. The final transaction refreshes authority, source, target, request key and
upload policy. The policy mutex is acquired before absent request-key range locks;
size enforcement still follows exact-key replay, preserving prior lowered-limit
behavior. Concurrent winners reuse the committed result and discard scratch work.
Expense archive blocks new evidence but preserves exact retries. Bank retries
retain their prior stored-original integrity check and immutable financing scope.

Original/display registry allocations, companion, business document and audit
commit atomically. Both uncommitted retained files and scratch work are removed on
failure. The shared helper compares the prepared source metadata against the
idempotency evidence captured before processing, then verifies retained bytes.
Generated displays count in the existing native/recorded inventory without adding
business expenses, bank entries, payments, schedules or financing state changes.
No automatic conversion of previously saved evidence occurs.

Verification: 68 affected expense/bank tests / 679 assertions passed, exit 0,
zero errors/failures/skips; container lint and test schema validation passed.
The first affected run also passed all 35 customer / 240 assertion and 7 upload
limit / 43 assertion cases before stopping on an old malformed PNG fixture in an
expense acceptance test. That fixture now uses the procedural valid PNG. A new
rollback test initially installed its failure listener before the HTTP test kernel
reboot discarded it; the final test calls the scoped service directly, injects a
real audit flush failure and verifies both-file/database rollback. Both failed
runs are retained separately; neither is counted as a successful run. No full
regression. Final evidence: /workspace/phase-2-logs/financial-image-adapters.*;
initial affected run: financial-images-initial.*; intermediate test-hook result:
financial-image-adapters-before-hook-fix.*; backend-3.23-container-lint.log.
No schema change, production data change, API restart or deployment. Test/development
codec runtime is already present; production runtime integration remains pending.
This covers the expense/bank adapters only. Private fleet/inspection media,
authenticated frontend image loading, full quota/plan enforcement and backup
execution/remote-success catalog remain separate approved V3 work.
