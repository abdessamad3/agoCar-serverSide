# Phase 2.14 — explicit scoped rental confirmation (verified)

[Increment 2.15](phase-2-rental-alternatives.md) adds advisory alternatives and
price differences; changing accepted agreements still needs its revision workflow.


POST `/api/reservation/{id}/confirm` requires expectedVersion, acceptedPriceId,
customerDecisionId and a reason (1–1,000 characters). It confirms only an owned,
workspace-managed pending request with an accepted agreement and current customer
approval. The server chooses status, scope, actor and amount; body prices/statuses
and scope overrides are rejected.

## Authority and evidence

Current active membership and rental.confirm, rental.view, customer.view,
vehicle.view, pricing.view, policy.view and rental.follow_up_view are required.
Confirmation defaults to owner/manager/employee with explicit denial precedence.
It is distinct from editing a request, recording calls or granting customer
validation. A platform role does not add tenant authority.

The latest explicit customer decision is selected by server record ID under a
current row lock. It must be the supplied decision and approve the supplied
current accepted price. A later decline blocks an old approval even when its
claimed call time is backdated. Information/no-answer notes do not themselves
replace explicit approval. Follow-up GET now supplies latestDecision independently
of page size, so clients need not infer it from the first history row.

The source's customer/vehicle, local instants, locations and saved base rate must
still match the immutable accepted snapshot. Retired vehicles are refused;
maintenance does not automatically block under the approved default behavior.
Current minimum days and advance notice are checked without recalculating the
agreed price. A timezone change requires explicit agreement review. The current
preparation interval is checked in both directions against confirmed/in-progress
bookings. Invalid/ambiguous V1 local dates remain subject to 2.12's limitations.

## Transactions, concurrency and retries

Account, agency, membership/assignment, company policy, source, evidence and
vehicle locks follow the existing scoped write order. Latest decision and
availability use locking current reads, including inside an older repeatable-read
transaction. The agency/vehicle locks serialize competing confirmations; a
second conflicting pending request receives 409 and is not auto-cancelled.
Requests from other agencies, missing or archived relations remain inaccessible.

Immutable confirmation evidence references the accepted price and customer
call, retains actor/scope/reason, current policy snapshot and source/resulting
versions, and restricts deletion of those parents. The rental's total becomes
the saved accepted amount, with zero payment collection. New vehicle, seasonal
or hourly prices do not reprice it. Proof insertion, total/status/version changes
and the compact activity event commit or roll back together. Downgrade and the
legacy reset refuse to discard evidence.

An exact authorized retry (original version, evidence IDs and reason) returns
the saved confirmation without another event, repricing or rerunning today's
eligibility rules against an already-confirmed agreement. Changed inputs or an
inconsistent confirmed record return 409. Permissions and source access are still
revalidated on retries. Missing versions return 428 and unsupported input 422.

## Lifecycle, reads and release boundary

ReservationLifecycleManager owns the transition through a narrow method requiring
persisted confirmation evidence in an active transaction. The workspace version
marker remains present and advances: unconverted legacy handover, cancellation
and status synchronization paths remain blocked. Price acceptance alone cannot
call this transition. The normal legacy transition matrix is otherwise unchanged.

Scoped rental reads report confirmed and permitted evidence; financial viewers
can see the agreed total/payment status, while accepted terms keep their existing
quote-view permission boundaries. No payment, receipt, invoice, vehicle lifecycle
synchronization or global notification is created. Fleet date availability uses
the new confirmed booking without marking a future booking as today's vehicle
state. Existing V1 agreements and historical prices are untouched.

Conflict alternative suggestions, needs-alternative projection, agreement
revision, cancellation/refunds, handover/return, operational call writes,
notifications/entitlements and frontend confirmation remain pending. These
remaining workflows must retain their own safeguards before production cutover.


## Verified result

Expanded focused verification passed **51 tests / 240 assertions**, including
committed booking/decision/version/confirmation changes against an older
repeatable-read snapshot, exact retries, audit rollback, competing requests,
current preparation/minimum/advance checks, default nonblocking maintenance,
source/authority substitutions and retained legacy lifecycle boundaries.
Full backend regression passed **664 tests / 1912 assertions**, exit 0, after
**83 migrations / 428 SQL statements** were replayed on the disposable test DB.
Schema/storage preflights passed. The local development migration applied four
SQL statements; development schema validation and container lint passed.

After the environment resumed, the existing development DB/API containers were
started without recreating their volumes. The interrupted migration launch had
not produced a log and was checked before retrying. Frontend and original V3
specification are unchanged. No remote push or production deployment occurred.

Logs: `/workspace/phase-2-logs/rental-confirmation-final-focused.log`,
`rental-confirmation-full.log`, `rental-confirmation-dev-start.log`,
`rental-confirmation-dev-migration.log`, `rental-confirmation-dev-schema.log`,
`rental-confirmation-dev-container.log`.


Increment 2.17 adds a scoped unpaid pre-delivery cancellation path and frozen
optional fee assessment; see [rental cancellation](phase-2-rental-cancellation.md).
Paid cancellation/refunds and fee approval/posting remain pending. Earlier limits
in this document describe its original increment.
