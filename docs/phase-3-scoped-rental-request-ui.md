#3.41 — Scoped pending rental intake

Frontend f1f773081f6332a53dbc06889fb993e5d380dc0c, backup/frontend-3.41. See frontend
docs/scoped-rental-request-ui.md. Selected agency + rental.create/customer.view/
vehicle.view; paginated scoped relation lookup, availability for the complete period,
stale-date selection cancellation and exact local datetime payload. No price/version/
status/authority in creation body, no client arithmetic, no auto confirmation/payment
or competitor cancellation. Positive pending/review-required/versioned response and
fresh detail before display. Context changes cancel/erase. No exactly-once create or
undo-of-committed-HTTP claim; editing/review/call/confirmation are subsequent work.

46 clean Chrome cases:12 intake,14 parent chooser,2 root,8 list transport,10 rental
detail.0 errors/failures/skips; reporter assertions0 means uncounted.41 focused real
API draft cases169 assertions passed, including new-company -> name-only customer ->
new scoped draft car -> pending request with no financial/accepted/confirmation rows.
Evidence /workspace/phase-2-logs/rental-request-final-ui.xml and
fresh-rental-intake.xml (+ matching log/exit). Earlier23 browser cases overlap.
Production build3.41 exit0: rental-request-production-build.log/.exit, existing
legacy CSS budget/CommonJS warnings remain. No full regression, production migration,
API restart/deploy or preview server. Next price review/accept UI with saved snapshot.
