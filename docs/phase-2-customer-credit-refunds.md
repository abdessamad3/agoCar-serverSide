# Phase 2 increment 2.29 — actual customer credit refunds

POST /api/client/{clientId}/credits/{creditId}/refunds records one actual full or
partial credit refund. It requires payment.refund independently of cash recording,
credit use or restoration, plus scoped customer/rental/vehicle/pricing/policy views.
Current credit version, request key, positive amount, outgoing agency account,
explicit-offset actual refund time, reason and confirmedActualRefund=true are
mandatory. The amount cannot exceed net available credit or recorded outgoing
funds. Refund time cannot predate credit creation, account opening or the current
credit events. No external bank action is initiated.

The selected company/agency/customer and current authority are checked under locks.
Archived customer/source records remain refundable in their original agency;
vehicle transfer does not move the liability. Cross-agency accounts and unrelated
customers/credits are unavailable. Delegated refund staff need no global account
balance visibility; existing refund-options provides safe account selection.

One immutable CustomerCreditRefund retains credit, original customer/scope, actor,
source version, amount, historical available balance, dates, reason, account,
negative Paiement/ledger links and frozen receipt snapshot. The payment has no
reservation or loan-credit link. No rental price, principal paid/version cache,
income or expense is changed. Refunds update refunded_amount and advance the
credit event version, separately from net used_amount. Exact normalized retries
return original evidence, including after later refunds; changed reuse conflicts
and revoked authority blocks retry. Audit failure rolls all financial state back.

Credit reconciliation now validates an ordered use/restoration/refund stream,
including actual negative payment/entry backing and receipt identity. Availability
is original credit minus net rental use minus actual refunds. A later cancellation
can restore only the previously used credit, preserving amounts already refunded.
Account ledger reconciliation recognizes the distinct outgoing credit-refund kind.
Missing/mismatched source, entry, snapshot or cached projection conflicts rather
than inventing a remaining balance. List and history responses use a consistent
transaction snapshot, explicit scope and pagination without account balances.

Receipt rendering must succeed in the refund transaction, using the existing
Dompdf renderer with escaped fields and remote/PHP disabled. The document labels
customer credit and its original receipt, not a fictitious rental cancellation.
Only JSON evidence is stored, not duplicate PDFs. GET on refunds lists receipt
metadata. POST /{refundId}/receipt renders the saved snapshot and audits requested
PDF delivery. Existing platform refundReceiptPrintLimit applies (default one;
configurable finite limit or unlimited); extra delivery requires receipt.extra_copy
and a reason. GET /{refundId}/receipt-history exposes scoped actor/time/limit/reason
records. Record/retry/preview do not silently consume print allowance or repeat
money; delivery requests count independently and cannot control external PDF copies.

Migration 94 adds refunded_amount default zero and restrictive refund/receipt-access
tables. Downgrade and legacy reset preserve evidence. Existing receipt backfill
checks now unwind/replay 94 around 93/92/91 in the disposable test database.

Pending: nonzero fee allocation for credit-funded cancellations, payment/price
corrections, excess/multi-claim/cross-agency allocation, other credit sources,
shared accounts, handover/return, frontend and remaining Phase 2 operations.
No production cutover.

## Verification

Focused credit compatibility passed 102 tests / 1719 assertions. The final
current-event time guard passed 1 test / 17 assertions: refund date validation
uses the reconciled locked event rows, not a separate older-snapshot aggregate.
Ownership isolation regression passed 12 tests / 39 assertions after central API
fixture cleanup was extended to maintenance/violation tables; interrupted earlier
test runs had left vignette actor links attached to reused fixture user IDs.
Full regression then passed 1141 tests / 6925 assertions, exit 0, with fail-fast
error/failure options. Test database/schema, public PHP entrypoint and private
storage preflights passed. Development migration 94, schema validation and
container lint passed. Existing receipt backfill exercised down/up around
94/93/92/91; no complete fresh-schema replay claimed. Logs retained under
/workspace/phase-2-logs/credit-refund-*.log. Frontend and original V3 unchanged;
no remote push/deployment, bank connection or outbound communication.
Whole Phase 2 remains incomplete.
