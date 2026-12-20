# Phase 2.3 — agency-scoped customer reads

Historical scope of 2.3; [increment 2.4](phase-2-customer-writes.md) subsequently
converts customer creation/editing. Other listed pending work remains pending.

Extends the Phase 2.2 boundary with GET `/api/client`, `/api/client/{id}` and
`/api/client/debtors`. In workspace mode both X-Company-ID and X-Agency-ID are
required and resolved against current persisted membership. Query parameters
cannot override this context. A customer belongs to its explicit agency;
a reservation link alone cannot expose another agency's customer identity.
Unassigned legacy customers are not implicitly shared or backfilled.

`customer.view` permits owners, managers, accountants and rental employees by
default. Mechanics need an explicit grant; explicit company or agency denials
win. This permission does not grant writes, document access, exports or financial
reporting. Existing legacy role names never widen workspace authority.

Financial debt fields and debt-based filters require `report.financial_view`.
Without it, the debt field is omitted rather than returned as a misleading zero;
the debtor report and debt filter return 403. With it, batched balances, the debt
filter, debtor ranking, totals and risk counts use only reservations on vehicles
in the selected agency. The active-reservation filter is scoped the same way.
Foreign and nonexistent customer detail IDs return the same 404 response;
workspace detail omits the legacy creator user ID.

Only the three listed read actions are converted. Customer creation, editing,
deletion, documents, duplicate handling and the old financial-summary endpoint
remain closed after workspace activation. The workspace picker, entitlements,
other field policies, broader financial ledger correctness, customer merge and
archive workflows are still pending; this increment is not a release.

Before workspace activation the legacy customer visibility and financial behavior
are retained. The optional agency constraint in the reservation repository must
never be omitted by a workspace financial caller.

## Verification

The corrected focused suite passed **36 tests / 146 assertions**, including
**14 new customer boundary tests** using real JWTs. The final full backend
run passed **305 tests / 673 assertions**, exit 0; Doctrine mapping/schema
validation and the public-entrypoint guard passed. No schema migration was
needed in this increment.

Coverage includes foreign and sibling agency isolation, corrupt reservation
links, counts/search/pagination, invalid context headers, balance/filter/report
scoping, refunded/cancelled/deleted reservations, owner denial, explicit grants,
financial-field omission, per-agency role differences, same-JWT revocation,
and continued rejection of unconverted writes/documents/financial summary.
Existing unconverted-operation regression assertions now target the still-closed
reservation endpoint instead of the newly converted customer list.

Task workspace logs: `phase-2-logs/customer-read-focused-tests.log` and
`customer-read-full-tests.log`. The earlier `customer-read-tests.log` contains
the superseded two assertion failures. Frontend source and the original V3
specification remain unchanged. No remote push, remote CI or deployment ran.
