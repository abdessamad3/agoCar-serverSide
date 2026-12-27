# Phase 2 increment 2.46 — supplier archive and reactivation

V3 destination 23 and retained V1 supplier management remain the requirement
source. This increment converts the existing soft archive into scoped, auditable
archive/reactivation actions without deleting historical financial records.

## API and permissions

- `POST /api/expenses/suppliers/{id}/archive`
- `POST /api/expenses/suppliers/{id}/reactivate`
- `GET /api/expenses/suppliers/{id}/state-history?page=1&limit=20`
- Supplier list: `GET /api/expenses/suppliers?status=active|archived|all`.
  The default remains active, preserving previous supplier-list behavior. Search,
  pagination, counts and selected company/agency scope apply to each status.

State writes require `expectedVersion` (the supplier's **stateVersion**, separate
from profile `version`), 8–80 character `requestKey`, and a nonempty `reason`.
Unknown fields are rejected. Missing version returns 428; stale version, unchanged
state or conflicting request-key reuse returns 409. Responses retain actor,
company/agency, before-state source version, action, resulting status and time.
Supplier creation/list/balance DTOs add `stateVersion` and `status` metadata.

Financial viewing permission is required. State writes additionally require
`supplier.state_manage`; under V3 decision 168 this newly specified operation has
no default roles, including owners/accountants. Platform-controlled explicit
grants and denials apply. Profile editing and expense recording permissions do
not imply state authority, and state authority does not grant either operation.
Current user/membership/agency authority is checked again under established locks.

## Financial preservation and evidence

Archiving prevents using the supplier in a new expense, without cancelling any
old expense, forgiving a liability or adding a cash movement. Existing outstanding
supplier balances remain visible and can be paid through actual account payments.
Reactivation permits new expenses again; historical expense labels stay frozen.

Each action persists immutable state proof and advances a separate state cache
atomically with the audit log. Exact retries return the original event after later
reactivation/archive/profile changes, subject to current authority. No-op or stale
new requests cannot create another state proof. Historical state reads work for
archived suppliers and paginate newest-first.

Creation provenance, state sequence/versions, scope and current archived timestamp
are checked before state changes. Profile history/edits and expense supplier source
lookups also check retained state evidence. Tampering with an archived supplier's
cache cannot enable a new expense. Audit failure rolls back state, version and
proof together. Contact version and state version advance independently.

Legacy unowned or foreign suppliers are hidden. Legacy owned suppliers without
workspace creation provenance, and old archives without retained state evidence,
require review before archive/reactivation through this API. Old archived-source
financial reads/payments and creation/profile retry compatibility are preserved;
old archive timestamps are not silently adopted as new proof. The supplier list
shows scoped cached status without one history query per row; action/source
validation reconciles evidence before posting or changing state.

Migration 108 (`Version20261222180000`, 3 SQL) adds the restricted supplier state
proof table and version default 1. It preserves supplier contacts, ownership,
original creation data and old archive timestamps, and refuses downgrade if state
proof or an advanced state version exists. Legacy setup/reset safeguards include
the new evidence table. No automatic legacy adoption or physical supplier deletion.

## Verification and remaining work

Initial focused checks: 21 tests / 162 assertions, exit 0. Expanded affected
verification passed 134 tests / 763 assertions, exit 0, zero errors/failures/skips.
Coverage includes actual settlement after archive, reactivation, original retries,
independent state/contact permissions and versions, scoped list filters, strict
inputs, legacy provenance refusal, cache/history corruption, audit rollback,
committed archive/revocation/scope changes overriding an older snapshot, migration
replay/refusal and existing expense/profile/setup paths. The 501-expense supplier
balance used ~27 SQL statements (limit below 80). Dedicated test DB/schema/public
PHP/private document preflights passed. Development migration (3 SQL), mapping/
schema validation and container lint passed.
Logs/JUnit: `/workspace/phase-2-logs/supplier-state-*`.
This is functional change 1/6 after full baseline 2.45 / 7e09aad (1628 tests /
10480 assertions). No full backend regression is run for this increment alone.

Frontend wiring, legacy supplier adoption/review, attachments, specialized expense
sources, corrections/refunds, broader reports and other recorded V3 work remain.
Canonical V3 and frontend sources are unchanged; no remote push/PR/deployment.
