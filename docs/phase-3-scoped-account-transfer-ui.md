#3.50 — Actual internal transfer entry and independently authorized bank fees

Frontende7625688f3e385894adf8ccba7936f382caeb83d backup/frontend-3.50 verified.
A collapsed statement action offers only current selected-source transfer authority,
report.financial_view and a valid active account. Native paginated destination options
are source-bound, may include separately authorized company agencies, exclude self/
same physical shared-bank channels and do not expose balances. Returned option IDs
are required; cached authority is never unioned to invent destination permission.

Explicit actual-transfer confirmation, exact positive amount, actual past offset time,
reason and frozen UUID command. Native API rechecks both agencies/accounts/funds under
locks. Nonzero actual fee requires expense.record in the source; separate fee expense/
payment/ledger proof must exist. No frontend balance/sum calculation, automatic bank
operation, rental income or customer payment. Server-provided debit is authoritative.
Only identical manual retry after uncertainty. Definitive failure requires refreshing
and reviewing the source; no silent resubmit. Verify scoped posting IDs/agency/amount/
fee/time/reason/zero-new-income and no-bank-integration proof before parent directory
reload. Context cancellation does not undo committed ledger effects. Retry state is
local to the component; no cross-browser durable-draft/exactly-once guarantee claimed.

64 clean focused Chrome cases:22 transfer,19 statement,23 directory including actual
nested transfer -> fresh server balances.67 selected native same/cross-agency transfer,
fee, authority, idempotency and atomicity cases375 assertions passed. Evidence
phase-2-logs/account-transfer-ui.xml/log/exit and account-transfer-ui-contract.xml/log/exit.
Browser assertions0 means uncounted. Production UI build3.50 passed:
account-transfer-production-build.log/.exit0, existing CSS/CommonJS warnings remain.
No backend production/schema changes, full regression, deploy or preview server.
Next3.51: agency transfer history and exports, preserving destination fee privacy.
