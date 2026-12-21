# Phase 2.11 — explicit accepted booking-price snapshots (verified)

[Increment 2.16](phase-2-agreement-revisions.md) retains multiple accepted versions behind an explicit active link. The single-price boundary below describes the historical 2.11 checkpoint.


[Increment 2.13](phase-2-rental-follow-ups.md) adds separately permissioned
staff-written customer decisions bound to the saved price. Confirmation remains pending.


POST `/api/reservation/{id}/accept-price` requires expectedVersion, the complete
reviewedQuote returned by pricing-preview, and a nonempty reason (max 1,000
characters). Its result is accepted_pending_confirmation. This is staff price
acceptance, not a claim that a customer was called/signed/approved, and not a
confirmed booking, invoice, receipt or debt.

## Review and authority

The 2.10 review permissions still apply, plus rental.price_accept (owner, manager,
employee defaults; explicit denials win). Scope, active account/membership,
relations and permissions are checked again under the existing lock order.
The preview now includes customer/vehicle IDs, dated local instants and pickup/
return locations, so accepting an obsolete source or location is also refused.

The server recalculates from its own records and compares the entire candidate,
including policy versions, applied rule versions and saved base price. JSON
object key order is irrelevant; scalar types and list order remain strict.
Client-supplied totals, policy changes, statuses and authority fields cannot
replace server values. A changed candidate/version or failing minimum-duration/
advance check returns 409; missing version is 428. A fresh review is required.
Availability/preparation and employee/customer validation remain unchecked and
must be completed atomically in the future confirmation workflow.

## Saved evidence and replay

One read-only ORM acceptance per reservation stores a snapshot, scope IDs,
original actor, acceptance time and reason. A unique reservation key and
RESTRICT foreign key protect its relationship; downgrade and the legacy reset
refuse to discard evidence. Actor/scope IDs in the evidence are scalar so user
or agency archival does not erase historical attribution. The ORM entity has no
mutation setters; a future revision workflow must retain the original evidence.

Acceptance, advancing the pending request version, and the agency activity event
share one transaction. Audit failure rolls everything back. A retry with the
same reviewed snapshot, original expectedVersion and reason returns the saved
acceptance without inserting another event or repricing against today's rules.
Current authority/ownership is still required on retries. Different decisions
cannot replace an accepted price through this endpoint.

The request remains pending with its lifecycle marker, zero posted total/paid
amount and no payment creation. Ordinary draft edits and new pricing previews
are refused after acceptance. The existing central lifecycle guard still blocks
confirmation/handover/cancellation until their scoped workflow is implemented.
No reservation, vehicle status or competing request is auto-cancelled.

## Read behavior and integration boundary

Scoped rental list/details show accepted_pending_confirmation. Authorized list
responses show only a compact accepted-price summary; details expose the saved
snapshot, so a long rental is not repeated in full on every list row. Showing
accepted evidence additionally requires customer.view, vehicle.view, pricing.view,
policy.view and the existing financial-view/editor quote entitlement. Explicit
relation/settings denials hide the evidence instead of leaking nested IDs or
policy values. The old base-only estimate is omitted for accepted requests.

Legacy agreements and vehicle base rates are untouched. This increment does
not persist a customer validation, release the lifecycle guard, post revenue,
confirm availability, enable price overrides or integrate the frontend. A later
confirmation must consume the accepted snapshot and revalidate source/version,
preparation-aware availability and the approved call/alternative workflow.
Revision/unacceptance also requires its dedicated history-preserving workflow;
this endpoint deliberately does not silently unlock an agreement for editing.


## Verified result

Focused coverage passed **106 tests / 349 assertions**, including committed
policy/acceptance changes against an old repeatable-read snapshot, exact retries,
revoked authority, nested data denials, stale/tampered candidates, audit rollback,
retained lifecycle boundary and downgrade/reset refusal. Initial test response
unwrapping errors were corrected before that passing run. Migration 81 applied
successfully to test and development DBs (2 SQL statements). Mapping/schema and
development container lint passed. The interrupted fresh-test-DB recreation did
not produce a log and is not claimed as a fresh replay. Full backend regression passed **553 tests / 1543 assertions**, exit 0. No further code changes followed that run.

The activity event references the immutable snapshot and stores a compact
summary, actor/reason and before/after versions, avoiding a second copy of every
priced daily unit. Frontend and original V3 specification are unchanged.


Logs: `/workspace/phase-2-logs/price-acceptance-verified-focused.log`,
`price-acceptance-full.log`, `price-acceptance-dev-migration.log`,
`price-acceptance-dev-schema.log`, `price-acceptance-dev-container.log`.
No remote push, production deployment or frontend integration was performed.
