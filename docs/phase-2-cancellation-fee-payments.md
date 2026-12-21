# Collection of approved cancellation fees (increment 2.25)

POST /api/reservation/{id}/cancellation-fee-payments records one actual positive
receipt allocated to an approved cancellation-fee decision. It accepts exactly
expectedVersion (current rental workspace version), feeDecisionId, requestKey
(8–80 ASCII letters/digits/underscore/hyphen), accountId, amount, explicit-offset
receivedAt and a nonempty reason (1–1000 characters). Missing version returns
428, invalid fields 422, changed/excess/inconsistent state 409 and unavailable
scoped source/account 404. Amounts above the outstanding fee are rejected until
customer-credit allocation is implemented. No negative collection is accepted.
The receipt time must have occurred and cannot predate approval/account opening.

## Authority and historical scope

payment.record plus rental/customer/vehicle/pricing/policy views is required.
Collection does not grant or require fee-approval authority, and default employees
can use the existing receiving-account selector without bank/cash balance access.
Writes refresh current user, agency, membership and assignment authority under
locks. Platform authority alone gives no tenant access. The approved decision,
cancellation, original client/car identities, company and original agency must
match. Archived customers and internal vehicle transfers do not move the fee
claim to another agency; the scoped financial lookup restores soft-delete filters
after each use. Cross-company relationships remain excluded.

## Allocation, storage and consistency

A transaction saves CancellationFeePayment evidence, a positive PAYEE Paiement
and a cancellation_fee_payment account entry. The Paiement has no reservation or
credit link: the collection settles the separate fee claim, not rental principal.
The retained evidence links that payment to its decision and account entry and
saves scope, actor, identity, reason, receipt/recording times, amount, source version
and outstanding amount after the collection.

The original fee decision terms remain immutable through the API. Only a new
collectedAmount projection changes. It is refreshed under lock and reconciled
against all scoped collection/payment/ledger records before writes. The domain
update requires persisted evidence and its expected remaining balance, so the
same proof cannot advance the projection twice. Audit failure rolls back payment,
entry, proof, collected amount and rental version together. No rental total or
principal paid cache changes. Fee income recognized at approval stays unchanged;
collection is cash receipt, not a second income event.

A request key is unique within an agency. Identical normalized retries return the
same retained evidence without cash/debt/audit duplication, even after another
fee installment advanced the source version. Its outstandingAfterCollection and
requestVersion describe that original event; read current state before a new
write. Changed reuse conflicts, revoked permission blocks retry, and concurrent
committed collections are rechecked with current reads. Each receiving account
must be local, have valid ledger history and remain within monetary limits.

GET on the same path paginates retained collections and returns the current
request version, approved fee, collected fee and outstanding debt. It requires the
same context views and either recording or financial viewing permission. Reads
use a consistent transaction snapshot and reject inconsistent projection/history.
Private/no-store responses expose no full account balance. Fee-decision and
cancellation projections now expose collectedFeeAmount/outstandingFeeDebt; their
historical debt-posted flag remains true after payment, while paymentStatus uses
the actual remaining fee balance. Customer list/detail, hasDebt and ranked debtors
subtract collections exactly once using the same scoped remaining-balance query.

## Migration and remaining work

Migration Version20261221214636 adds cancellation_fee_payment with restrictive
foreign keys/unique request and monetary links, and collected_amount default 0
on existing decisions (six SQL statements). There were no prior fee collections
to import. The decision entity's original fields have no update API; only the
collected projection is mutable. Downgrade refuses existing evidence or nonzero
balances, legacy reset preserves financial history, and test cleanup removes
collections before their referenced sources.

This records manual cash/bank receipt and initiates no bank operation. Excess or
multi-claim allocations, customer credit, fee-payment correction/refund, printable
fee-payment receipts/invoices, shared accounts, transfers, handover/return,
frontend and remaining Phase 2 work are pending. The existing refund receipt
printing workflow remains separate. No production cutover is claimed.

## Verification

Focused compatibility/feature verification passed 230 tests / 2527 assertions.
Additional current-snapshot, revocation, archive/transfer and duplicate-proof
checks passed 5 tests / 77 assertions. Full regression passed 1049 tests / 5335
assertions, exit 0. Test database schema, public PHP entrypoint and private-storage
preflights passed. Migration 90 was applied to the development database; Doctrine
schema validation and container lint both passed. No fresh-schema replay is
claimed. Logs are retained under /workspace/phase-2-logs/fee-payments-*.log.
Frontend source and original V3 specification are unchanged. No remote push,
production deployment or bank connection was performed. Whole Phase 2 is still
incomplete.
