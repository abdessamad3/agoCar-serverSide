# Phase 2.7 — scoped pending reservation requests
[Increment 2.12](phase-2-preparation-availability.md) applies the same preparation interval to pending request writes.


Historical scope of 2.7; [increment 2.8](phase-2-seasonal-pricing.md) subsequently
adds scoped seasonal catalogue/preview. [Increment 2.10](phase-2-rental-quote-preview.md) adds a separate policy/seasonal booking candidate. Final price approval remains pending.

POST `/api/reservation` now creates a workspace-managed **pending request**.
PUT `/api/reservation/{id}` edits only these requests, not legacy/confirmed/
delivered/closed reservations. This deliberately does not turn on confirmation,
payments or automatic conflict cancellation. The remaining reviewed workflow
must be completed before production release.

## Authority and ownership

Both company/agency headers and current active membership are mandatory.
`rental.create` and `rental.update` default to owner, manager and rental employee;
accountants/mechanics require explicit grants. Creating/editing a request also
requires customer.view and vehicle.view for selecting its related records.
Explicit denials win, and platform/global legacy roles do not bypass membership.

The source reservation, selected customer and selected vehicle must belong to the
same permitted agency. Deleted, foreign and sibling-agency records are rejected;
explicit reservation bureau conflicts are rejected. The server assigns agency,
creator, timestamps, pending status, zero posted total/paid amount and version.
Neither body IDs for authority nor query-supplied bureau/company IDs can move it.
Changing an owned request's customer or vehicle only binds another active record
inside that exact agency. The original creator/agency remain unchanged.

A transaction rechecks membership using locking current reads under the same account-before-agency lock order
as provisioning, then locks and refreshes the source/relations. Activity records
and request mutation commit or roll back together. An injected audit failure is
tested for both creation and editing. No global user notifications are broadcast.

## Version and input contract

Creation requires positive integer clientId/voitureId, valid absolute dateDebut/
dateFin and a positive interval. Dates accept YYYY-MM-DD or local ISO datetime
with minutes/seconds. Optional lieuLivraison/lieuRetour are bounded text fields.
Other fields are rejected, including status, final total, price override, paid
amount, payment method, accessories and second-driver input until their separate
scoped policies/workflows exist.

A nullable `workspace_draft_version` column marks the new unpriced requests; old
records remain null without backfill or reassignment. A new request starts at 1.
Editing requires `expectedVersion` (428 if missing), compared under the row lock;
a stale version gives 409. Changed profiles advance the version and record the
before/after activity. Locking refresh/source reads use the latest committed row
even when a transaction already has an older repeatable-read snapshot. A no-op preserves its timestamp/version/history. Downgrade
refuses to discard this marker if any managed requests exist.

## Price, conflicts and lifecycle

A request's **posted total and paid amount stay 0.00**. They are not charges,
receipts or customer debt; no payment record is created. The response labels a
separate provisionalPricing quote as review_required/base_rate_only. It snapshots
the vehicle's base daily price and uses bounded integer-cents arithmetic and
24-hour ceiling days, not final V3 hourly/grace/seasonal/discount billing.

Editing dates/locations/customer preserves the saved provisional daily price even
if today's vehicle price changed. Selecting another owned vehicle snapshots that
vehicle's base price. Unscoped global seasonal rules are not consulted. Applying
scoped seasonal pricing, hourly settings, minimum durations, booking lead times,
accessories, discounts or a final price requires the later reviewed workflow;
this provisional quote must never be shown as an accepted final invoice.

Read responses expose draftVersion and pricingStatus; posted financial fields
are suppressed for these unpriced requests. Editors/creators and financial
viewers can receive the labeled provisional quote instead, within their permitted
context. A central ReservationLifecycleManager guard rejects leaving review while
the draft marker remains, including old confirm/hand-over/cancel transitions.
The later workflow must explicitly finalize/release that boundary; it is not a
way to confirm an unpriced zero-total rental through a legacy endpoint.

A confirmed/in-progress overlapping booking, including legacy status aliases,
returns 409 under the vehicle lock; adjacent periods remain nonoverlapping.
Other pending requests can overlap and none is silently cancelled. Approval,
conflict recommendations, employee call/validation and cancellation remain
separate pending work. This stage is not a complete confirmation concurrency
solution; future confirmation must use compatible vehicle locking and revalidate
all rules atomically. Maintenance/compliance does not silently block entry of a
pending request; sold/archived/decommissioned vehicles are rejected. Configurable
blocking and final handover checks are still separate work.

Before workspace activation, legacy controller behavior remains available for
legacy records; existing operational records are not migrated into this draft
path. The new controller cannot edit a request with posted charges/paid amounts
or payment history. The same locking refresh is applied to customer/document writes; platform
provisioning also reads authoritative roles with a locking current read inside a
transaction. Two-connection regressions cover both stale draft versions and
committed platform-role revocation. Root UI, frontend integration, entitlements, field settings,
final pricing/confirmation and the remainder of Phase 2 are not complete.

## Verified result

The expanded focused run passed **130 tests / 502 assertions**, covering draft,
platform provisioning, customer and document writes. Final full backend regression
on the locking-read implementation passed **418 tests / 1127 assertions**, exit 0,
including **39 new request/version cases**. Fresh disposable DB replay passed
**78 migrations / 413 SQL statements**; mapping/schema and public/private-storage
preflights passed. The development migration, schema validation and container
lint also passed. No production account or request was created.

The first full run found an archived-customer lazy-loading failure; the source
lookup now joins/scopes active relations before editing, and subsequent runs
passed. Two independent DB connections verify that an older repeatable-read
snapshot cannot overwrite a committed draft version or reuse a revoked platform
role. Current locking refreshes also harden existing customer/document writers.

Coverage includes foreign/sibling bindings and sources, uneditable operational
records, posted/paid state, stale/missing versions, no-op updates, quote snapshots
versus changed vehicle prices, exact integer money/overflow, unscoped seasonal
rules, pending overlap without cancellation/debt, confirmed overlap and adjacency,
retired versus maintenance vehicles, permission denials/live revocation, rejected
status/money/authority/child fields, audit rollback and guarded downgrade.

Workspace logs: `phase-2-logs/reservation-drafts-locking-focused.log`,
`reservation-drafts-final-locking-full.log`, `reservation-drafts-dev-migration.log`,
`reservation-drafts-dev-schema.log`, and `reservation-drafts-dev-container.log`.
Earlier focused/full logs are superseded where corrections followed. The original
V3 specification and frontend source are unchanged. No remote push, remote CI or
production deployment occurred.
