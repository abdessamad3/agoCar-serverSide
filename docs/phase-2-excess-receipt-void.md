# Increment 2.87 — void erroneous excess-backed receipts independently

Separate excess-void preview and execution actions use the existing payment.cancel
authority plus financial/source viewing. payment.correct does not grant a void,
and a delegated void does not require correction authority. Ordinary corrections
still reject zero. Explicit denials and current database grants are rechecked.

An erroneous excess receipt can be reduced to effective zero only when its credit
is no longer committed and dependent account/counted-cash/operational guards allow
it. An immutable void correction reverses only that receipt's current actual
amount, closes its credit capacity and preserves other real payments/applied
credit. No customer refund or replacement receipt is invented. A legitimate new
payment can then settle the reopened rental debt separately.

The original payment/receipt remain immutable. Workspace payment reads expose the
derived current annulled status, zero effective amount and scoped void evidence,
while identifying the original paid status. History keeps the original void event
and the current rental paid/debt separately after later collection. Voided source
receipts cannot be reused; exact retries return their original event under current
authority and integrity checks. Audit failure rolls back the entire void, including
the paid projection, ledger, source credit and versions. No new schema.

Verification (overlapping suites, not additive):
- Focused void/correction scenarios: 9 tests / 250 assertions, exit 0.
- Connected principal, credit/refund and ordinary void/correction paths:
  24 tests / 524 assertions, exit 0.
- Final live-history presentation and affected history cases: 5 tests / 119 assertions,
  exit 0, zero errors/failures/skips. Dedicated schema preflight and container lint
  passed. No full regression restart.
- An initial test exposed an incorrect permission name. The implementation and
  fixtures now use the established payment.cancel permission, with no new grants.
- Logs/XML: /workspace/phase-2-logs/excess-void-*.

Register this completed functional task once in the work counter after saving the
implementation commit. Continue remaining approved V3 work without a count-based
or repaired-failure pause. Production/frontend deployment remains separate.
