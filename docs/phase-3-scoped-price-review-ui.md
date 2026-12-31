#3.42 — Scoped server quote review UI

Frontend692753afbbc177d3089b5ea5cee47a878ebefaa4, backup/frontend-3.42 verified.
See frontend docs/scoped-price-review-ui.md. Selected matching agency and separate
view/update/customer/vehicle/pricing/policy and price-accept grants. Full server
candidate retained unchanged, exact amounts and seasonal/day/hour breakdown shown,
policy violations block acceptance. Current version and explicit reason; validate
scope/reason/snapshot echo, then parent reload. No client arithmetic, customer
approval, confirmation, payment or automatic competitor cancellation. Context changes
erase/cancel. Object-key order ignored only; strict list order and types. Transient
errors allow manual identical idempotent acceptance retry; conflict invalidates quote.

41 clean focused Chrome cases;49 focused real API cases173 assertions, including
new scoped customer/car/request -> price acceptance with pending state, version2 and
zero payment/ledger/confirmation/follow-up rows. Evidence external phase-2-logs:
price-review-final-ui.xml/log/exit and connected-price-review.xml/log/exit. Earlier26
browser checks overlap. Browser assertions0 means uncounted. Last production UI
build3.41 passed; no new build claimed. No full regression/deploy/migration/API restart.
Next3.43: explicit call records/customer decisions and separate confirmation UI.
