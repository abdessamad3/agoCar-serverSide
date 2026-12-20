# Phase 2.12 — preparation-aware fleet availability and pending requests (verified)

Fleet date filters and pending-request creation/editing now share the same
preparation-aware interval check. With the default 60 minutes, a scheduled return
at 10:00 permits the next start at 11:00 inclusive. A request ending before a
later booking must also leave the preparation interval before that booking.
Preparation is nonbillable and is independent of lead time and late-return grace.

## Scoped policy and reads

Effective platform/company/agency preparation uses current delegation bounds;
retained revoked overrides are ignored. Zero permits adjacent periods. The policy
API now reports partially_integrated and names the two preparation consumers;
it does not claim that all billing/confirmation rules are enforced everywhere.

A single agency-scoped booking query checks the complete requested interval,
then availability filters/counts/pagination apply. Only confirmed/in-progress
statuses (including V1 aliases) occupy the fleet; pending/accepted-but-unconfirmed,
cancelled and deleted reservations do not. Other agencies and inconsistent
explicit booking-agency links are excluded as in the prior scope boundary.
No booking/customer IDs or policy configuration are exposed by this check.
Mechanics with vehicle.view can use the fleet filter without receiving policy
settings or needing rental/customer viewing permission.

## Time and concurrency

The V1 database stores naive local datetimes. These are interpreted in the
current company timezone. Preparation uses elapsed minutes, including DST jumps.
A bounded database envelope (preparation plus two offset-change days on either
side, clamped to years 1000–9999) limits candidates; exact instant comparisons
follow. Large valid preparation settings do not produce invalid SQL dates.

Nonexistent or repeated requested local clock times are rejected with 400:
V1's date input cannot disambiguate repeated instants. Existing repeated booking
times are interpreted conservatively from earliest possible start to latest
possible end. Invalid existing times within the candidate envelope mark that
vehicle unavailable pending review. An offset-aware storage/input migration is
still required before production can support both repeated-clock occurrences.
Changing timezone does not rewrite legacy wall times or recover missing offsets.

Pending writers revalidate membership and lock the effective policy before their
source/vehicle checks. Availability uses locking current reads inside the same
transaction, so an old repeatable-read snapshot cannot miss a committed booking
change. An overlapping/preparation conflict returns 409 without creating a request
or activity entry. Fleet GET remains a read-only advisory snapshot; final
confirmation must acquire compatible locks and repeat the current check.

## Preserved behavior and remaining work

No existing confirmed reservation, price, agreement or vehicle status is changed.
No automatic conflict cancellation or maintenance blocking is introduced.
Accepted requests remain frozen under 2.11 and pending requests can overlap each
other. The old base-only draft estimate and separate accepted-price evidence
are unchanged. No migration is needed.

Scoped final confirmation, employee/customer call validation and alternatives,
preparation-aware public booking/frontend integration, return/mileage billing
and the rest of Phase 2 remain pending. The price preview's unchecked requirements
still include availability because it does not perform a locked final confirmation.


## Verification

The initial focused suite passed **79 tests / 286 assertions**. Full backend
regression passed **575 tests / 1590 assertions**, exit 0, including the new
committed-booking/old-snapshot regression. The final focused run passed **81 tests / 290 assertions**, additionally
covering fixed timezone aliases without transition tables. Schema/storage checks
and development container lint passed; the existing 81-migration schema is
unchanged. Frontend and original V3 specification are unchanged. No remote push
or production deployment occurred.

Logs: `/workspace/phase-2-logs/preparation-availability-focused.log`,
`preparation-availability-full.log`, `preparation-availability-final-focused.log`,
`preparation-availability-dev-container.log`.
