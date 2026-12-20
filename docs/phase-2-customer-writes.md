# Phase 2.4 — scoped customer creation and editing

Historical scope of 2.4; [increment 2.5](phase-2-customer-documents.md) subsequently
converts private customer document operations. Other pending work remains pending.

POST `/api/client` and PUT `/api/client/{id}` now use a dedicated workspace
writer after platform activation. Both require explicit X-Company-ID and
X-Agency-ID, persisted agency membership and the corresponding `customer.create`
or `customer.update` permission. Defaults are owner, manager and rental employee;
accountants/mechanics require an explicit grant. Denials take precedence. A
write permission does not itself grant customer viewing or financial reporting.

The server assigns the selected agency and authenticated creator. Body fields
cannot set IDs, agency/company, creator, timestamps, deletion state or roles.
Only declared profile fields are accepted. Creation requires a nonblank name;
other existing profile fields are optional. Updates are partial; omitted fields
are preserved. Strings have database-aligned limits and dates must be valid
YYYY-MM-DD calendar dates. Invalid input is rejected before mutation.

Writes lock/refresh the acting account and selected agency, refresh membership
and assignment, then resolve authority again inside the transaction. Existing
customers must belong to that exact agency, and updates lock/refresh the record
and recheck ownership/deletion. Foreign, sibling-agency, archived and nonexistent
customer IDs return 404. Neither legacy global roles, the user's old bureau,
query parameters nor body values widen this context.

Customer identity constraints for CIN, passport and driving licence are now
agency-scoped composite unique indexes. This avoids a global uniqueness error
revealing or blocking an independent company/agency's customer. Checks are scoped
and include archived local records; identity conflicts return a generic 409
without foreign names or IDs. A single ALTER replaces indexes without deleting,
merging or moving any records. Downgrade refuses global uniqueness if independent
agencies now contain the same identity. Unassigned legacy records stay unassigned;
there is no implicit migration/backfill or company-wide customer sharing.

Customer mutation and its activity history commit or roll back together. History
records the actor, selected agency and changed profile fields, including the
previous and new values; unchanged profile fields are not copied into update
history. Creating different people with the same name remains allowed. The
separate name-duplicate warning/merge workflows are pending, not implemented here.

Deletion/archiving, private documents, duplicate merging, field configuration,
plan entitlements and the old financial-summary endpoint remain pending or closed
after workspace activation. Before activation the legacy write behavior remains
available. This is an intermediate local implementation, not a production release.

## Verified result

The focused write suite passed **38 tests / 135 assertions**. A no-op update
regression was then added: an unchanged profile does not advance edit time or
duplicate history. The final full suite from a recreated disposable test database
passed **344 tests / 809 assertions**, exit 0, including **39 new write cases**.
All **77 migrations / 412 SQL statements** replayed successfully; Doctrine
mapping/schema validation and the public PHP entrypoint guard passed.

Coverage includes independent identities for all three document types across
companies, database uniqueness against an additional conflicting insert, unsafe
downgrade refusal, mandatory name only, strict field/date validation, rejected
server-owned fields, partial updates, cross-agency/archived/missing targets,
explicit grants/denials, same-JWT revocation, and injected activity-store failure
rolling back both creation and editing. The previously closed-action regression
now covers deletion/documents/financial summary, with create/edit verified here.

The migration also applied to the local development database and its schema
validation passed; no records were deleted, merged or assigned new agencies.
The original V3 specification and frontend source are unchanged. No remote push,
remote CI or production deployment ran.

Task workspace logs: `phase-2-logs/customer-write-final-focused-tests.log`,
`customer-write-full-tests.log`, `customer-write-dev-migration.log` and
`customer-write-dev-schema.log`.
