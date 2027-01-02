# 3.78 — Actual expense payments and retained native payment history

Frontendfc35b39b6838e42b3fa260b6494d7a6b6322e52e backup/frontend-3.78 verified.
Known registered expense detail mounts on-demand payment history. Scoped financial view
permits reading; native expense.record independently permits actual payment. No owner role,
aggregate union or payment.record grant is inferred. Transfer-created bank-fee expenses stay
outside this payment writer; retained archived supplier/expense debt remains payable under
the existing native workflow. Gross outstanding supplier debt, not cost net of VAT, limits
actual partial/full payments. No new operating expense or VAT classification is posted.

Require matching native expense/history versions, listed active scoped cash/bank channel,
positive bounded amount, actual past local time converted to offset UTC, note and explicit
confirmation. Account options use native financial read authority but retain only ID/name/kind,
discarding opening/current/global bank amounts including shared-bank channels. Native server
reconciles source, current debt, account funds and current write authority again atomically.

Freeze version/key/account/amount/time/reason and original paid reference for identical retry.
Returned scoped expense/record/payment/ledger/account/actor/version/time/reason/amount proof
and native paid-after-payment integrity must match; newOperatingExpense stays zero. Unknown/
5xx or malformed success keeps the same manual command and locks source navigation/new
expense creation. Definitive rejection clears confirmation, retains an error and offers an
explicit current-expense review; it never blindly retries. Fresh history version divergence
requests an authoritative source refresh before another payment.

Verified success reloads native filtered totals and reopens the known current expense even
if its payment-status filter now excludes it. No local debt/account/cost update or arbitrary
ID browsing. Historical paid-after-payment stays distinct from current paid/outstanding.
Input/context/destruction cancels private requests and erases payment drafts/commands.

76 clean Chrome cases including actual parent/payment/uncertain-lock/current-refresh paths;
28 native payment/funds/grant/version/archival/rollback/concurrency cases166 assertions passed.
Evidence expense-payments-ui / ui-contract (.xml/.log/.exit). No native/schema/full regression/
build/deploy/API restart. Last production build3.77. Next3.79 independent expense VAT review/
classification under the platform-controlled company gate, preserving old classifications.
