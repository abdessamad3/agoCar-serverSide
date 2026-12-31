#3.47 — Scoped cash/bank account directory and actual opening UI

Frontend943deb63568aeef2020b11da7ee2095a0fdaa7fd backup/frontend-3.47 verified.
See frontend docs/scoped-financial-accounts-ui.md. Workspace navigation now exposes
selected-agency financial accounts with exact report.financial_view authority. An
account-only viewer starts there without operational grants; an aggregate financial
viewer must select an agency first. Selecting finance cancels old operational loads;
company/agency switch removes/cancels financial state. Returning to another list or
opening an existing create form closes finance. No bank connection or authority union.

Bounded search/kind/state filters and server pagination, reset on changed filters.
Each ordinary account displays its own exact server balance; no browser totals or
invented missing zero. Shared bank channels are marked selected-agency movements,
with company balance hidden and unexpected balance/opening fields discarded locally.
Missing/foreign/malformed account evidence fails closed instead of exposing balances.

Separate financial.account_open grant, explicit name/kind/actual nonnegative funds/
actual past offset opening time/reason. Opening ledger funds are not rental income.
Exact string normalization, no rounding. Frozen UUID command and explicit identical
retry after uncertainty; duplicate-click guards. Definitive rejection requires
refresh before a new opening; unverified success keeps the original retry command.
A valid retry may include later movements in its current balance, which is never
reset to opening funds. Scope/input changes erase/cancel without claiming server undo.

40 clean focused Chrome cases:20 directory/opening,18 home chooser/navigation and2
root integration. Includes account-only landing, operational load cancellation,
company switch, navigation back and explicit agency choice in aggregate financial
access. Browser assertions0 means uncounted.37 narrowly selected native account API
cases143 assertions passed. Evidence external phase-2-logs: financial-accounts-ui.xml/
log/exit, financial-accounts-ui-contract.xml/log/exit. No backend production PHP or
schema changes. Production UI build3.47 passed: financial-accounts-production-build.log/.exit0,
with existing legacy vehicle CSS budget/CommonJS warnings.
No full backend regression, deployment, API restart or preview server.

LATEST USER REQUEST: finish this pending increment and STOP for discussion. Do not
start statement/archival/transfer/correction UI or another V3 task after this save.
Those and other operational/platform modules remain future work. Keep the current
credit cycle open; a work pause is not evidence of exhausted/reset credits.
