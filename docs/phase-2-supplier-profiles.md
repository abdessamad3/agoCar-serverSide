# Phase 2 increment 2.44 — versioned supplier contacts

Approved scope: V3 destination 23 (expenses/suppliers), supporting supplier
management retained from V1, and decision 173. This increment edits the four
basic contacts of suppliers registered through the scoped expense workflow.
It does not complete the whole supplier or expense module.

## API and authority

- `PUT /api/expenses/suppliers/{id}` replaces `name`, `phone`, `email`, `address`.
  Name is mandatory; omitted/null/empty optional contacts clear to null. Input is
  strictly limited to those fields plus `expectedVersion`, `requestKey`, `reason`.
  Missing version returns 428; stale version, no change or changed key reuse 409.
- `GET /api/expenses/suppliers/{id}/profile-history` returns the current contacts,
  current version and paginated newest-first before/after evidence. Existing
  supplier list/balance/creation DTOs now include profile `version`.
- Both require selected company/agency financial viewing permission. Editing
  additionally requires `supplier.profile_manage`. This new action defaults to
  no roles under V3 decision 168: platform-controlled explicit grants apply,
  including to owners/accountants. Expense-recording authority alone cannot edit
  contacts; contact authority alone cannot create/pay an expense.
- Ownership and current permissions are rechecked under the established write
  locks. Agency/company separation, explicit denials and archived-source rules
  apply. Platform identity has no implicit tenant business access.

## Retained evidence and compatibility

Each edit persists an immutable supplier/company/agency/actor/reason/time proof,
with source version and before/after contacts, then advances the supplier cache.
Original creation data and expense supplier-name snapshots remain unchanged.
No expense amount, payment, liability or bank/cash entry is rewritten.
Exact edit retries return their original event after later edits or archival;
current authority is still required. An original creation retry returns the same
supplier with its current profile/version, without another supplier row.
New edits on archived suppliers are rejected; financial readers can read history.

Unowned/cross-agency/cross-company suppliers remain hidden. Legacy owned suppliers
without retained workspace creation provenance require review rather than silent
adoption. History and edit reconcile creation, the contiguous change chain and
current contacts/version; inconsistent evidence is rejected. Audit failure rolls
back the contact cache, version and proof together.

Migration 107 (`Version20261222170000`) adds one proof table (unique source version
and agency request key, restricted supplier FK) and default profile version 1.
It preserves existing ownership/contact values and refuses downgrade if evidence
or an advanced profile version exists. Test resets and the legacy client setup
protection include this proof table.

## Verification and boundary

See `/workspace/phase-2-logs/supplier-profile-*` for focused/affected logs and JUnit.
Focused initial verification: 24 tests / 145 assertions, exit 0. Expanded affected
verification: 88 tests / 446 assertions, exit 0, zero errors/failures/skips. This
includes committed profile retries/stale versions, permission revocation and agency
moves against an older database snapshot, audit rollback, history/cache corruption,
archive retries and legacy provenance. The existing 501-expense supplier balance
stayed within its query bound (~25 SQL statements, limit below 80). Dedicated test
DB/schema/public PHP/private document preflights passed. Development migration
(3 SQL), mapping/schema validation and container lint passed. This is functional change 5/6 after the last full backend
baseline (2.39 / df9a36d, 1464 tests / 9449 assertions). No full backend run here.

Frontend integration, supplier lifecycle actions, legacy adoption, attachments, specialized expense sources, expense/payment
corrections/refunds and broader reports remain pending. No V3 requirement change,
remote push, PR or deployment is included.

Increment 2.45 extends these same scoped profiles with the retained V1 contact
names, city, ICE, bank details and notes. See `phase-2-supplier-extra-fields.md`
for the complete replacement payload and compatibility with old evidence.
