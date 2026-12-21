# Phase 2.9 — versioned rental-policy governance (verified)
[Increment 2.12](phase-2-preparation-availability.md) operationally integrates preparation in fleet filtering and pending writes; the API reports partial integration.


[Increment 2.10](phase-2-rental-quote-preview.md) consumes these settings in a
read-only booking candidate; operational enforcement/acceptance remain pending.

Adds configuration-only company/agency policies, separate from the old global
ConditionsContrat singleton. Reads resolve the selected company and active agency
without creating records. Company owners may set company-wide delegated overrides;
agency managers may change only their assigned agency's overrides. policy.view
and policy.manage are independent permissions with explicit denial precedence.

## APIs and authority

- GET/PUT `/api/workspaces/rental-policy`: explicit company/agency headers. PUT
  requires scope=company|agency, expectedVersion, and values/resetKeys. Company
  scope additionally requires persisted ownership; an agency manager cannot use
  company scope even when policy.manage is granted.
- GET/PUT `/api/platform/companies/{companyId}/rental-policy`: current, active
  ROLE_PLATFORM_ADMIN checked against database authority; a nonblank reason is
  mandatory for changes. This exposes only whitelisted policy configuration, not
  customer data, bookings or account balances. No ordinary tenant membership or
  implicit support access is granted by using the platform policy endpoint.

Platform values override initial defaults. Valid delegated company overrides
then apply; valid agency overrides apply last. Responses include effective values,
field sources, both versions and editable bounds. Revoked/out-of-bounds overrides
are retained and identified as inactive, rather than silently deleted or clamped.
Restoring delegation can restore a retained override if it is permitted again.

The platform may delegate min/max bounds for minimum rental days, advance hours,
preparation minutes, late-grace minutes and excess-km price. Initially these five
fields are editable within their structural storage limits. The platform can
narrow bounds or revoke all delegation. Hour-charge switches/rates, rounding,
mileage thresholds and timezone remain platform-only. No tenant permission can
expand that delegation or edit platform-only fields through the override API.

Only explicit company-targeted platform changes are implemented here. Global and
plan/future-client templates, bulk changes, entitlements and their impact preview
remain later platform administration work. No scope=all request is accepted or
silently interpreted as a company change.

## Initial values and representation

Minimum rental days=1; advance notice=0 hours; preparation=60 minutes;
late grace=60 minutes. Booking extra-hour and return late-hour charging are two
independent switches, initially off, each with its own 0.00 rate. Excess-km price
starts at 0.00; short-rental mileage starts at 250 km/day, unlimited from day 3.
The initial technical timezone is Africa/Casablanca, changeable by the platform.
Rounding initially remains off until selected by the platform; with both hour
switches off, that choice does not create hourly charges.

Days/hours/minutes remain separate fields. Configuring grace/preparation in minutes
does not enable per-minute billing. Money uses canonical exact decimal strings
or integers, never floating JSON values. Timezones must be valid IANA identifiers;
integers, booleans and bounds are checked by type and storage range. Resetting an
override restores inheritance, rather than creating a new hidden default.

## Concurrency, history and retention

Versions start at 0 for an absent record; changed records start at 1. Missing
expectedVersion returns 428; a committed version mismatch returns 409. Reads/no-op
writes do not create policy records or duplicate history. Account, agency,
membership/assignment, company and policy rows use locking current reads in a
stable order, including cached ORM entities and repeatable-read transactions.
Agency changes check the latest committed platform bounds under those locks.

Policy changes and actor/company/agency/scope/before/after/reason history share one
transaction. Audit failure rolls back both. History uses scalar scope/actor IDs
and read-only ORM mapping so archival does not erase provenance. Parent deletion
is restricted while policy rows reference it. Downgrade and the old destructive
single-client reset refuse to discard policy configuration/history. Test fixtures
reset these tables only behind the dedicated test-database guard.

## Integration boundary

Responses are explicitly configuration_only. This increment does not yet enforce
lead time, minimum duration, preparation gaps, hourly rounding/grace or mileage in
all booking/billing endpoints. It does not approve prices, confirm/cancel requests,
change existing rental amounts/dates or rewrite saved agreements. The confirmation
and final-pricing workflow must consume/snapshot the effective policy and versions,
with consistent timezone/DST and seasonal-day rules, before enabling production.

The frontend and its effective-policy/delegation controls remain pending, as do
company-plan/global templates and the remainder of Phase 2. Existing operational
records and the original V3 specification are unchanged.

## Verification

Focused policy/reset coverage passed **37 tests / 143 assertions**, including
concurrent version/delegation changes and injected audit failures. Final full
backend regression passed **479 tests / 1331 assertions**, exit 0. A fresh
disposable database replay applied **80 migrations / 419 SQL statements**;
mapping/schema and storage preflights passed. The development migration,
schema validation and container lint passed. An initial reserved SQL column
name was corrected before these passing runs; agency overrides use policy_values.

Logs: /workspace/phase-2-logs/rental-policies-final-focused.log,
rental-policies-full.log, rental-policies-corrected-focused.log,
rental-policies-dev-migration.log, rental-policies-dev-schema.log and
rental-policies-dev-container.log. Frontend source remains unchanged. No remote
push, production deployment or global/plan policy rollout was performed.


Increment 2.17 adds a scoped unpaid pre-delivery cancellation path and frozen
optional fee assessment; see [rental cancellation](phase-2-rental-cancellation.md).
Paid cancellation/refunds and fee approval/posting remain pending. Earlier limits
in this document describe its original increment.
