# Increment 2.90 — JSON storage order cannot reject an identical retry

A regression test reproduced an identical excess-correction retry returning 409
after only stored JSON object fields were reordered. JSON storage/serialization
may change object field order without changing the request. Raw PHP array identity
incorrectly treated that representation change as different intent.

Excess correction and customer-approved fee-review matching now compare object
fields independently of their stored order. The excess proof also compares its
nested/standalone reviewed proposals semantically, including when each column was
serialized differently. List order, scalar types, money, consent, scope, versions
and all actual values remain strict. A changed bank-row/allocation order or an
integer replacing a money string/consent boolean is still a different request.
No immutable financial source is rewritten and no duplicate movement/audit is
created by accepting the equivalent retry.

Verification: 8 tests / 153 assertions passed, exit 0, zero errors/failures/skips;
dedicated schema preflight and container lint passed. Tests explicitly reserialize
stored JSON and clear ORM state before retrying, cover both financial workflows,
independent nested-column ordering, strict consent/money/list semantics and
connected ordinary chained/void history. Initial reproduction log retains the
pre-fix failure. No claim of testing an additional database provider or full suite.
Logs/XML: /workspace/phase-2-logs/json-snapshot-order-*.

Next: use the same strict structural comparison for reviewed bank schedule saves
and preserve original company/agency and immutable schedule history. Register one
completed correction, then continue; no twenty-change or repaired-failure pause.
