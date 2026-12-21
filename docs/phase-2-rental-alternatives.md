# Phase 2.15 — scoped pending-request alternatives and price comparison (verified)

[Increment 2.16](phase-2-agreement-revisions.md) implements pending accepted-agreement revision with retained history and renewed approval; frontend selection remains pending.


GET `/api/reservation/{id}/alternatives` provides an advisory comparison for an
owned workspace-managed pending request. It derives needsAlternative when the
current vehicle is retired, booked or lacks preparation time. It does not change
reservation status, vehicle, price, accepted evidence, calls or payments. There
is no automatic selection, cancellation or customer contact.

## Scope and permissions

rental.alternatives_view defaults to owner/manager/employee. The endpoint also
requires rental.view, customer.view, vehicle.view, pricing.view and policy.view,
plus rental.update or report.financial_view for pending-price exposure. Explicit
denials and current membership revocation win. A financial viewer may receive
an explicit read grant without rental editing rights. Platform/global roles do
not supply tenant authority.

The source, vehicle and customer must be active and belong to the selected agency;
foreign/missing/inconsistent/archived sources are rejected. Charged, paid, legacy
and confirmed records need their operational replacement workflow instead. Query
parameters cannot change scope. Responses are private/no-store.

## Availability, comparison and ordering

Candidates exclude the source vehicle, retired/deleted cars, other agencies and
cars blocked anywhere in the full interval, including preparation before/after
bookings. Pending requests do not occupy vehicles. Maintenance remains nonblocking
by default. Filtering/search/counts happen before pagination; pages default to
20 and are capped at 50. One fleet availability query and one scoped seasonal
rule batch serve the page, with no per-candidate database query.

Unaccepted references use the request's saved base price with current effective
policy/seasonal rules. Accepted references retain the immutable agreed quote;
changes to today's car price or hourly rates do not rewrite it. Accepted scope,
source geometry and timezone must still match before comparing replacements.
Alternatives use each car's current base price, current scoped seasonal units
and the existing hourly rounding/cap engine. Only active agency/default or
vehicle-specific rules apply; unassigned/sibling/foreign rules are excluded.

The response gives base daily price, full days, extra-hour summary, total, applied
rule IDs/versions and exact signed difference in MAD. Long daily-unit tables are
omitted from list cards. A negative difference means a lower estimated total;
it is not an applied discount, refund or credit. Comparison against an accepted
reference can include changed current hourly terms and therefore needs a new
agreement review. Reference policy-check fields describe its recorded estimate;
current candidate violations are shown separately and do not establish eligibility.

An unpriceable candidate stays visible with price_unavailable and a structured
issue, while other available cars keep their valid estimates. An unpriceable
reference leaves differences null, rather than inventing a zero baseline. Same
category, full-period availability/preparation and higher/lower/same total are
explanation codes, not an undisclosed optimization rule. Ordering is stable car
ID; no best-profit ranking or automatically recommended winner is introduced.

## Workflow and remaining work

The result includes requestVersion and advisory_only, requiresNewPriceAcceptance
and requiresNewCustomerApproval. Availability/prices can change after this GET;
the write/acceptance/confirmation workflows must revalidate current versions and
availability under locks. Ordinary unaccepted requests may still use their
existing scoped vehicle editor. Accepted requests remain frozen until a dedicated
history-preserving agreement revision is implemented. Prior customer approval
must not be reused to confirm a newly selected car/price.

needsAlternative is a read projection on this endpoint, not a new persisted
booking status or a batch annotation of every calendar/list row. Existing rental
lists already support selected-car/period filters for viewing competing requests.
Agreement revision, renewal of approval, frontend alternative cards, broader
operational replacements and the remaining Phase 2 work are still pending.

## Verification

Focused verification passed **27 tests / 79 assertions**: full-period/preparation
availability, scoped pagination/search, signed prices, seasonal/hourly calculation,
accepted-price retention, price issues, policy violations, authority/revocation,
retired versus maintenance behavior, and accepted source/timezone changes.
Full backend regression passed **691 tests / 1991 assertions**, exit 0. Existing
83-migration schema and storage preflights passed; no migration was added.
Development container lint passed. Frontend and original V3 spec are unchanged.
No remote push, production deployment or hosted preview was performed.

Logs: `/workspace/phase-2-logs/rental-alternatives-verified-focused.log`,
`rental-alternatives-full.log`, `rental-alternatives-dev-container.log`.
