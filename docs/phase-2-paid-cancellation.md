# Paid pre-delivery cancellation and retained refund due (increment 2.22)

POST /api/reservation/{id}/paid-cancellation-preview accepts expectedVersion and
initiator (customer/company). It verifies a confirmed scoped agreement, actual
positive workspace collections and all receiving-account ledgers under current
locks. Delivery/return evidence, stale versions and legacy/unreconciled payment
history are rejected. Generic cancellation-preview remains advisory for older
history; it cannot authorize execution on this new route.

POST /api/reservation/{id}/cancel-paid additionally requires a nonempty reason
(1–1000 characters) and the complete reviewedSettlement returned by that paid
preview. Unsupported fields return 422, missing version 428 and changed/ineligible
state 409. The server recalculates and compares the complete review, including
payment/receipt/ledger/account IDs, exact amounts, dates, policy and source
version. Object field order is irrelevant; scalar types and list order are exact.
A changed collection requires a new review. Both responses are private/no-store.

## Authority

The current selected company/agency, live membership/assignment and related-record
permissions are required, as for existing cancellation. Paid review and execution
also need report.financial_view. A confirmed cancellation requires
rental.cancel_confirmed (owner/manager defaults); company-initiated cancellation
additionally requires rental.cancel_company. There is no implicit platform tenant
access. payment.refund is deliberately independent: cancelling and recording an
amount due do not authorize or record the actual refund.

## Frozen settlement and effects

Shared WorkspaceRentalPaymentHistory now reconciles each payment, receipt and
account entry against the parent paid cache using current locking reads. All
receiving accounts are checked in stable ID order, including their retained
opening and collection ledger integrity. No legacy payment is silently assigned
to a new account.

The accepted agreement's frozen cancellation policy determines the fee:

- retainedFromAdvance = min(fee, collected funds)
- amountToRefund = max(0, collected funds minus fee)
- feeDifferencePendingReview = max(0, fee minus collected funds)

Company cancellation has zero fee and the full collected amount is due back.
Missing fields on older accepted snapshots retain their historical defaults;
changing current settings does not reprice the saved agreement.

Cancellation atomically records the existing RentalCancellation proof with an
extended immutable assessment JSON: original collected funds, reviewed payment
references, retained amount, refund due, pending fee difference and policy. It
sets the rental total to zero, cancels only this reservation and advances its
workspace version once. The original agreed total, accepted price, confirmation,
all positive collections and account entries remain retained. Collected funds
remain in the paid cache and account balance because no money has been returned.
No new collection, negative payment, outgoing account entry or extra fee debt is
created. Availability is freed from this reservation using the established
period/preparation rules without changing the vehicle's global status.

Identical cancellation retries return the retained proof without a second event;
changed reason/review or a different cancellation workflow conflicts. Live
revocation still blocks retry. Audit failure rolls back cancellation, version,
total and evidence together. The unpaid cancel route continues to reject paid
history and cannot replay a paid settlement.

## Reading the result

The cancellation proof exposes paidSettlement, originalCollectedAmount,
retainedFromAdvance, amountToRefund, refundStatus (due/none_due) and a pending fee
difference, while cashRefundRecorded and feeDebtPosted remain false.
reviewedSettlement is the historical review; its execution flags describe that
review, not a new money transfer. Financial review remains pending if a refund is
due or a fee difference needs approval. Scoped rental reads use a cancellation
settlement payment status instead of interpreting the zero rental total as a
full ordinary overpayment. Cancelled rental debt stays excluded; a pending fee
difference is not automatic debt.

## Limits and storage

The current step records cancellation and the exact refund obligation only.
Actual refund confirmation/outgoing ledger, remaining paid-fee approval/waiver,
refund receipts/print limits, customer credit use and fee-income reporting are
pending. Existing unpaid fee-decision execution remains unpaid-only; it cannot
post the full paid cancellation fee a second time. Post-delivery termination,
no-show, shared accounts, frontend and remaining Phase 2 work are also pending.
No claim of a completed refund or production-ready cutover is made.

No schema migration is needed: versioned paid settlement evidence uses the
existing immutable assessment JSON and references retained payment receipts.
The 88-migration schema remains unchanged. Existing restrictive foreign keys,
downgrade and legacy setup/reset guards continue preserving source evidence.

## Verification

Focused paid/unpaid cancellation, payment, fee-decision and settlement suite:
**180 tests / 1553 assertions**, exit 0. Full backend regression: **954 tests /
3919 assertions**, exit 0. Coverage includes zero/partial/exceeding fees, company
cancellation, unchanged funds and retained agreements, no automatic extra debt,
new payment invalidating review, complete snapshot equality, legacy/corrupt or
missing ledger refusal, delivery and scope blocks, live denial, exact retries,
audit rollback, correct scoped status and freed availability.

Development mapping/schema validation and container lint passed. Test schema,
public PHP entrypoint and private document storage preflights passed. There is no
new migration; the existing 88-migration schema is unchanged. No new fresh-schema
replay, actual refund, frontend change, remote push or deployment is claimed.
Original V3 unchanged.

Logs: `/workspace/phase-2-logs/paid-cancellation-focused.log`,
`paid-cancellation-full.log`, `paid-cancellation-dev-schema.log`,
`paid-cancellation-dev-container.log`.


Increment 2.23 adds [actual full refunds and controlled PDF receipts](phase-2-rental-refunds.md),
including linked negative payment/account entries and current derived refund
state. Earlier limits describe the original increment. Partial refunds, paid-fee
decisions, customer credit and other remaining operations are still pending.


Increment 2.24 adds [paid fee-difference decisions and management recognition](phase-2-paid-fees-income.md).
Only the remaining difference becomes approved debt or is waived; retained
advance fees are counted once. Earlier unpaid-only/recognition limits describe
the original increment. Fee collection, correction and full financial integration
remain pending.
