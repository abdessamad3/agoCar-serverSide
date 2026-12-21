# Phase 2.13 — scoped contact history and customer decision evidence (verified)

[Increment 2.14](phase-2-rental-confirmation.md) consumes the latest explicit
customer decision during scoped confirmation; the original follow-up checkpoint
below documents the boundary before that integration.


GET/POST `/api/reservation/{id}/follow-ups` lists or appends staff-written contact
records. Outcomes are no_answer, callback_requested, information,
customer_approved and customer_declined. This is written evidence, not an audio
recording, automatic telephone call, digital signature or automatic confirmation.

## Permissions, input and ownership

The selected company/agency must be active and permitted. Both actions require
rental.view, customer.view, vehicle.view and rental.follow_up_view. Recording
also requires rental.follow_up_record. Approval additionally requires
rental.customer_validate, pricing.view and policy.view. The three new permission
defaults cover owner, manager and employee; explicit denials and revocation win.
Platform roles have no implicit agency access. Separate permission grants allow
contact work without allowing edits to rental source details or staff prices.

The request, customer and vehicle must belong to the same selected agency;
foreign, missing, archived and inconsistent sources are rejected. Body fields
cannot choose the actor, company or agency. POST requires expectedVersion and
outcome; notes are optional up to 2,000 characters. occurredAt defaults to the
server clock. Explicit timestamps require a valid offset and normalize to UTC;
a call cannot be future-dated. A nextFollowUpAt must follow the call time and is
required for callback_requested. Historical calls may retain an overdue next date.

customer_approved requires an explicit acceptedPriceId matching this request's
current staff-accepted, correctly scoped price. Approval without accepted terms
is refused. A decline may be logged before price acceptance; when accepted terms
exist it is bound to them. A price reference supplied on a decision must match;
ordinary information/no-answer notes cannot masquerade as a price approval.

## History, versions and concurrency

Every record is append-only, with the actor, outcome, notes, actual call time,
next date, server creation time and resulting request version. A record advances
the pending request version without changing its vehicle, dates or price.
Repeating a stale expectedVersion returns 409 and cannot append a duplicate;
missing versions return 428. Later calls/corrections are new entries. Lists use
server record order (ID descending), not a user-supplied call date, and paginate
inside the permitted source/scope. Responses are private/no-store.

Account/agency/membership/assignment and source/accepted-price checks use locking
current reads. A stale repeatable-read transaction cannot reuse a committed
request version. The new evidence, version update and compact agency activity
event share one transaction; audit failure rolls them back together. Notes are
stored once, not duplicated in the activity payload. Downgrade and the old reset
refuse to discard history. Reservation/accepted-price foreign keys restrict
parent deletion; scalar actor/scope IDs retain attribution after archival.

## Workflow and release boundary

POST currently targets workspace-managed pending requests with no posted charge,
paid amount or payment history. GET can show retained scoped history. Legacy and
operational rental/client follow-up writes need their later dedicated conversion.
The request remains pending, the accepted price stays immutable, and payments,
vehicle states and competing requests are untouched. A customer decline is not
an automatic cancellation. Acceptance retries remain separate historical events;
a phone record cannot implicitly accept a new price.

A future confirmation must recheck current source/version and accepted terms,
then inspect the latest explicit customer decision by server record order.
A later decline must prevent reuse of an earlier approval; information/no-answer
notes do not themselves approve or reverse a decision. Approval evidence must
match the accepted price being confirmed. Preparation-aware availability must
still be rechecked under compatible locks. This increment does not release the
central lifecycle guard or implement that confirmation action.

Next dates are stored contact appointments only. Notification delivery,
automated reminders, frontend screens, alternatives and final confirmation remain
pending. No remote push or production deployment is part of this increment.


## Verified result

Focused coverage passed **50 tests / 112 assertions**, including stale replay,
current version reads against an old repeatable-read snapshot, audit rollback,
scoped sources, permission revocation, price binding, timestamp/payload validation
and retained-history downgrade/reset guards. Full backend regression passed
**617 tests / 1676 assertions**, exit 0. Migration 82 applied to test and local
development databases with 3 SQL statements; schema/storage preflights and
development container lint passed. No fresh database replay is claimed for this
increment. Frontend and original V3 specification are unchanged.

Logs: `/workspace/phase-2-logs/rental-follow-ups-final-focused.log`,
`rental-follow-ups-full.log`, `rental-follow-ups-dev-migration.log`,
`rental-follow-ups-dev-schema.log`, `rental-follow-ups-dev-container.log`.
