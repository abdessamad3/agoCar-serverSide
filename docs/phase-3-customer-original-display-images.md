# Increment 3.22 — protected customer originals and display companions

Customer document uploads now accept actual HEIC/HEIF as well as JPEG/PNG/WebP
and PDF. Raster uploads prepare an oriented, stripped WebP display outside the
write transaction; a preparation size check reduces unnecessary work. Fresh
permission/source/upload-policy checks still run before retaining files. PDFs
keep the existing original-only behavior. Original bytes and original names are
preserved, with safe MIME-derived attachment filenames on download.

PrivateImageDisplay captures immutable links and private evidence snapshots for
original and display registry allocations. Both files/evidence/document/audit
commit together. Failure restores the old card and removes uncommitted retained
files plus scratch artifacts. Replacement/archive retains both committed files
and their allocation history. Distinct files count both actual byte sizes in
recorded/native usage; byte-identical WebP views share one physical allocation.
Generated files have generated_display provenance and captured company scope.

Responses add displayImage only when an immutable companion exists. Its protected
url uses ?variant=display, with size/MIME/dimensions. Listing and upload metadata
agree. The same customer.document_view and selected-workspace checks precede both
original and display downloads; archive still blocks normal access. Display reads
verify private evidence/company scope and actual WebP size/hash/MIME, use inline
image/webp with nosniff/private/no-store/Vary headers, and expose no physical path,
registry digest, scratch job or stored filename. Known original registry integrity
is checked before serving originals; legacy unregistered paths keep prior checks.
Wrong-company keys/pointers fail closed before bytes are served. Unknown variants
cannot select arbitrary files. A valid display may remain readable when the
original was externally damaged; reconciliation/audit handles that separately.

Migration Version20261230232655 preserves companion history with protected
downgrade. Only agocar_test was migrated. The fresh write guard catches a policy
lowered after processing started; failed preparation never archives the old card.
No extra user form fields, processing switches, new permission grants or pages
were introduced. No automatic legacy preview generation or source rewrite occurs.

Verification:56 affected tests /294 assertions passed, plus3 additional independent
scope/reuse tests /11 assertions:59 distinct cases,305 assertions. All exit0,
zero errors/failures/skips; schema/container lint passed. Includes real four-format
uploads/read/list/native-and-recorded allocation, archive/replacement, auth denial,
preview missing/changed/symlink failures, original integrity, corrupted ownership,
audit rollback, invalid raster, live limit change, protected downgrade and existing
customer/limit/registry checks. The old static-URL404 remains an expected security
assertion. Evidence: /workspace/phase-2-logs/customer-image-displays.* and
customer-image-scope-and-reuse.*. No full backend regression.

This completes the protected CUSTOMER adapter/API integration. Expense/bank image
adapters, private fleet/inspection media, frontend authenticated thumbnail loading,
complete quota/plan enforcement and production runtime/storage deployment remain.
The existing API container was not restarted and production data was not changed.
