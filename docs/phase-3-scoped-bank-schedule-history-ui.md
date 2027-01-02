# 3.84 — Preserved bank table versions separate from current repayment

Frontend 189b02736b83daaa5023ae69139d2912048c947b backup/frontend-3.84 verified.
Known current financing detail mounts on-demand paginated historical bank-table metadata.
Read authority remains vehicle.view plus financial viewing OR explicit schedule management,
selected company/agency only. Validate owning financing ID, descending distinct versions,
scoped fresh version source and exact known listed version; reject unsupported pagination,
foreign identities, invalid tables and ambiguous rows. Whitelist historical bank metadata.

Opening a retained version displays the exact original dates/amounts, total, reason, actor,
recorded time and original registration. An absent declared purchase/down-payment basis stays
unknown. Label the view historical; do not copy a historical table total into current debt,
recalculate repayment, declare closure or emit a financial update. A legitimate zero table
contains no invented installments. Native version detail deliberately has no current repayment
or top-level payment flags; validate its identity/table instead of requiring current-read shape.

Shared typed integrity/visibility helpers now validate current and historical bank tables
without inventing source IDs. Parent current table/payment state remains unchanged during
history reads. Temporary disable preserves loaded history; source/context/destruction cancels
private requests and clears data. Phone/tablet tables scroll in accessible bounded regions.

70 clean Chrome cases passed including current bank/vehicle regressions and actual nested
historical table integration;4 native history/update/scope/grant cases58 assertions passed.
Evidence bank-schedule-history-ui / ui-contract (.xml/.log/.exit). Production build
bank-table-history-production-build passed with existing legacy stylesheet/CommonJS warnings.
No native/schema/full regression/deploy/API restart. Next3.85 reviewed bank financing creation,
exact bank-provided rows or repeating amounts, independent management grant and no payment.
