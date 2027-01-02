# 3.85 — Explicitly reviewed bank financing definition without payment

The existing per-vehicle bank section mounts an independently authorized definition form:
selected-agency vehicle.view plus financing.schedule_manage. Financial viewing, ownership,
payment permissions and aggregate agency grants never substitute. Bank identity/reference,
reason and bank-provided terms are explicit; installment count/amount/date start blank.

Enter repeating installments with a separately optional last amount and explicit frequency,
or manual bank rows retaining their actual dates/order/zero amounts. Optional known purchase
price/down payment is declared separately from the bank table and never inferred from total
installments. Native preview provides exact dates, rows, totals and optional financed basis;
validate source/flags/values/integer proof integrity and matching captured terms. Preserve
month-end dates from the backend. Reject unknown private response fields, malformed/null
rows and unsupported formats. Native archived-vehicle warning remains advisory. No account,
interest assumption, payment, down-payment movement or operating expense is recorded.

After exact native preview and a separate unchecked confirmation, save a deep-frozen
contract/input/review/UUID. Any edit invalidates review; direct draft changes also fail the
captured-input comparison. Unknown/5xx/malformed success retains identical manual retry and
locks bank directory/history and vehicle editing/upload. Do not disable the pending form's
own retry through its parent lock. Definitive refusal requires fresh preview/confirmation.
Accept reordered native dictionary keys without confusing their order with bank row order.
Validate initial scoped immutable proof/version1 against captured contract, table and audit
metadata. Verified save unlocks and reloads native current directory/detail; original proof
retains a known created ID even outside a returned page. Never construct a current repayment
balance from creation proof. Context/source/destruction clears private terms and requests;
temporary disabled input retains the draft/review.

Final translation review also restores the missing empty-list label, checked in EN/FR/AR;
production build is repeated after that final text-only correction.
Shared bank table value integrity is reused by previews and retained/current versions and
now rejects null rows cleanly. Actual nested form/directory tests verify frozen retries,
pending locks and fresh current native reads, with no payment/account endpoint. Vehicle
integration protects edits/uploads while leaving the original bank retry usable.

113 clean Chrome cases passed across definition, current directory, version history and
actual vehicle detail;26 focused native preview/definition/grant/scope/retry/basis/rollback
cases148 assertions passed. Evidence bank-financing-definition-ui / ui-contract (.xml/.log/
.exit). Final production result and frontend SHA are recorded below. No native/schema/full
regression/deploy/API restart. The user has resumed continuous authorized V3 implementation. Next3.86 is scoped bank
payment history, with immutable events separate from current repayment and independent
read authority.

Frontend dabbde708ca275cbb0f58be56b872e42a67dffc7 backup/frontend-3.85 verified.
Final production build bank-financing-definition-production-build passed after the final
EN/FR/AR empty-list label correction; existing legacy stylesheet/CommonJS warnings remain.
