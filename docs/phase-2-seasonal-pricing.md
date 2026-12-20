# Phase 2.8 — agency-scoped seasonal pricing

Historical scope of 2.8; [increment 2.9](phase-2-rental-policies.md) subsequently
adds configuration/delegation governance. Final pricing acceptance remains pending.

Seasonal-rule list/detail/create/edit/archive now resolve explicit company and
agency context. `pricing.view` defaults to owner/manager/accountant/employee;
`pricing.manage` defaults to owner/manager. Both also require vehicle.view so
vehicle references cannot bypass an explicit vehicle denial. Mechanics need an
explicit pricing grant. Platform and global legacy roles grant no implicit scope.

## Ownership and retained data

Rules have an explicit nullable bureau and a version. Existing rules stay
unassigned with no automatic claim/backfill. Scoped operations ignore them and
all foreign/sibling-agency rules or inconsistent vehicle links. The legacy price
resolver uses only unassigned rules; it never applies an owned agency's rule to
the old global pricing path. Before workspace activation, V1 controller behavior
remains available; the preview action always requires a workspace.

The server sets ownership. A rule may apply to the selected agency's fleet or to
one active vehicle in that agency. Input cannot move it to a different agency.
Read/search/filter/count/pagination are scoped. Deleted rules and rules attached
to foreign or soft-deleted vehicles are not exposed. Physical vehicle deletion
is restricted while referenced, preventing SET NULL from silently turning a
vehicle-specific rule into an agency-wide rule. Use archival rather than erasing
vehicle history. Bureau deletion is likewise restricted. Downgrade refuses to
remove scope/version history while owned rules exist, including archived ones.

## Mutation and calculation

Writes refresh account/agency/membership/assignment and rule under locking current
reads, preserving committed state even with older repeatable-read snapshots.
Update/archive require expectedVersion (428 missing, 409 stale). No-op updates do
not advance it or duplicate history. Changes and before/after activity share one
transaction; audit failure rolls back create/edit/archive. DELETE archives the
rule and retains the row. A rule for one vehicle takes priority over an agency
rule. Active date ranges are inclusive; overlaps at the same agency/vehicle scope
are rejected. Inactive rules may overlap but activation rechecks conflicts.
Ambiguous manually inserted rules at the winning scope make preview return 409.

Input uses bounded labels, strict calendar dates, a fixed/percentage adjustment,
a canonical signed decimal string (or integer), optional owned vehicle and bool
active flag. Scientific notation, floating JSON money, excess decimals, invalid
calendar/NUL dates and unknown authority/version fields are rejected. This avoids
silently losing precision before the server receives a decimal amount.

`GET /api/tarif-saisonnier/preview/{vehicleId}?date=YYYY-MM-DD` returns an owned
vehicle's base/effective daily prices and matching rule/version. Percentage math
uses integer cents and quotient/remainder division to avoid intermediate overflow;
the final daily amount rounds half up to cents and discounts floor at zero. Values
outside supported decimal storage limits are rejected. Fixed adjustments use the
same bounded integer cents. No existing reservation or vehicle rate is rewritten.

## Release boundary

This endpoint is explicitly preview_only. It does not accept a final rental price,
change a saved request quote, confirm a reservation, create a charge/payment,
cancel conflicts or implement final hourly/grace/season-crossing/discount/tax
rules. The 2.7 requests retain their base-only provisional snapshot until a later
reviewed pricing workflow explicitly approves a price. Existing rental snapshots
remain unchanged when seasonal rules change. Final price approval must revalidate
owned sources, versions, settings and rules under the reservation/vehicle locks.

The original V3 specification remains the source for final business behavior;
frontend integration, plan/feature entitlements, company pricing settings,
confirmation/call/conflict workflows and the remainder of Phase 2 are pending.
No production rollout or data ownership reassignment is included in this increment.

## Verified result

The focused suite passed **33 tests / 88 assertions**. Final full backend
regression from a recreated disposable DB passed **451 tests / 1215 assertions**,
exit 0. All **79 migrations / 414 SQL statements** replayed, with mapping/schema
and public/private-storage preflight checks passing. The local development
migration, schema validation and container lint passed as well.

Coverage includes agency defaults versus vehicle precedence, foreign/sibling/
unassigned/corrupt links, scoped counts/search, rejected ownership/input, equal-
scope overlap, version/no-op/archive behavior, permissions/live revocation,
implicit platform-role denial, integer-cent rounding/overflow, preserved rental
price snapshots, audit rollback for all mutations, physical-delete widening
prevention, downgrade refusal and a two-connection stale-snapshot regression.

No existing pricing rule was assigned an agency, and no reservation/vehicle
price was rewritten by the migration. The original V3 specification and frontend
source remain unchanged. No remote push, remote CI or production deployment ran.

Workspace logs: `phase-2-logs/seasonal-pricing-final-focused.log`,
`seasonal-pricing-full.log`, `seasonal-pricing-dev-migration.log`,
`seasonal-pricing-dev-schema.log`, and `seasonal-pricing-dev-container.log`.
