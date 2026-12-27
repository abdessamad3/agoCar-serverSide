# Phase 2 increment 2.48 — scoped expense-list filters

Approved V3 destination 23 and retained V1 expense-list date/category/search
behavior are the requirement source. This increment completes read filters on the
existing expense list and supplier balance detail. It adds no destination, money
write, schema migration, role grant, cross-agency report or frontend change.

## API behavior

`GET /api/expenses` accepts `dateFrom`/`dateTo` (YYYY-MM-DD), `vehicleId`,
`category` and `search`, alongside existing `supplierId`, payment `status`
(all/unpaid/partial/paid), page and limit. Supplier detail at
`/api/expenses/suppliers/{id}` uses the same filters; the path supplier wins over
a conflicting query supplier ID. The selected company/agency headers still define
scope. No date/category/vehicle/search restriction applies by default.

Dates are inclusive calendar days in the effective selected workspace timezone.
The lower bound is local midnight; the upper bound is the next local midnight,
exclusive, converted to UTC. A day may therefore be 23/24/25 hours. One-sided
ranges work. Invalid/reversed/noncanonical dates, malformed IDs and oversized text
are rejected instead of silently widening results. Report day support is bounded
to the existing SQL date range (years 1000–9998, leaving room for next midnight).

Category matches expense category; search matches category, description or the
supplier name frozen with the expense. Search wildcards `%`, `_` and `!` are
literal characters, using parameterized escaped LIKE expressions. Searching after
a supplier rename can still find the original expense label. Bank fees use their
canonical transfer reason/category/date for predicates, then the existing ledger
proof validates their expense projection. Inconsistent cache values cannot hide
an otherwise matched fee and its reconciliation error.

The result's totals, count and pagination all use the same matched set. Exact
amount/paid/outstanding/operating-cost totals cover all matched rows, independently
of the requested page. Payment status is filtered only after retained payment
review, and cost retains VAT classification rules. Expense filters never alter
expense definitions, paid totals, payments, account entries or attribution.

## Authorization and source consistency

Financial viewing remains required. An explicit vehicle filter additionally
requires vehicle viewing, preventing an aggregate predicate from exposing a
masked vehicle association. Without that permission ordinary expense rows remain
visible with vehicle IDs hidden. Vehicle filtering uses retained attribution, not
the current agency of the vehicle: same-company vehicle transfers do not move old
expenses. Foreign/nonexistent vehicle IDs return the same empty scoped result.
Supplier lookup remains selected-agency scoped, including historical archives.

The internal clock read exposes only the timezone needed for date interpretation,
not policy configuration or editable bounds; policy-view permission is not added
as an accidental requirement for financial viewing. Registered records use their
retained definition fields for predicates and existing batched evidence review.
Fee rows also include their date, description and null vehicle metadata in both
list and detail, without exposing shared-bank balances or changing original fees.
Existing archival/integrity rules are preserved; this does not make an invalid
archived bank-fee projection acceptable.

Query predicates run before record loading, payment evidence and cost calculation;
review remains batched rather than one query per record. Totals and rows are read
within the existing transaction snapshot. Unconverted specialized/legacy expenses
remain outside this converted list pending their provenance/conversion workflow.
Cross-agency aggregation, exports, UI integration and broader reports remain.

## Verification

Initial focused checks passed 21 tests / 267 assertions, exit 0. Initial affected
checks passed 177 tests / 1195 assertions, exit 0. Final affected verification
passed 181 tests / 1238 assertions, exit 0, zero errors/failures/skips. Coverage
includes null-byte date rejection, 23/25-hour daylight-saving days, canonical fee
predicates despite cache corruption, filtered VAT/payment totals before pagination,
literal/case-insensitive search, supplier-path scope, vehicle privacy and historical
attribution, and existing expense/attachment/supplier-profile/state workflows.
The 501-expense supplier balance used ~29 SQL statements (limit below 80).
Dedicated test DB/schema/public PHP/private customer storage preflights passed.
Development mapping/schema and container lint passed without a migration.
Logs/JUnit: `/workspace/phase-2-logs/expense-filter-*`.

This is functional change 3/6 after full baseline 2.45 / 7e09aad (1628 tests /
10480 assertions). No full backend run here. Canonical V3 and frontend are unchanged;
no remote push/PR/deployment or production data change.
