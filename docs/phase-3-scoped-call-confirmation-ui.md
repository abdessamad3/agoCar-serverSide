#3.43 — Written calls and explicit customer-approved confirmation

Frontend99831a2ab06a5e2ce6f8e877977444c3a1ea748c backup/frontend-3.43 verified: see docs/scoped-call-confirmation-ui.md. Native scoped
APIs connected through rental detail. On-demand bounded call history, strict selected
agency/permissions/current version; independent record and customer-validation grants.
No-answer/callback/information/approval/decline, optional bounded notes; server time
now and explicit-offset future callback from labelled device timezone. Current scoped
accepted quote is displayed and referenced for approval. No telephony/audio/auto-call.

Fresh history version and latest explicit approval of the current saved price are
required for the separate confirmation action. Separate rental.confirm and native
read grants; explicit reason and evidence/version IDs. Validate retained amount and
confirmation echo, then fresh parent GET. Server rechecks source/availability/policy
under locks. No payment, pickup, competitor cancellation or automatic approval.
Uncertain POST requires reload before further writes; no silent duplicate attempt.
Context/input changes erase/cancel. Native server stale-version/idempotency remains
unchanged. No production PHP code or schema changes in this increment.

73 clean focused Chrome cases:18 calls,13 confirmation,12 rental parent (including
actual call -> reload -> confirm -> reload),14 price,14 chooser,2 root. Earlier59
browser cases overlap. Browser assertions0 is uncounted.41 API call cases85 assertions
and48 confirmation cases258 assertions:89 distinct cases343 assertions. New actual
new-company customer/car/request -> accepted price -> call approval -> history ->
confirmation -> identical retry case proves saved500.00, version4, one call/confirmation,
no financial rows, car remains brouillon. Evidence external phase-2-logs:
rental-calls-confirm-final-ui.xml/log/exit, rental-call-contract.xml/log/exit,
rental-confirm-contract.xml/log/exit. Production frontend build3.43 passed: rental-calls-confirm-production-build.log/.exit0,
existing legacy CSS budget/CommonJS warnings remain. No full backend regression, production migration,
API restart/deploy or preview server. Continue3.44 pending request edit/revisions UI.
