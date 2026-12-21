# Actual cancellation refunds and controlled receipt delivery (increment 2.23)

POST /api/reservation/{id}/refunds records a staff-confirmed full refund of the
outstanding amount saved by paid cancellation. It does not initiate a bank
transfer. Required fields: expectedVersion, cancellationId, requestKey (8–80 ASCII
letters/digits/underscore/hyphen), accountId, amount, explicit-offset refundedAt,
reason (1–1000 characters) and confirmedActualRefund=true. Missing version returns
428; invalid/extra fields 422; inconsistent or changed financial state 409.

## Independent authority and source validation

payment.refund defaults to company owner only; platform delegation can authorize
other users. It does not require or grant cancellation authority. Related rental,
customer, vehicle, pricing and policy views are also required. Delegated employees
can use GET /api/financial-accounts/refund-options without seeing full account
balances. All membership/agency/assignment authority is refreshed under locks.

The source must be a retained scoped paid cancellation with a positive refund
due. The amount must equal the entire outstanding refund; partial refunds and
multiple outgoing accounts are not introduced here. Positive collection IDs,
amounts and dates must still match the saved cancellation review and gross
collection total. All receiving and outgoing accounts are validated with current
ledger reads in stable ID order. The outgoing account must have enough recorded
funds; discrepancies require reconciliation rather than a fabricated balance.
Refund time must have occurred and cannot predate cancellation/account opening.

The cancellation's historical company/agency scopes financial access. An archived
customer or later vehicle transfer does not erase the obligation. The narrowly
scoped source lookup temporarily suspends soft-delete filtering, always restoring
it, and still requires the correct cancellation, agency, client and identity.
A different agency cannot acquire the refund through the moved vehicle.

## Atomic financial record and receipt issuance

One transaction retains RentalRefund, a negative PAYEE Paiement and a negative
rental_refund account entry. Original positive collections stay unchanged. The
net paid cache decreases by the returned amount and the workspace version
advances once. A saved receipt number and immutable receipt snapshot are issued
in the same transaction; PDF rendering must succeed before committing. Audit
failure rolls back all database effects and receipt issuance. The signed account
movement is a refund, not a new expense or a second rental price adjustment.

Agency/request-key uniqueness plus unique cancellation/payment/entry links stop
double execution. Exact normalized retries return the retained record even when
outgoing funds have since decreased; they do not render/deliver another PDF,
consume a print count or create another financial event. Changed retries conflict
and revoked authority blocks replay. Payment history validation now reconciles
positive gross collections and linked refunds separately against the net cache;
old collection retries remain harmless after a refund.

RentalCancellation's original assessment remains unchanged. Its read projection
now derives refunded status, refunded amount, zero remaining refund due and actual
refund confirmation from linked evidence. The historical reviewed settlement is
still visible. No ordinary debt is recreated and no pending fee is posted by
returning money.

## Receipt viewing and copy control

GET /api/reservation/{id}/refund returns retained refund metadata and the count of
PDF requests. GET /api/reservation/{id}/refund-receipt-history paginates each
request with actor ID, UTC time, limit, extra-copy flag and reason. Viewing requires the related-record permissions and either refund
or financial viewing authority. POST /api/reservation/{id}/refund-receipt takes
refundId and an optional reason, returning a private/no-store PDF attachment.
It renders only the saved snapshot: later names, settings or prices cannot rewrite
the issued receipt. Dynamic fields are HTML-escaped; remote assets/PHP execution
are disabled; no customer signature is generated.

The receipt number is RR-{company ID}-{cancellation ID}, unique and retained; it
is not an annual invoice sequence. The receipt documents the authorized user's
statement that funds were returned. Only the compact snapshot is stored; repeated
PDF delivery does not duplicate stored PDF files.

Platform rental policy refundReceiptPrintLimit defaults to 1, accepts 1–10000 or
-1 (unlimited), and is not delegated to company/agency overrides. Its live value
controls future delivery requests. Every successful request retains actor, UTC
time, limit, extra-copy flag and reason. After the limit, receipt.extra_copy is
required (no role receives it by default), with a nonempty reason. A repeated PDF
request counts again and never repeats a refund. A failed audit/delivery render
does not consume the count. The app counts requests, not physical printer output,
and cannot prevent copying a downloaded PDF outside the app.

## Storage and remaining scope

Migration Version20261221184217 adds rental_refund and refund_receipt_access with
restrictive foreign keys and unique financial/receipt identifiers. Downgrade and
legacy setup/reset refuse to erase refund/receipt evidence; test cleanup deletes
copy requests and refunds before their sources.

Paid-fee difference approval/waiver, fee-income reporting, customer credit,
partial refunds, refund correction, multi-account payout, shared-bank access,
transfers, frontend and remaining Phase 2 work are pending. These routes record
manual confirmation; they do not contact any bank or claim production readiness.

## Verification

Final focused refund/payment/account/policy suite: **161 tests / 1505 assertions**,
exit 0. Additional receipt-history isolation check: **1 test / 18 assertions**,
exit 0. Full backend regression: **991 tests / 4485 assertions**, exit 0.
Coverage includes cash/bank full refunds, retained fees and net cache, actual
confirmation, independent delegated authority, idempotency, old collection retry,
archived customer/vehicle transfer, scoped receipt history, PDF delivery limits,
unlimited and extra-copy policies, current version/revocation/copy-counter changes
against older snapshots, and rollback of both financial and print audit failures.

Development migration 89 applied (seven SQL statements); schema validation and
container lint passed. Test schema, public PHP entrypoint and private document
storage preflights passed; no fresh-schema replay claimed. The first focused run
found one stale-owner test fixture; refreshing the fixture preceded the passing
runs. Interrupted launches with absent logs were not counted as checks. Final
development checks ran individually and completed successfully.

Logs: `/workspace/phase-2-logs/rental-refunds-final-focused.log`,
`rental-refunds-receipt-history.log`, `rental-refunds-full.log`,
`rental-refunds-dev-migration.log`, `rental-refunds-dev-schema.log`,
`rental-refunds-dev-container.log`. Frontend and original V3 unchanged; no remote
push, external bank operation or production deployment occurred.
