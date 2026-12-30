# Current checkpoint — read this before the long history

- LIVE USER INSTRUCTION: continue authorized V3 work until complete. Do not stop
  at 20 changes or after fixing a failed test. Fix, verify, report concise progress
  and continue. Only genuine missing decisions or hard blockers justify pausing.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment 2.82; backup/backend-2.82 (verify remote SHA).
- New behavior: readonly executed-allocation detail distinguishes immutable original
  allocation from current refund/fee-decision/collection and source credit balances.
  Financial viewing works without write grants, original-agency/archive scope and
  all current source proofs are checked; no financial or audit writes on reads.
- Verification: 13 tests / 403 assertions passed, exit 0, zero errors/failures/
  skips. Dedicated-test schema and container lint passed. No full run/new schema.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Eleven later increments after the old 2.71 boundary, 31 since the 2.51 restart:
  tracking only, no automatic pause, counter reset or full-test restart.
- Next: excess-receipt correction review, with source-credit effects explicit
  before enabling its dedicated execution flow. Existing unsafe guards remain.
- Detail: [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
  [2.78](phase-2-credit-fee-review-history.md),
  [verification policy](verification-policy.md).
- Larger scope: /workspace/phase-2-status.md and /workspace/v3-remaining-work.md.
  Broader V3 work and frontend integration remain; no market-readiness claim.
- Canonical /workspace/rental-platform-v3-specification.md and frontend unchanged.
- Destructive tests use agocar_test only; Docker socket
  /run/codex-docker/docker.sock, compose.dev.yaml and
  /workspace/phase-1-cloud.compose.yaml. Host PHP unavailable.
- Authorized backup pushes retain tracked backend Git only, not DB/uploads,
  external docs or frontend. Preserve old backups; commit with [skip ci].
  No PR/merge/deployment/manual CI authorized.
- Communicate concisely in Darija. Explain additions outside approved V3 first.
