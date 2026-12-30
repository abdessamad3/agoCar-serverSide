# Increment 2.79 — execute customer-approved credit-funded cancellation fees

A separately authorized operator can consume a current immutable customer-approved
source allocation review to cancel a confirmed rental. This increment supports
fees fully funded from already applied customer credit, with no real collections,
refund due or pending fee. Mixed collections and partially covered fees remain
blocked pending their dedicated proof and decision flows.

A new immutable execution links exactly one consent review, cancellation and
reservation. It records each original credit use, its retained fee, restored
remainder and expected credit versions. Full consumption records a real allocation
event with zero restoration; no fictitious restoration, receipt or cash movement
is created. Repeated source uses and repeated executions across bookings reconstruct
credit versions and balances correctly. Cancellation income includes retained
credit exactly once; rental principal excludes closed allocations. Credit balances,
use history, review history and PDF/Excel fee reports distinguish this allocation.

Execution refreshes tenant authority and source evidence under transaction locks.
Cancellation, credit cache, immutable execution and audit are atomic; failed audit
rolls them all back while leaving the previously recorded review intact. Scoped
idempotency rejects identifiers owned by different bookings. Stale consent, source
versions, changed receipts or corrupt backing prevent execution. The underlying
receipt/ledger backing checks were extracted unchanged for independent use by the
allocation proof and ordinary credit history. Remaining available credit can still
be refunded through the existing actual outgoing-payment action; this does not
create a rental refund or recognize fee income again.

The execution migration protects populated financial proofs against rollback.
Only the dedicated agocar_test database was migrated; no production/dev migration,
deployment or frontend changes were performed.

Verification:
- Focused execution and connected credit paths: 10 tests / 369 assertions, exit 0.
- Final affected history, refunds and report paths: 22 tests / 518 assertions,
  exit 0, zero errors/failures/skips. Suites overlap and are not additive.
- Dedicated test migration/schema preflight and final container lint passed.
- Logs/XML: /workspace/phase-2-logs/pure-credit-fee-execution*.
- Full regression remains cancelled by the user; last completed baseline is 2.45.

Continue to partially credit-funded fees with a separate explicit decision on the
remaining difference. Latest user instruction removes the twenty-change and
repaired-failure pause conditions. Save checkpoints and continue on success.
