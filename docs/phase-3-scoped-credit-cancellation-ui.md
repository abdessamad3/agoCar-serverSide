#3.66 — Applied-credit restoration and explicit supported fee funding

Frontend01e573a2017047e5809ed93888087dc5ea76e2ed backup/frontend-3.66 verified.
Extend the existing cancellation panel with independent payment.credit_restore, complete
native use/version/restoration plan and explicit supported cash_only or
restore_credit_review_fee when applied credit has positive fees. Default remains the
ordinary cash/zero-fee route; customer-only advanced choices are collapsed. Initiator
change clears the special choice. Native amounts and original source ordering remain
unchanged; no browser calculation of wallet availability, fee or refund.

Show total applied credit to restore and original use IDs/amounts. The confirmation
explicitly includes restoration; no separate grant is inferred from cancellation rights.
Retain all frozen source versions, available-after evidence and exact fee choice in
native reviewedSettlement. Validate returned restored amount/source list in addition
to the full cancellation snapshot before fresh parent GET. Restored amounts are history,
not a claim about later current wallet availability. No actual cash refund or extra fee
debt decision is called. Mixed cash refund due remains separately actionable.

Uncertain retry retains the original choice/plan and rechecks restoration permission.
Definitive write conflict still requires reload. Rejected read-only choice previews can
be explicitly reviewed again with another supported option; error exposes reload for
stale source cases. No money mutation occurs during those previews. Partial retention
of credit for fees remains the separate native source-allocation/consent workflow.

71 clean Chrome cases (16 credit,16 paid,20 unpaid,19 actual rental detail);21 native
credit restoration/funding/version/order/authority/idempotency/rollback cases574 assertions
passed. Evidence phase-2-logs/credit-cancellation-ui and corresponding ui-contract
(.xml/.log/.exit). Browser assertions uncounted. No PHP/schema/full regression/deploy/
build. Last production UI build3.63. Next3.67 source allocation preview, customer-approved
review and retained review history; execution requires its separate fresh authorization.
