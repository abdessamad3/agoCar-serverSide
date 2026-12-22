# Phase 2 increment 2.26 — rental overpayment credit

V3 sections 8.5, 19.7, 19.123 and 19.124 retain excess as a customer liability,
not extra rental income. This increment extends the existing scoped confirmed
rental payment endpoint with optional boolean `retainExcessAsCredit` (default
false). Excess still conflicts unless this explicit choice is made. A rental
must have principal remaining; this is not a standalone customer deposit API.
Existing payment permissions and live scope/current-version checks apply.

For a rental with 600 MAD remaining, a receipt of 700 with the choice enabled
creates one actual Paiement and one positive cash/bank ledger entry of 700.
The immutable receipt records 600 allocated to principal and 100 credit. Rental
paid cache advances by 600, total/accepted price stay unchanged, and one unique
CustomerCredit links the 100 liability to that receipt and its original customer,
company and agency. It creates no additional cash entry or rental income. No
credit record is created when there is no excess. The choice is retained in
receipt retry matching; exact retries do not duplicate money, credit or audit.

Payment reconciliation checks actual receipt/ledger amounts and validates the
principal-plus-credit split; principal history and cancellation/refund due use
only the principal allocation. Existing historical payment snapshot shape is
preserved. A cancellation refund of the 600 principal leaves the separate 100
credit intact. Missing, mismatched or incorrectly scoped credit backing conflicts
on financial ledger/history review. Audit failure rolls everything back.

GET /api/client/{id}/credits shows the original agency's credit, source receipt,
rental, available amount, timestamps and paginated events. It requires related
customer/rental/vehicle/pricing views plus payment recording or financial viewing.
It exposes no account balance. Scoped raw historical reads retain access after
customer/source archive or internal vehicle transfer. Credit has no expiry;
read access does not reactivate an archived customer or allow new rentals.
Rows and total are checked in one consistent transaction snapshot. Original
receipt-scoped reads detect missing/cross-scope credit rather than inventing zero.

Migration 91 adds receipt allocated_amount (backfilled from existing amount),
retain_excess_as_credit default false and the restrictive unique source credit
table. Downgrade refuses retained credit or explicit allocation choices. Legacy
reset preserves credit history; test cleanup removes credits before receipts.

Credit use, transfer to other claims, actual credit refund, corrected payments,
multi-claim collection, credit sources from price reductions/alternative rentals,
shared accounts, frontend and remaining Phase 2 work are still pending. Credit
is not automatically applied to rentals or netted against unrelated debts.
No production cutover is claimed.

## Verification

Focused rental-payment/refund compatibility passed 164 tests / 2241 assertions.
Final credit, related-permission and migration/backfill checks passed 29 tests /
374 assertions. Full backend regression passed 1067 tests / 5563 assertions,
exit 0. Test database schema, public PHP entrypoint and private storage preflights
passed. Development migration 91 applied; Doctrine mapping/schema validation and
container lint passed. Migration downgrade/up backfill was exercised against an
existing receipt and retained cancellation assessment in the disposable test DB.
The initial index-name mismatch was corrected before successful validation; no
complete corrected fresh-schema replay is claimed. Logs are retained under
/workspace/phase-2-logs/customer-credit-*.log. Frontend and original V3 unchanged;
no remote push/deployment or bank operation. Whole Phase 2 remains incomplete.

## Subsequent increment 2.27

[Explicit credit use](phase-2-customer-credit-use.md) applies retained credit to
another confirmed same-customer/agency rental with agreement and independent
authority, without another cash movement. Available credit now subtracts the
reconciled use projection. Target cancellation restoration and actual credit
refund remain pending workflows.

## Subsequent increment 2.29

[Actual credit refunds](phase-2-customer-credit-refunds.md) now return available
credit through a separately authorized outgoing cash/bank operation with frozen
receipt and controlled PDF delivery. Net available balance subtracts actual
refunds independently of rental use and restoration. Nonzero credit/cash fee
allocation and corrections remain pending.
