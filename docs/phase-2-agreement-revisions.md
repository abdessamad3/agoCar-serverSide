# Phase 2.16 — retained pending-agreement revisions (verified)

Pending-agreement revision, retained price history and renewed approval are
verified. Confirmed/paid operational amendments remain outside this increment.

## Implemented behavior

POST `/api/reservation/{id}/revise-agreement` takes expectedVersion,
acceptedPriceId, a mandatory reason and optional changes to voitureId,
dateDebut/dateFin or pickup/return locations. It targets an uncharged pending
agreement only. Confirmed/paid/legacy records require their later operational
amendment workflow. Customer, agency, actor, status and monetary fields cannot
be supplied as proposal overrides.

An authorized revision retains the old immutable accepted price, records compact
before/after geometry and actor/reason, clears only the active-price link and
advances the request version. The reservation identity, creator, zero posted
amounts and original call records remain. Same-vehicle date changes retain the
saved base rate; changing car snapshots the newly selected car's current base
rate. Explicitly opening review without geometry changes is allowed, but still
requires a new price acceptance and customer approval. No price override,
payment, refund, automatic cancellation or confirmation is performed.

The proposal must use a nonarchived, nonretired vehicle in the same agency and
satisfy current preparation-aware availability. Current membership/permissions,
versions, source/accepted geometry and payment history are rechecked under locks.
The revision event, active-link/source changes and compact activity event share
one transaction. Exact retries return the same revision only while the resulting
review state is unchanged; changed or superseded retries are refused.

rental.agreement_revise defaults to owner/manager; employees need an explicit
grant. rental.agreement_history_view defaults to owner/manager/accountant/employee.
Both require the relevant rental/customer/vehicle/pricing/policy view permissions,
and rental.update or financial view for price history. Revision additionally
requires rental.update. Explicit denials win.

GET `/api/reservation/{id}/price-history` gives paginated compact summaries with
an active flag. SQL extracts summary fields without hydrating all historical
daily-unit tables. GET `/price-history/{priceId}` gives the permitted full old
snapshot. GET `/agreement-revisions` retains the before/after trail. All are
scoped to the selected source/company/agency and private/no-store.

Accepted prices now form retained history; reservation.active_price_acceptance_id
is the explicit current link. All writers that previously inferred the current
price from a single child row now use a scoped, locking current-price helper.
Ordinary unpriced editing is no longer blocked by inactive history. Old customer
approval cannot confirm newly accepted terms: confirmation still requires the
latest explicit approval to match the active price ID.

## Migration and verification

Migration 84 is Version20261221100658. It backfills active links while the old
single-price uniqueness still holds, then enables retained history and revision
evidence. Its eight SQL statements do not change stored prices, amounts, dates
or accepted snapshots. Downgrade refuses revision history or inactive/multiple
agreements that the old schema would reinterpret.

Compatibility passed **147 tests / 522 assertions**. Final focused coverage
passed **36 tests / 213 assertions**, including live authority revocation,
committed version/revision state against an older repeatable-read snapshot,
transactional audit rollback, exact retries, scoped history and field validation.
The revised-price → refusal of old approval → renewed approval → confirmation
flow passed. A guarded actual downgrade/upgrade roundtrip preserved every field
of an existing reservation and accepted-price row on the dedicated test DB.

The previously blocked Docker execution completed successfully. Full backend
regression passed **727 tests / 2204 assertions**, exit 0. The local development
migration applied successfully (8 SQL statements); development schema validation
and container lint passed. Schema/storage preflights passed on the existing
84-migration test database. No new fresh replay is claimed for this increment.

This multi-statement upgrade needs coordinated code/migration rollout with
agreement writes paused during its backfill. No live rollout was performed.

Logs: `/workspace/phase-2-logs/agreement-revisions-compatibility.log`,
`agreement-revisions-final-focused.log`, `agreement-revisions-full.log`,
`agreement-revisions-dev-migration.log`, `agreement-revisions-dev-schema.log`,
`agreement-revisions-dev-container.log`.

## Remaining integration

Confirmed/paid agreement amendments and financial adjustments, cancellation/
refunds, handover/return, frontend selection/review screens, entitlements and the
rest of Phase 2 remain pending. After a pending agreement enters unpriced review,
its normal scoped draft-editor permissions apply until new terms are accepted.
History does not authorize reusing old customer approval or bypassing confirmation.
Original V3 specification and frontend source are unchanged. No remote push or
production deployment is part of this increment.


Increment 2.17 adds a scoped unpaid pre-delivery cancellation path and frozen
optional fee assessment; see [rental cancellation](phase-2-rental-cancellation.md).
Paid cancellation/refunds and fee approval/posting remain pending. Earlier limits
in this document describe its original increment.
