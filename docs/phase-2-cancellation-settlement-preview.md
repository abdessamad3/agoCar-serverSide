# Cancellation financial preview (increment 2.18)

`POST /api/reservation/{id}/cancellation-preview` takes exactly expectedVersion
(positive integer) and initiator (customer/company), with selected company/agency
headers. Missing version returns 428, unknown fields or malformed values 422,
stale/ineligible records 409 and unavailable tenant records 404. Responses are
private/no-store. The route is explicitly allowlisted after workspace activation.

This advisory endpoint reviews confirmed workspace agreements before delivery.
It reuses cancellation's current authorization, relationship, source-version,
accepted-agreement geometry and confirmation checks under transaction locks.
Pending requests, existing cancellations, legacy records and delivery/return
evidence are excluded. It does not save a cancellation or financial movement.

## Confirmed cancellation authority correction

V3 decision 141 requires owner/manager defaults for cancellation of a confirmed
reservation. rental.cancel_confirmed now implements that separate permission.
An employee can still cancel an eligible unconfirmed unpaid request, but needs
an explicit platform grant to cancel a confirmed request. The same check applies
to retained cancellation retries, so a later denial prevents replay. Declaring
company-initiated cancellation additionally requires rental.cancel_company.
The preview also requires report.financial_view; viewing the calculation does not
grant payment.refund. Root has no implicit tenant authority.

This corrects increment 2.17's employee default for confirmed cancellations.
Cancellation authority is independent from recording an actual refund.

## Recorded payment reconciliation

The preview reads payment rows using current locking reads. It checks active
payee rows with nonnegative exact-cent amounts against the reservation's recorded
paid total. Archived, unsettled, unsupported negative/refund history, sum overflow
or a mismatch require reconciliation. In those cases the collected, retained,
refundable and difference amounts are null; it does not invent a refund amount
from the reservation's paid cache alone. No full payment notes or actor identity
are exposed by this calculation.

For a clean recorded balance the frozen cancellation policy gives:

- retainedFromAdvance = min(fee, recorded collected funds)
- refundableAmount = max(0, collected funds minus fee)
- feeDifferencePendingReview = max(0, fee minus collected funds)

Example: 300 paid and 100 fee means 100 potentially retained and 200 refundable.
With 500 fee, 200 is pending review; it is not posted debt. Company cancellation
uses zero fee and therefore shows the full reconciled advance as refundable.
Old snapshots retain historical defaults; changing current settings does not
change the accepted agreement's fee. All amounts are MAD exact-decimal strings.

## Execution boundary

advisoryOnly is true; executionAvailable, cancellationRecorded, feeDebtPosted and
cashRefundRecorded are false. financialReviewRequired stays true. These amounts
are a review proposal, not a saved entitlement or proof that cash moved. Even
clean reconciled history does not verify an external bank balance. A subsequent
write must recheck authority, current payment history and source state; a rental
version alone is insufficient to detect payment changes.

The existing cancel action continues to reject all recorded-payment cases. Paid
cancellation execution, fee approval/waiver/posting, actual refunds, cash/bank
accounts and entries, receipts and frontend integration remain pending. No new
migration is required; the 85-migration schema is unchanged. Phase 2 remains
incomplete and workspace cutover is not production-ready.

## Verification

Focused cancellation, settlement, fee and workspace boundary suite passed
**107 tests / 582 assertions**. Full backend regression passed **814 tests /
2731 assertions**, exit 0. Development schema validation and container lint
passed. Test schema, public PHP entrypoint and private storage preflights passed.
The first focused run found a test fixture column-name error; it was corrected
before the passing focused and full runs. The interrupted launch without a log
was not counted as an executed verification.

Logs: `/workspace/phase-2-logs/cancellation-settlement-verified-focused.log`,
`cancellation-settlement-full.log`, `cancellation-settlement-dev-schema.log`,
`cancellation-settlement-dev-container.log`. No migration, frontend change,
remote push or production deployment occurred. Original V3 unchanged.


Increment 2.19 adds [explicit unpaid fee approval/waiver](phase-2-cancellation-fee-decisions.md)
and separate fee debt in scoped customer reads. This applies to retained unpaid
confirmed cancellations only; paid cancellation/refunds and fee collection or
post-approval correction remain pending. Earlier limits describe the original
increment.
