#3.62 — Reviewed cash-advance cancellation, actual refund separate

Frontendb5495e045cca51368470d44c59c82479c52280a2 backup/frontend-3.62 verified.
Extend the existing cancellation panel, retaining source/confirmed/company grants and
independent financial viewing. Visible positive collected value selects native paid
preview; an unpaid advisory review with positive collections offers explicit switch.
No browser settlement/fee calculation. Show original advance, retained amount, refund
due and fee difference from the full native settlement. Applied-credit restoration
stays on its dedicated review, blocking this cash-only execution path.

Reason plus explicit confirmation freeze the complete unchanged native settlement and
minimal current-version/initiator command. Native cancel-paid revalidates every source
and sets refund due without transferring money or posting extra fee debt. Original
agreement/payment history remains. No refund call or receipt printing from this action.

Proof matches full settlement (object key order ignored, arrays/types preserved), original
agreement, amounts/versions/initiator/reason and current refund state. An exact replay
may reflect a separately verified later refund only with its own positive proof ID and
original due amount. Malformed/changed success stays uncertain; identical frozen retry
never duplicates cancellation.4xx requires source reload; context/input clears/cancels.

52 clean Chrome cases (16 paid,20 unpaid,16 actual rental detail);22 native paid
cancellation/current-authority/changed-collection/history/rollback cases318 assertions
passed. Evidence phase-2-logs/paid-cancellation-ui and paid-cancellation-ui-contract
(.xml/.log/.exit). Browser assertions uncounted. No PHP/schema/full regression/deploy/
production build. Last production UI build3.58. Next3.63 saved cancellation financial
summary and independent approve/waive fee decision; actual refund and detailed applied-
credit allocation/restoration remain explicit separate workflows.
