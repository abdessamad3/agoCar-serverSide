# Phase 2.6 — agency-scoped fleet and reservation reads
[Increment 2.12](phase-2-preparation-availability.md) adds preparation-aware whole-period fleet availability.


Historical scope of 2.6; [increment 2.7](phase-2-reservation-drafts.md) subsequently
adds explicitly unpriced pending requests. Other operational actions remain pending.

Converts GET `/api/voiture`, `/api/voiture/{id}`, `/api/reservation` and
`/api/reservation/{id}` after workspace activation. Both company and agency
headers are mandatory, with current persisted membership and explicit permissions.
`vehicle.view` defaults to owner/manager/accountant/employee/mechanic; `rental.view`
defaults to owner/manager/accountant/employee. An explicit denial wins, and global
platform/legacy administrator roles grant no company membership or implicit data.

Query-supplied bureau/company IDs cannot widen the selected scope. Search, filters,
counts, sorting and pagination all apply within that agency. Detail responses for
foreign, sibling-agency, deleted and nonexistent records return 404. Legacy APIs
keep their previous behavior before platform workspace activation.

## Fleet and date availability

The fleet list starts with every permitted vehicle, before optional user filters.
It supports search, stored status, fuel, bounded pagination and whitelisted sorting.
The response contains basic vehicle attributes, its stored status, image reference
and base daily rate. It omits purchase prices, financial summaries, unrelated
staff/relations, lifecycle/compliance/oil internals and the global seasonal-rate
resolver. Those features need separate scoped conversion; this is not a final
vehicle detail screen or an authoritative seasonal-price quotation.

`dateDebut`/`dateFin` must both be supplied as valid dates/local ISO datetimes, with
end strictly after start. The optional `availability=disponible|reservee|all`
filter uses the whole interval and runs before pagination/counting. It considers
nondeleted confirmed/in-progress bookings on the selected agency's vehicles,
including existing French/English status aliases. Pending/cancelled bookings do
not occupy the car. Adjacent intervals are nonoverlapping. A conflicting explicit
reservation bureau is excluded. A booking attached to an owned car still reserves
that car even if its customer relation is inconsistent; no customer identity is
returned through fleet availability.

This is booking occupancy only, not approval to rent, a concurrency-safe booking
commit, a final buffer policy, or implementation of all maintenance/manual-block
rules. Damage/maintenance is not silently made blocking by this read conversion.
Date filtering does not synchronize lifecycle state or write any status/history.

## Reservation relationships and fields

The vehicle must belong to the selected agency. An explicitly populated reservation
bureau must agree; null legacy reservation bureau is scoped through its vehicle.
The linked customer must be null or an active customer explicitly in that agency.
Foreign/inconsistent/archived customer links are excluded from lists, counts,
search and details; there is no implicit sharing or repair of legacy records.

`customer.view` controls customer identity/location fields, customer search and
clientId filters. Without it the customer is null, identifying locations are
omitted, name/phone search cannot infer the customer and clientId filtering is
forbidden. The same rule applies to indirect vehicle fields/search/voitureId when
`vehicle.view` is denied. A rental viewer can still see permitted scheduling
metadata without gaining those separate entity permissions. Duplicate candidates,
identity documents, second-driver identities and global accessories are omitted
until their relationship/field policies are converted.

Reservation amounts are returned only with `report.financial_view`; otherwise the
fields are omitted with `amountsVisible:false`. This read policy is separate from
future payment-entry and individual operational-price permissions. Stored rental
`prixParJour` is returned as stored, never replaced with today's vehicle price.
These are existing operational numbers, not validation of the future V3 financial
ledger, receipt/refund or settlement definitions. List results remain bounded even
with clientId/voitureId filters.

## Remaining boundary

Create/edit/confirm/cancel/delete operations, lifecycle synchronization, seasonal
pricing, fleet finance/history, exports, images/private files and supporting
relations remain closed after workspace activation until explicitly converted.
The frontend workspace picker/screens, feature entitlements, field configuration,
security flows and wider Phase 2 implementation are still pending. No schema
migration, data reassignment, automatic reservation cancellation, frontend change,
remote push or production deployment is part of this increment.

## Verified result

The new operational suite passed **19 tests / 100 assertions**. Earlier boundary
regressions passed **43 tests / 160 assertions**; their unconverted-operation
assertions now target still-closed expense/payment/user APIs instead of the newly
converted fleet/reservation reads. The final full backend suite passed
**379 tests / 985 assertions**, exit 0. Doctrine mapping/schema checks, both
public/private-storage preflights and development container lint passed.

Coverage includes counts/search/pagination, query-context overrides, sibling and
foreign agencies, soft deletion, complete-period availability before pagination,
back-to-back/pending/cancelled/in-progress reservations, invalid date ranges,
conflicting customer/bureau/duplicate references, indirect customer/vehicle
permissions and search inference, financial fields across agency role changes,
stored rental prices, platform-role isolation, live revocation, missing headers,
absence of lifecycle/activity writes and continued denial of unconverted writes.

The first focused run had one test-fixture setter-chain error; it was corrected
before the passing final runs. No production regression is left unresolved.
Frontend source and the original V3 specification are unchanged. No database
schema migration, remote CI run, remote push or production deployment occurred.

Task workspace logs: `phase-2-logs/operational-reads-final-focused.log`,
`operational-reads-full.log`, `operational-boundary-smoke.log`,
`operational-reads-dev-container.log`, and `operational-reads-dev-start.log`.
