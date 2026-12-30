# Increment 3.18 — read-only private file registry backfill preview

GET /api/platform/companies/{companyId}/storage-registry-backfill-preview requires
one explicit category: customer_documents, expense_attachments or bank_documents.
A freshly active actual platform administrator can inspect bounded unregistered
references across all agencies, including archives. Existing same-company physical
registry keys are skipped across all matching references. A key recorded under
another company, contradictory source scope, unsafe/missing/unreadable content or
saved size/digest/MIME mismatch is blocked without rewriting evidence.

Each supported candidate includes source record ID, agency, archival state, native
size/MIME and an opaque review fingerprint binding company/source/agency/key/native
bytes and attribution basis. Private paths, stored/original names, raw content
digests and document contents are not returned. Duplicate physical references use
a per-page native check cache, but remain distinct source references; callers must
not add their bytes as distinct quota allocations. No aggregate backfill byte
promise, automatic registration, historical reconstruction or file mutation occurs.

Old customer metadata records only current parent ownership. Its status is
requires_ownership_review with originalOwnershipRecorded=false; the preview never
invents an original company/uploader. Expense/bank evidence uses already captured
document company/agency scope, subject to current source/content consistency.
Eligible is a preview result, not a committed registry entry or a financial action.
Unsupported legacy formats require review instead of being silently converted.

Pages default to20, maximum50, with ascending source IDs/throughId per category.
A final page does not claim coverage of earlier pages, other categories or later
source records. Unknown category/path/body input, unbounded requests and invalid
cursors are rejected. Responses are private/no-store. This is not a storage
migration, quota activation, complete media inventory or automatic bulk repair.

Verification:8 new focused tests /75 assertions passed, then1 overlapping scope
recheck /9 assertions passed after adding a source/agency contradiction assertion.
Eight distinct cases, not9. Zero errors/failures/skips, exit0; schema/container lint
passed. Covers customer uncertainty/archives/privacy/read-only behavior, saved
expense/bank scope, registry reuse/foreign-key conflict, missing/changed/unsafe and
contradictory sources, paging, role revocation/owner denial and input bounds.
No production changes or full regression.
Evidence: /workspace/phase-2-logs/private-registry-backfill-preview.* and
private-backfill-scope-recheck.*.
