# Phase 2 increment 2.45 — retained V1 supplier fields

V3 destination 23 and supporting V1 supplier management retain the existing
supplier contact/administrative fields. This increment exposes them through the
scoped supplier creation, list, balance, edit and history APIs introduced in
2.38/2.44. It does not complete supplier lifecycle, legacy adoption or expenses.

| API field | Existing supplier column | Limit (characters) |
| --- | --- | --- |
| contactFirstName | prenom | 100 |
| contactLastName | nom | 100 |
| city | ville | 100 |
| taxIdentifier | ice | 20 |
| bankDetails | info_bancaire | 10000 |
| notes | notes | 10000 |

All six are optional text, null by default. Empty string/null/missing optional
fields clear to null in a replacement PUT, consistently with the previous four
contact fields. Whitespace-only, non-text and oversized values return 422. ICE
remains text, preserving leading zeros; no new format obligation is introduced.
The text fields remain manual information and do not connect to a bank.
The name remains the only required contact. Limits for the two text columns keep
UTF-8 content within their existing SQL storage capacity.

Existing expense recording/financial view rules cover supplier creation and reads.
Editing retains independent supplier.profile_manage authority with no automatic
role grant, optimistic version, reason, scoped current authority checks, immutable
before/after proof and rollback on audit failure. Extended fields are included in
that same profile version rather than an independent conflicting edit version.
The complete replacement payload must include optional values to retain them.

Older four-field creation/edit JSON is normalized in memory with missing new
fields as null and stable key order. Its original stored JSON and original retry
response remain intact; existing creation/edit request keys still identify the
original operation after later extended-field edits. Unknown or missing basic
proof fields fail reconciliation instead of silently adopting a damaged record.
No supplier ownership, existing legacy extra field, expense label, invoice amount,
payment or ledger entry is migrated or rewritten. The columns already exist,
so no schema migration is needed.

## Verification

Focused supplier profile/expense verification passed 98 tests / 546 assertions,
exit 0. Development mapping/schema and container lint passed without a migration.
Full backend regression for increments 2.40–2.45 passed 1628 tests / 10480
assertions, exit 0, zero errors/failures/skips. Dedicated test DB/schema, public
PHP entrypoint and private document storage preflights passed. Supplier balance
verification with 501 expenses used ~25 SQL statements; shared-bank state read
with 30 agencies used ~170 SQL statements, both within their existing bounds.
Logs/JUnit: `/workspace/phase-2-logs/supplier-extra-*`.

This completes functional change 6/6 after baseline 2.39 / df9a36d and establishes
2.45 as the next full backend baseline. The batch counter resets to 0/6; the next
full regression is due after six further functional changes (expected 2.51 if
2.46–2.51 remain distinct changes). Focused/affected tests still run per change.
A passing backend suite is not completion of V3 or a production release. Frontend
wiring, supplier state controls, legacy adoption, attachments and broader approved
expense work remain. Canonical V3 and frontend sources are unchanged. No remote
push, PR, deployment or external bank connection was performed.
