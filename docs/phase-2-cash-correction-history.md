# Increment 2.57 — scoped cash correction history

V3's supporting financial histories now have a read-only account-level directory:
`GET /api/financial-accounts/{id}/cash-settlements/corrections`.
This supports the existing cash account section, not a new navigation destination.

Financial viewing in the selected company/agency is required. Correction/decision
permissions are not required to inspect retained financial history. The account's
complete ledger and correction evidence are reconciled before filtering, so a
filter cannot hide corrupt proof. Foreign/missing accounts share 404 behavior;
bank channels cannot be used. Archived zero-account history remains readable.
Private no-store responses expose retained correction summaries, not stored plans.

Default returns all groups, newest first. Optional filters: `settlementId`,
`actorId`, literal case-insensitive reason `search` (maximum 200 characters), and
`effect`: `all`, `reversed`, `related_zero`, `keep_settlement`. Effect describes the
settlement reversal, not necessarily a zero cash adjustment. Unknown IDs return
empty matching results; unsupported/injected filters are rejected.

`page` defaults to 1; `limit` defaults to 20 and is capped at 100. `meta.total`
and signed `totals.paymentAdjustment`, `totals.settlementReversal`, and
`totals.netCashAdjustment` use all matching groups before pagination. Totals are
exact decimal strings derived from retained receipt movements and checked against
the group's before/after balances. These are book-correction totals, not new
customer payments, actual refunds, income or operating expenses.

Verification: 12 focused tests / 239 assertions, plus 3 selected connected tests /
61 assertions; both exit 0, no errors/failures/skips. Covers effects, pagination,
filtered totals, literal search, actor/settlement filters, permissions, account
isolation, corruption despite filtering, archived history and no-write snapshots.
Container lint and dedicated-test preflights/schema validation passed. No schema,
frontend, permission-default or canonical V3 changes; no full backend run.
Counter: 6/20 after 2.57; next expected full run after 2.71, last successful full
baseline still 2.45. Evidence: `/workspace/phase-2-logs/cash-correction-history-*`.
Financial dependent-operation correction workflows, UI and reports remain pending.
