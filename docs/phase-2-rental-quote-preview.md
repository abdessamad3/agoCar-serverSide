# Phase 2.10 — policy and seasonal booking-price review (verified)

Historical 2.10 boundary: [increment 2.11](phase-2-price-acceptance.md) adds explicit
staff acceptance and saved evidence; confirmation remains pending.

POST `/api/reservation/{id}/pricing-preview` takes only expectedVersion. It reviews
an existing, agency-owned, unpriced pending request; it never posts a charge,
collects money, confirms/cancels a booking, changes a vehicle status or rewrites
an existing agreement. Missing versions return 428, stale versions 409. Unknown
fields, body prices and scope overrides are rejected. Foreign/missing sources
share a 404. Responses are private/no-store.

## Authority and consistency

Selected company/agency context and current active membership are required, with
rental.view, rental.update, customer.view, vehicle.view, pricing.view and
policy.view permissions. Denials win. A platform role adds no implicit agency
access. Account, agency, membership, assignment, company/policies, source request,
vehicle and applicable seasonal rules use locking current reads. The consistent
preview transaction checks saved request versions and payment history, including
old repeatable-read snapshots and cached ORM entities. No preview or audit rows
are inserted. Policy reads do not create default records.

Effective platform/company/agency values are resolved using 2.9 delegation,
including ignoring retained but revoked/out-of-bounds overrides. The result
includes their sources and company/agency versions. These are response snapshots,
not a persisted accepted agreement or a reusable authorization token. A later
acceptance must revalidate current versions, availability and authority.

## Calculation

The saved request base daily rate is used; changing today's vehicle price does
not silently change it. Each full daily unit uses the season at that unit's
start, without splitting at midnight. Only active, nonarchived rules for the
selected agency and current vehicle/default scope apply. Vehicle-specific rules
outrank agency defaults; ambiguous winning rules return 409. Unassigned V1 rules,
sibling and foreign agencies are excluded. Applied rule IDs/versions/adjustments
appear with each priced unit.

Daily boundaries retain the original local start clock in the effective company
timezone, including 23/25-hour DST days. Every boundary is anchored to that first
clock, so a missing local boundary does not shift subsequent days. Existing
naive request dates are interpreted as company wall time. A nonexistent supplied
local time is rejected; the V1 naive date schema cannot distinguish both
occurrences of a repeated clock time. An instant/offset-aware date migration
remains necessary before a production workflow can promise that distinction.

Booking extra hours use their own platform switch/rate, independently from late
return charging and grace. Full days remain charged when hourly charging is off.
When enabled, whole hours count; optional rounding adds one at 30 minutes
inclusive. The remainder is capped at its unit's seasonal daily price. Money
uses integer cents, half-up percentage adjustments, zero flooring and checked
storage limits. Preview calculation is bounded to 10,000 full daily units to
bound CPU/response size, including free-rate rentals.

Minimum full rental days and advance notice are evaluated independently and
reported as policy violations, without editing or cancelling the request. A
failed policy check must not be interpreted as an eligible confirmation. Even
when those checks pass, availability/preparation, employee call/customer
validation and final price acceptance remain explicitly unchecked.

## Remaining integration

The existing draft save/read provisional quote intentionally retains its labeled
base-only estimate. This new endpoint provides a separate reviewed candidate;
it is not automatically accepted. No new schema migration is needed. Persisted
accepted snapshots, price acceptance, preparation-aware availability/confirmation,
conflict alternatives/call validation, accessories/discounts, return late fees,
mileage billing, legacy data migration and frontend integration remain pending.
Phase 2 and the product are not production-ready. No remote push or deployment.

## Verification

Full backend regression passed **520 tests / 1418 assertions**, exit 0. The final
focused run passed **42 tests / 90 assertions**, including the subsequently added
payment-history regression using an older repeatable-read snapshot. The final
focused coverage also checks committed policy/season/draft changes, live permission
revocation, scoped relations/rules, unchanged saved prices/charges, payload/version
validation, exact money, rounding boundaries, daily caps, overflow/duration limits
and DST boundaries. Development container lint passed, as did schema and
public-entrypoint/private-storage checks. No schema migration was added; the
existing 80-migration database remains aligned. Frontend and original V3 spec
are unchanged.

Logs: `/workspace/phase-2-logs/rental-quote-preview-full.log`,
`rental-quote-preview-final-focused.log`, `rental-quote-preview-dev-container.log`.
