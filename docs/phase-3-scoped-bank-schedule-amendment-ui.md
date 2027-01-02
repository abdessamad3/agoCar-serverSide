# 3.89 — Reviewed replacement bank schedules with stable installment origins

Frontend ac994f5c19ec471d2f362935d1fb500065ee5677; backup/frontend-3.89 verified.

Existing native schedule-preview/schedule APIs now have a selected-agency UI requiring
vehicle.view and financing.schedule_manage. No role-name shortcut, aggregate union,
financial-view substitute or payment-only write authority. On-demand full source and native
installment status must agree on bank version and repayment evidence before editing.

The user enters manual or recurring bank rows, optionally copies native remaining rows as
an explicit draft, and chooses known prior installments by their labels. Stable original
origins survive table revisions; new rows are explicit, duplicate links and omitted partially
paid remaining lines are rejected. A settled old line cannot be reopened as positive debt.
Support the native 600-row bound with one origin selector at a time, avoiding quadratic DOM
options. Totals remain the native preview's values; no early-payment allocation is invented.

An explicit zero-obligation table requires a real bank reference/time, a prior actual payout
and its own declaration. Zero does not close financing. Display retained zero evidence in
current and historical tables. Native preview is reviewed and separately confirmed with a
reason before saving a new version. Preserve original contract actor/reason/time/bank/basis;
the new version has its own actor/reason. No cash, expense, account write or external bank call.

Freeze source endpoint/body/origins/review/UUID for uncertain responses and manual identical
retry. Definitive refusal requires fresh native source and confirmation. Aggregate creation,
amendment and payout locks while preserving each command's retry. Context changes cancel
requests and clear private state; temporary sibling disable retains a draft. Success reloads
current native detail/summary, retaining actual paid amounts without subtracting them twice.
EN/FR/AR text and existing theme variables, scrollable tables and touch-sized controls.

Focused Chrome evidence bank-schedule-amendment-ui; native contract evidence
bank-schedule-amendment-ui-contract:19 cases226 assertions. 157 final clean Chrome cases passed; final source includes immutable original contract actor/reason/time checks.
The first DOM test incorrectly queried the Angular model name as a native name attribute;
it now asserts the real selector/option count. An intermediate154-case pass preceded the
three additional original-identity refusal cases. Final cohort157 is the counted evidence.
Only focused/affected checks; full regression remains cancelled. No native production source,
schema/migration, deployment or API restart. Last production build3.88; next milestone3.90.
Next: separate explicit bank closure confirmation and private bank documents.
