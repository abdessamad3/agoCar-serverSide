#3.56 — Selected receipt correction history and protected exports

Frontend db6f3d1fe184feef96891d348a0f34020ba2136d backup/frontend-3.56 verified.
Payment list opens only a listed receipt, clearing selection on refresh/context changes.
Actual child reads only on demand with all native rental context grants and payment
record/correction or financial view. No account-balance query or corrective write.

Original receipt, last corrected received amount, effective rental allocation, void
status and excess-backed customer credit stay separate. Native current credit may have
subsequent usage/refunds; never recompute it from old correction rows. Validate each
ordinary/excess correction proof, account/rental/receipt IDs, versions and zero actual
refund. A newer native rental version invalidates the parent instead of retaining
stale financial state. Linked cash correction references are retained as history.

Private PDF/Excel exports independently require financial view plus list.export,
omit pagination and use native MIME, bounded bytes, safe fixed filenames and temporary
URL cleanup/cancellation on context/input/destruction. No implicit bank access.

39 clean Chrome cases (history plus payment parent/real child integration);12 native
history/corrupt-chain/export API cases189 assertions passed. Evidence phase-2-logs/
payment-correction-history-ui and payment-correction-history-ui-contract (.xml/.log/.exit).
Browser assertions uncounted. No PHP/schema/full regression/deploy/production build.
Last successful production UI build3.54 precedes3.55–56. Next3.57 explicit ordinary
payment correction/void commands with independent grants and retained original proof;
excess-backed credit and settled-old-cash corrections require separate reviewed flows.
