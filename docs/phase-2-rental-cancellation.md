# Scoped pre-delivery cancellation (increment 2.17)

`POST /api/reservation/{id}/cancel` accepts only `expectedVersion` (positive integer),
`initiator` (`customer` or `company`) and a required reason (1–1000 characters).
Use selected-company/agency headers and the current workspace request version.
Missing version returns 428; unsupported fields return 422; changed or ineligible
source state returns 409. The response is private/no-store.

## Authority and retained evidence

Live tenant membership, agency assignment and explicit denials are rechecked under
locks. Required permissions are rental.cancel, rental.view, customer.view,
vehicle.view, pricing.view, policy.view and either rental.update or
report.financial_view. Declaring company-initiated cancellation additionally
requires rental.cancel_company, defaulted to owner/manager rather than employee.
Root platform authority does not confer tenant business access.

Increment 2.18 corrects confirmed-cancellation defaults to V3 decision 141:
rental.cancel_confirmed is required for a confirmed request, including retries,
and defaults only to owner/manager. Employees require an explicit grant.
See [financial preview](phase-2-cancellation-settlement-preview.md) for the
read-only review of recorded advances; paid cancellation execution stays blocked.

Only workspace pending/confirmed requests before delivery are eligible. The
service rejects any nonzero paid amount, any payment history (including zero or
archived rows), delivery/return evidence, inconsistent confirmed agreements,
foreign/deleted relationships and stale versions. These checks use current
locking reads, including when a transaction already has an older read snapshot.

Cancellation atomically retains an immutable proof with actor, scope, reason,
source version, original status/posted total, accepted-price/confirmation links
and frozen fee assessment. The posted rental total becomes zero, status becomes
annulee and the workspace version advances. Old accepted prices, confirmation and
follow-up records remain. The workspace marker keeps legacy actions blocked.
No vehicle status, payment, bank/cash balance, refund or debt is created.
Identical retries return the retained result without a second event, subject to
live authority; changed or superseded retries conflict. Audit failure rolls back
the entire cancellation. Operational reads expose scoped cancellation evidence
without replacing the historical agreed-price proof.

## Optional frozen fees

Platform company settings add cancellationRulesEnabled (false by default),
cancellationFeeType (fixed/percentage, default fixed) and cancellationFeeValue
(default 0.00). Owners/managers may override the value only within platform
bounds; activation/type remain platform-controlled. New accepted agreements save
these values in their policy snapshot. Later setting changes do not alter old
agreements; old snapshots without these fields retain the historical zero fee.

Confirmed customer cancellations assess the frozen fixed amount or percentage
with exact-cent rounding. Company cancellations assess zero. Positive fees are
explicitly pending financial review: feeDebtPosted remains false. A pending
request with potentially positive fees in its accepted-price history is rejected
for financial review, including after revision clears the active price link.
This prevents reopening a request from silently waiving an agreed fee.

## Migration and limits

Migration Version20261221121224 adds rental_cancellation with unique reservation
ownership and RESTRICT references to retained reservation/price/confirmation
records (four SQL statements). Downgrade and legacy setup/reset refuse to erase
cancellation evidence. Test fixture cleanup deletes this dependent table first.

This increment does not implement paid cancellation/refunds, fee approval/waiver
or posting, no-show handling, post-handover termination, confirmed amendments,
handover/return workflows or frontend integration. Phase 2 remains incomplete;
workspace cutover is not ready for production deployment.

## Verification

Focused cancellation/policy/lifecycle suite: **80 tests / 392 assertions**, exit 0.
Full backend regression: **775 tests / 2476 assertions**, exit 0. Test schema,
public PHP entrypoint and private document storage preflights passed. Development
migration 85 applied (four SQL statements); schema validation and container lint
passed. Coverage includes live revocation, strict input, exact retries, retained
history, pending-fee protection, frozen rates, financial/delivery blocking,
committed changes against an old transaction snapshot and audit rollback.

Logs: `/workspace/phase-2-logs/rental-cancellation-focused.log`,
`rental-cancellation-full.log`, `rental-cancellation-dev-migration.log`,
`rental-cancellation-dev-schema.log`, `rental-cancellation-dev-container.log`.
No remote push, deployment or frontend change was performed. The original V3
specification remains unchanged.


Increment 2.19 adds [explicit unpaid fee approval/waiver](phase-2-cancellation-fee-decisions.md)
and separate fee debt in scoped customer reads. This applies to retained unpaid
confirmed cancellations only; paid cancellation/refunds and fee collection or
post-approval correction remain pending. Earlier limits describe the original
increment.


Increment 2.22 adds [reviewed paid cancellation](phase-2-paid-cancellation.md)
for positive, fully scoped collections. It retains the exact refund due and fee
difference without moving funds. Actual refunds and paid-fee decisions remain
pending; earlier limits describe the original increment.
