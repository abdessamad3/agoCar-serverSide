# Increment 2.61 — local days in the cancellation-fee report

V3 financial-report periods: GET /api/workspaces/cancellation-fees now accepts
optional dateFrom/dateTo in strict YYYY-MM-DD format using the effective
company/agency policy timezone. End dates include the whole local day; UTC bounds
are derived from local midnight and next local midnight, preserving DST changes.
Either endpoint may be omitted. The response then adds calendar with the supplied
local dates and resolved timezone, without exposing policy internals.

The existing explicit-offset from/to interface and unfiltered response shape
remain compatible. Mixing local-date parameters with either explicit-bound
parameter returns 422, even if that parameter is empty. Client timezone overrides,
impossible/reversed/array/empty dates are rejected. Shared calendar validation
supports years 1000–9998. Existing from/to validation stays unchanged.

Filtering applies to event recognition time: retained advances on cancellation,
approved/waived differences on the decision date. Matching summaries include all
filtered rows before pagination; income, waivers and cash collection stay separate.
All six underlying viewing grants and company/agency scope remain required.
No new permissions, schema, money/history/audit writes or frontend changes.
Canonical V3 unchanged. No PDF/Excel endpoint is added to this fee report here.

Verification: 16 focused/affected tests, 212 assertions, exit 0, zero errors,
failures or skips. Includes SQL-level start/end boundaries across both 23-hour
and 25-hour days, one-sided ranges, totals before pagination, no financial/audit
writes, invalid/ambiguous filters, six permission denials, agency separation,
legacy explicit-offset periods and unchanged approval/waiver income recognition.
Dedicated-test preflights/schema and container lint passed. Logs/exits/JUnit:
/workspace/phase-2-logs/fee-report-calendar-*.

No full backend regression: scheduling counter 10/20 after 2.61; next expected
after 2.71, last successful full baseline 2.45. Wider operational correction
flows, remaining V3 scope and frontend remain pending.
