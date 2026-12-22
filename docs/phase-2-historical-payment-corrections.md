# Phase 2 increment 2.32 — historical payment correction scope

Payment amount correction and full mistaken-entry void retain the confirmed
agency as their authority boundary. Archiving a customer, vehicle or rental does
not hide its retained payment evidence from that agency. A vehicle transfer
within the same company does not move the receipt, correction history, outgoing
booked difference or paid-total cache to its new agency.

WorkspaceHistoricalPaymentSource resolves the retained confirmation, parent and
customer agency, and the vehicle's current company. It temporarily disables the
soft-delete filter only for this internal lookup and restores its original state
on success and failure. Writes refresh locked source relationships and recheck
scope after resolving current user/membership/assignment authority. Source
receipt, current accepted agreement, payment history and account ledger still
undergo the existing integrity checks. Reads of correction/void history use the
same original-agency boundary.

The vehicle's new agency gains no access to old financial evidence, even when
the same user has assignments at both agencies. Changed parent/customer agency,
foreign-company transfers and mismatched confirmation/receipt relationships
fail closed. No permission, new collection, actual refund, account transfer,
contract change or archive reversal is implied. Regular rental/payment creation
endpoints keep their existing active-source rules.

Corrections after delivery/return or cancellation, excess-backed corrections and
nonzero credit/cash fee allocation remain separate pending work. No schema change or
production cutover.

## Verification

Compatibility verification passed 88 tests / 1236 assertions. Final historical
scope guards passed 27 tests / 461 assertions, including archives, same-company
transfer, legacy-null parent agency, wrong selected agency, foreign company,
altered parent/customer/confirmation, current locks against older repeatable-read
snapshots, and restoration of both enabled and disabled soft-delete filter states
after success/failure. Corrected amount, retained price snapshot, original agency,
single payment, exact retries and corrected void/account balance are asserted.
Development schema validation and container lint passed. No new migration or full
fresh-schema replay. Final full regression passed 1245 tests / 8385 assertions,
exit 0, zero errors/failures/skips. Dedicated test database/schema, public PHP
entrypoint and private document storage preflights passed. Logs/JUnit are retained
under /workspace/phase-2-logs/historical-payment-*. Frontend and original V3 unchanged.
No remote push, deployment or bank operation. Phase 2 remains incomplete.
