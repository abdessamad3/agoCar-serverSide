# Current checkpoint — read this before the long history

- LIVE USER INSTRUCTION: continue authorized V3 work until complete. Do not stop
  at 20 changes or after fixing a failed test. Fix, verify, report concise progress
  and continue. Only genuine missing decisions or hard blockers justify pausing.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment 2.81; backup/backend-2.81 (verify remote SHA).
- New behavior: execute mixed credit/real-collection fee allocations with separate
  retained-credit/retained-cash income, restored remainder, actual cash/bank refund
  and independently decided remaining fee. Shared cash-history validation avoids
  credit proof recursion and preserves corrected/voided and archived histories.
- Verification: 32 tests / 1111 assertions passed, exit 0, zero errors/failures/
  skips. Test-only schema and container lint passed. A new test's invalid column
  reference was corrected and its case passes. No full run or new migration.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Ten later increments after the old 2.71 boundary, 30 since the 2.51 restart:
  tracking only, no automatic pause, counter reset or full-test restart.
- Next: readable executed-allocation history and its current settlement state,
  then remaining dependent financial correction flows.
- Detail: [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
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
