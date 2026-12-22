# Scoped rental collections and account allocation (increment 2.21)

POST /api/reservation/{id}/payments records one actual collection against one
confirmed workspace rental and one current-agency cash/bank account. Required
fields: expectedVersion (positive integer, missing returns 428), requestKey
(8–80 ASCII letters/digits/underscore/hyphen), accountId (positive integer), amount
(positive exact decimal), receivedAt (past/present explicit-offset ISO timestamp)
and reason (1–1000 characters). Extra fields or invalid types return 422.
The receipt time cannot precede the receiving account's opening.

## Authority and receiving account privacy

Recording requires payment.record, rental.view, customer.view, vehicle.view and
pricing.view in the selected company/agency. Live account, agency, membership and
assignment state is rechecked under locks. The receiving account must belong to
that agency/company; shared/cross-agency collection is not yet supported. Default
employees can record payments without report.financial_view.

GET /api/financial-accounts/receiving-options requires payment.record and returns
only paginated account IDs, names and kinds. It exposes no opening amounts,
balances, actors or ledger histories. Full account reads still require financial
viewing. GET /api/reservation/{id}/payments requires the same related-record views
and either payment.record or report.financial_view, returning retained paginated
payment evidence within that rental's scope. Responses are private/no-store.
The workspace boundary explicitly permits these controller methods.

## Atomic recording and exact retries

The source must retain a matching scoped confirmation and accepted agreement,
including current source identity/geometry and agreed total. Existing payment
rows must all have matching scoped receipt/ledger evidence, and their exact sum
must match montantPaye. Legacy, archived, negative, changed or otherwise
unreconciled history returns 409 instead of being collected again.

One transaction creates a PAYEE Paiement, a positive rental_payment ledger entry
and immutable RentalPaymentReceipt evidence linking payment, account/entry,
reservation, accepted price and confirmation. It saves actor, scope, original
client/car, actual receipt time, recording time, amount, source version, remaining
amount after that payment and reason. The paid cache and workspace version
advance once; the rental total, status and accepted price do not change. Audit
failure rolls everything back, including the initial persisted payment row.

The account ledger records actual collection, not a second rental revenue event.
The initial supported channels are cash and staff-recorded bank transfer; there
is no bank connection or automatic verification of receipt. Cash and bank
balances remain separate. Partial or full payment lowers the existing customer
debt once. A request key is unique across rentals within an agency. Identical
retries normalize money/UTC offsets and return the saved evidence even after
another payment advances the rental version; changed reuse conflicts. That
response's outstandingAfterPayment/requestVersion describe the original payment,
not the latest rental state. Fetch the current rental/payment list before a new
write. Live permission revocation still blocks a repeated request.

## Ledger integrity

FinancialAccountLedger now validates opening plus linked positive rental payment
entries and aggregates each current page in batches. It checks account/entry/
receipt scope, unique opening amount/time, payment/receipt/entry amounts, source
link, receipt dates and payment state. Unlinked or inconsistent entries return
409 rather than altering the displayed balance silently. Locking aggregates use
current reads even in a transaction with an older snapshot. Account-opening
retries after collections retain one opening entry and show the current balance.

## Deliberate execution limits

Each collection is bounded by that rental's remaining amount. Excess collection
returns 409 until the customer-credit ledger/allocation workflow is implemented;
no value is dropped or silently counted as extra income. Multi-rental allocation,
customer-credit use, checks/cards, refunds, payment corrections/cancellation,
fee-debt collection, shared-bank access, transfer pairs and printed receipts are
pending. RentalPaymentReceipt is internal retained evidence, not a PDF receipt or
an implementation of print limits. Paid cancellation remains blocked on the
unpaid route; its existing financial preview can now review newly recorded
advances without recording a refund. Frontend integration remains pending.

Migration Version20261221174007 adds rental_payment_receipt with unique agency/
request, payment and ledger-entry links, and RESTRICT references to all retained
sources. Setup/reset and downgrade refuse to discard this evidence; test cleanup
deletes receipts before ledger entries, payments and source records. Account
balances and all stored amounts remain bounded by existing monetary limits.

## Verification

Focused payment/account/cancellation/customer compatibility suite: **151 tests /
998 assertions**, exit 0. Full backend regression: **931 tests / 3590 assertions**,
exit 0. Coverage includes partial/full allocations, employee balance privacy,
normalized and delayed retries, permissions/revocation, current committed payment
and source-version changes against an older snapshot, ledger/history refusal,
paid cancellation preview compatibility, preserved prices and audit rollback.

Development migration 88 applied (seven SQL statements); schema validation and
container lint passed. Test schema, public PHP entrypoint and private document
storage preflights passed. No new fresh-schema replay is claimed. The interrupted
development migration launch had no log and was not counted; the subsequent
migration and validation completed successfully. Frontend and original V3 are
unchanged. No remote push or production deployment occurred.

Logs: `/workspace/phase-2-logs/rental-payments-focused.log`, `rental-payments-full.log`,
`rental-payments-dev-migration.log`, `rental-payments-dev-schema.log`,
`rental-payments-dev-container.log`.


Increment 2.22 adds [reviewed paid cancellation](phase-2-paid-cancellation.md)
for positive, fully scoped collections. It retains the exact refund due and fee
difference without moving funds. Actual refunds and paid-fee decisions remain
pending; earlier limits describe the original increment.

## Subsequent increment 2.26

[Explicit excess credit](phase-2-customer-excess-credit.md) now permits a confirmed
rental's actual receipt to exceed its remaining principal when the caller opts
to retain excess. Actual receipt/account entry remain singular, principal paid
uses only the allocation, and the excess is a separately retained customer
liability. The default rejection of unreviewed excess remains. Multi-claim
allocation and credit spending/refund are still pending.

## Subsequent increment 2.30

[Full mistaken payment void](phase-2-rental-payment-voids.md) cancels an ordinary
confirmed pre-delivery receipt with separate authority, retained correction
evidence and compensating booked-ledger entry. No actual refund is recorded.
Only active receipts enter new cancellation/refund snapshots, and fully voided
collections can follow the reconciled unpaid cancellation/fee review workflow.
Excess-backed and later operational corrections remain pending.

## Subsequent increment 2.31

[Atomic payment amount corrections](phase-2-payment-amount-corrections.md) retain
the original payment and an ordered before/after chain while adjusting only the
booked difference. Effective paid totals, full voids and subsequent refunds use
the verified corrected amount. Excess-backed and later operational settlements
remain guarded.
