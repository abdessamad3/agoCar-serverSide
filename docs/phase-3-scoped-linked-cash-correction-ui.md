#3.59 — Reviewed multi-receipt linked cash correction UI

Frontend8a3fc6ae54e5285a9d3d940130e2936866bd5f3e backup/frontend-3.59 verified.
Actual child appears on approved ordinary cash settlement detail, requiring financial
view, settlement decision and every rental source-view grant. Known selected-agency
rentals use the existing scoped records service; payments only follow listed rentals.
Only ordinary active receipts in this account/count are selectable; current versions
are retained independently per rental. Selection spans rental/receipt pages, at most
100 unique receipts, never two versions of one rental. Zero requires payment.cancel;
positive correction independently requires payment.correct.

Amounts/related portions start blank. Explicit keep-settlement mode uses zero portions;
changing effect clears selection for review. Fetch fresh native account cutoff before
preview; verify the complete sorted native batch against captured receipt/head/amount/
version/actor/time evidence, all rentals and original/remaining settlement. Native
calculates all payment/reversal/net/account/debt effects. Preview writes no money.

Separate reason and full-batch confirmation freeze full unchanged native plan and UUID.
Native executes atomically with fresh guards. Proof checks whole correction membership,
amounts, scope, version increments, residual/reversal/account effects and zero refund.
Success refreshes parent from server, never rewrites original receipts or estimates
balances. Frozen manual retries survive draft edits;4xx forces approved-detail refresh,
malformed success stays uncertain. Context/input change erases/cancels private state.

68 clean Chrome cases including actual approved-detail child;65 native linked preview,
authority, stale/changed plan, mixed corrections/void, multi-rental versions, rollback
and no-reversal cases1350 assertions passed. Evidence phase-2-logs/linked-cash-correction-ui
and linked-cash-correction-ui-contract (.xml/.log/.exit). Browser assertions uncounted.
No PHP/schema/full regression/deploy/API restart. Production build3.58 passed in
receipt-corrections-production-build.log/exit0, existing legacy CSS/CommonJS warnings;
this precedes3.59 source. Next3.60 scoped debtors/contact list and server-ranked totals.
