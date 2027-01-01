#3.57 — Explicit ordinary payment correction and void UI

Frontendb162e31f9ea42413d0d03f9d74c0881acc95b84b backup/frontend-3.57 verified.
Actual child in verified receipt history uses its current rental version and effective/
last corrected amounts. Positive correction requires payment.correct; void separately
requires payment.cancel. Neither role labels nor payment.record imply either grant.
All native rental context grants, selected agency, active receipt, confirmed rental and
ordinary non-credit basis required. Excess-backed receipts remain outside this form.

Blank amount, reason and explicit confirmation; zero uses separate void action. Native
server guards agreement, delivery, refunds, account funds and earlier cash settlements.
Only native minimal current-version/reason/UUID payload, plus correctedAmount when
positive. No client cash movement, backdate, new receipt or actual refund. Distinguish
entry cancellation from returning actual money. Original source is never overwritten.

Frozen command/key retain operation despite form edits and permit identical uncertain
retry.4xx requires fresh history; malformed success remains uncertain. Scoped/versioned
proof matching old/requested amount and zero refund invalidates the parent for server
refresh instead of calculating balances. Context/input change erases/cancels private
state. No schema/PHP changes or regression/deploy/build claimed.

60 clean Chrome cases including real history-child correction integration;69 native
ordinary correction/void and settled-old-receipt guard cases910 assertions passed.
Evidence phase-2-logs/payment-correction-ui and payment-correction-ui-contract
(.xml/.log/.exit). Browser assertions uncounted. Last production UI build3.54.
Next3.58 reviewed excess-backed receipt correction/void with protected current credit
and full native proposal verification; independent linked-settlement workflow remains.
