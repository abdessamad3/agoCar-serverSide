# Increment3.30 — company-scoped customer directory and debtor reads

Scoped customer list/detail/debtor endpoints now use WorkspaceCustomerReads and the
same permitted-agency authorities as fleet/rental reads. A company header remains
mandatory; an explicit agency header narrows access without fallback. Legacy
unscoped endpoints retain their previous path and DTO serializer. Scoped JSON is
private/no-store and varies on authentication/company/agency headers.

Each customer row uses its own agency's financial permission. Customer identity
can remain visible without balances. Debt filters and debtor ranking restrict their
source to agencies with both customer and financial view; hidden financial agencies
cannot affect counts, totals, ranking or risk counters. Activity filtering similarly
requires rental-view permission in the same agency and consistent client/car/
explicit rental bureau links. Combining filters intersects permissions within one
agency. Search, nationality and expiry predicates stay inside the permitted set.

Balances reuse the existing per-agency repository read model, including refund and
approved cancellation-fee handling. No unscoped balance query is introduced and
fees are not added twice. Debt scans use batches of500 scalar customer IDs. The
ordinary debt-filter page retains only its selected page; debt ranking retains
scalar ID/balance rows rather than all customer entities, ranks before pagination
and preserves the existing100-row pages/tie ordering/risk threshold. Positive page
numbers are bounded before scanning to avoid overflowing offsets. No financial
amount, customer field, lifecycle status or permission is changed by a read.

Verification:61 final affected cases /270 assertions passed, exit0, no errors,
failures or skips. Includes12 aggregate cases with a501-record batch boundary,
14 selected-agency cases,30 legacy debtor/refund/performance cases and5 targeted
native cancellation-fee/scope cases. Earlier14 and11-case runs overlap and are
not added. Container lint and test schema validation passed. No schema migration,
production data change, API restart/deploy or full regression. Evidence under
/workspace/phase-2-logs: aggregate-customer-final.{log,xml,exit},
aggregate-customer-lint.*. Earlier overlap reports retained separately.

This completes core customer company-read support, not advanced plan/report
entitlements, other single-agency APIs or live frontend workspace activation.
Explicit agency scope is still required for mutations and protected document
operations. The prepared frontend context/switcher/transport integration is next.
