#3.63 — Saved cancellation summary and independent fee decision

Frontendab0858e752b1a34d292085a3c8ac8ee63280542b backup/frontend-3.63 verified.
Actual rental-detail child reads saved cancellation after the operational status changes,
including original agreement, calculated/pending/approved/waived fee values, native fee
debt/collections, original/retained advance, current refund due and actual refund proof.
No page sums or rewritten original fee. Read requires selected-agency financial/source/
policy grants, never cancellation authority or an owner label. Missing/foreign evidence
is not rendered as zero; only a positive separate refund proof shows money returned.

Pending confirmed-cancellation fee difference requires independent
rental.cancellation_fee_decide. Explicit approve or waive, reason and confirmation;
no amount editor or implicit decision. Native minimal version/cancellation/action/reason
command: approval posts debt, waiver keeps history. Neither collects money, refunds or
cancels again. Validate decision amounts, original retained advance/basis, versions,
actor/time and zero refund before fresh parent GET. Later fee collection may change
current debt on an identical replay without changing original assessed/approved amount.

Frozen manual uncertain retry;4xx requires reload, malformed success remains uncertain.
Context/input changes cancel/erase.35 clean Chrome cases (18 summary/decision,17 actual
rental detail);46 native fee-decision permission/version/settlement/rollback cases396
assertions passed. Evidence phase-2-logs/cancellation-settlement-ui and corresponding
ui-contract (.xml/.log/.exit). Browser assertions uncounted. No PHP/schema/regression/
deploy/API restart. Production UI milestone build3.63 passed: cancellation-finance-production-build.log/exit0;
existing legacy CSS/CommonJS warnings. No deploy/preview opened.
Next3.64 actual rental refund view/recording with minimal independent refund account
options and fresh scoped refund obligation; receipt-copy controls stay separate.
