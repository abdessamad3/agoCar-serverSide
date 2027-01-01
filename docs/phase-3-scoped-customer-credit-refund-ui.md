# 3.72 — Actual full/partial customer credit refunds and outgoing history

Frontende072eb6bdb50078d4dc8dc0cbfc51a94a7d657a1 backup/frontend-3.72 verified.
Real customer profile enables refund history only from a currently listed wallet. Its
source-directory viewing grant remains independent of refund execution. The refund child
requires the native five source views and financial view or payment.refund; only the latter
can record money. No authority from role labels, aggregate union, credit use or receipts.
Known wallet history rechecks current available/refunded amounts and credit version, not
the old directory snapshot. Show original available-after-refund as explicitly historical.

Explicit full or partial positive amount bounded by the native available credit, permitted
outgoing account, actual past local timestamp converted to offset UTC, note and confirmation
of actual receipt by the customer are mandatory. Nothing is prefilled or automatically
returned. Minimal native outgoing cash/bank options discard account balances. Neither
rental principal, credit consumption nor a bank transfer is initiated by this UI.

Capture source version/key/account/amount/time/note/actual confirmation immutably. Validate
returned wallet/customer/payment/entry/account/actor, versions, exact amounts/time/reason,
actual-refund/receipt flags and zero new rental income before refreshing the actual wallet
directory. Never locally calculate or increment balances. Unknown/5xx or malformed success
retains an identical explicit retry and locks wallet switching/pagination/closing; definitive
refusal requires current history and fresh actual-refund confirmation. Context/input/change
and destruction erase/cancel private financial state. No automatic PDF issuance or copying.

105 clean Chrome cases including real profile/listed-wallet/uncertain-retry/current-refresh
integration and affected credit-use paths;29 native partial/full/version/source/permission/
concurrency/rollback cases513 assertions passed. Evidence customer-credit-refund-ui and
corresponding ui-contract (.xml/.log/.exit). Browser assertions uncounted.
Production frontend build passed at3.72; only existing legacy CSS/CommonJS warnings. No native/schema/full regression,
API restart or deploy. Next3.73 private credit refund receipt copies under live native policy.
