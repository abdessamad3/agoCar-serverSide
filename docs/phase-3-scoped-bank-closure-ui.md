# 3.90 — Separate reviewed confirmation of actual bank closure

Frontend bb2215d71e79b82201033180e07ead71a0218582; backup/frontend-3.90 verified.
Selected-agency financing now exposes bank-confirmed closure separately from table amendments
and actual payouts. Existing native closure-preview/closure APIs require vehicle.view and
financing.schedule_manage; ownership/report/payout grants do not substitute. No aggregate union.

Read fresh native source/status on demand and require zero remaining bank obligation plus at
least one actual payout and an open financing. A paid original positive table is eligible;
a zero table never closes itself. User enters bank reference, actual confirmation date/time
and reason; no default timestamp or assumed bank declaration. Native preview must match the
captured contract/vehicle/original registration, table/payment versions, paid total, zero debt,
reference/time and zero cash/expense flags. Show it and require separate actual confirmation.

Capture deep-frozen source endpoint/body/review/UUID for manual identical retry after unknown
outcomes or invalid success proof. Definitive refusal requires a fresh source/review and new
confirmation. Native proof must match captured scope/version/reference/date/reason and explicit
closed/bank-confirmed/zero-cash/zero-expense flags. Whitelist private responses. Explicit scope
changes cancel requests and clear private state; temporary sibling disable retains pending
commands. Creation/amendment/closure/payout locks compose without disabling the pending command's
own retry. Success reloads native list/current detail, preserving old paid/table values and
showing native bank reference/time. No payment, ledger, account, expense or automatic write-off.

EN/FR/AR text, touch-sized controls and existing theme colors; template translation keys checked
in all three languages. Focused Chrome evidence bank-closure-ui;12 focused native closure/zero
cases150 assertions, evidence bank-closure-ui-contract. Production milestone build
bank-closure-production-build. 148 clean Chrome cases passed, including real parent-child closure retry/lock/native reload.
Production build passed; only existing legacy stylesheet/CommonJS warnings remain. No full regression, native source/schema
change, migration, deployment or API restart. Next: independently delegated private bank files.
