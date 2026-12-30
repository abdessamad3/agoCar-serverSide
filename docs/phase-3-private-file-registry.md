# Increment 3.15 — immutable byte ownership evidence for new private uploads

New customer, expense and bank private uploads now persist StoredPrivateFile in
the same transaction as their document metadata and domain activity log. The
registry reads the stored private file itself, preserving actual size, SHA-256,
MIME, original company/agency, actor and timestamp. Expense/bank expected upload
metadata must match the copied bytes. Physical category/key ownership is globally
unique; exact registration can reuse the same immutable evidence, while a changed
company, agency or content requires reconciliation rather than rewriting history.

The registry is internal and read-only to Doctrine after insertion. It does not
expose stored names/digests through public document responses or grant content
access. Upload routes, independent permissions, type/size limits, original bank
agency scope, archive behavior and financial balances remain intact. Exact
expense/bank request-key retries return before another write. Customer card
replacement deliberately preserves both physical files and both evidence rows;
it is not treated as an idempotent retry. Archives do not free retained bytes.

A failed upload audit rolls back registry/document changes and the upload service
discards the uncommitted physical file. The registry itself requires a transaction;
its caller remains responsible for physical rollback. Migration
Version20261230191833 creates the ownership evidence and refuses downgrade once
rows exist. Only the dedicated test database was migrated.

This starts evidence for NEW uploads on these three protected paths. It does not
backfill old private files, register legacy/public/inspection media, grant complete
company quota coverage or enforce a new upload block. CompanyFileUsage still
reports its independent metadata/actual-size subtotal without counting registry
rows again. Registry reconciliation/backfill and atomic quota enforcement remain
next work; originals, display variants and inspection grace need complete coverage.

Verification:94 affected tests /537 assertions passed, then3 overlapping targeted
rollback rechecks /18 assertions passed after explicit registry-zero assertions
were added. These are94 distinct cases, not97. All exit0, no failures/errors/skips;
schema/container lint passed. Covers actual uploads/card replacement/archive,
request-key retries, original scopes, immutable native metadata, foreign-key
ownership rejection, changed bytes, transaction/audit rollback, protected downgrade
and all affected customer/expense/bank/limit regressions. The logged404 for the
old static customer-document URL is an expected security assertion. No full
backend regression. Evidence: /workspace/phase-2-logs/private-file-registry.* and
private-file-registry-rollback-final.*. No production migration or deployment.
