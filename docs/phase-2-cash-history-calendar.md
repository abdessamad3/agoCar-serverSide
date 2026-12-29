# Increment 2.59 — correction-history calendar filters

Both GET /api/financial-accounts/{id}/cash-settlements/corrections and
/corrections/export accept optional dateFrom/dateTo (strict YYYY-MM-DD).
Days use the effective company/agency rental-policy timezone resolved on the
server; a client timezone parameter is rejected. The response calendar identifies
that timezone and chosen bounds. The PDF prints the same period and timezone.

Bounds include the whole local first/last day. Internally the end is the next
local midnight, exclusive, converted to UTC after calendar arithmetic so daylight
saving changes retain 23/25-hour days. Either bound can be omitted. Invalid,
impossible or reversed dates return 422. Supported years are 1000 through 9998.
Filtering precedes matching totals and pagination; unfiltered requests retain all
dates. Full account proof is still reconciled before filtering. Existing view,
export, tenant and account restrictions remain enforced. No financial/audit writes
or stored report files; report timestamps remain explicitly UTC.

Verification: 16 focused/selected connected tests, 137 assertions, exit 0, zero
errors/failures/skips. Covers DST boundaries, leap dates, one-sided bounds,
company-local versus UTC dates, matching PDF/JSON totals, invalid/client timezone
inputs, existing permissions/pagination and no-write snapshots. Dedicated-test
preflights/schema and container lint passed. Evidence is retained outside Git in
/workspace/phase-2-logs/cash-history-calendar-* (including JUnit).

No schema, frontend or canonical V3 changes. Full backend regression deferred
under the user's 20-change cadence: 8/20, next expected after 2.71. Last successful
full baseline remains 2.45. Operational correction extensions, wider V3 features,
frontend integration and large/Excel exports remain pending.
