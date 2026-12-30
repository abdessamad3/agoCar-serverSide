# Current checkpoint — read this before the long history

- LIVE USER INSTRUCTION: continue authorized V3 work until complete. Do not stop
  at 20 changes or after fixing a failed test. Fix, verify, report concise progress
  and continue. Only genuine missing decisions or hard blockers justify pausing.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment 2.84; backup/backend-2.84 (verify remote SHA).
- New behavior: atomically execute reviewed excess receipt corrections that keep
  rental principal unchanged. Original receipt/payment/credit retained, versioned
  capacity events and signed correction ledger proof, current history reconciliation,
  protected committed credit, idempotency and audit rollback. Shared bank preview
  hides aggregate balances while checking funds internally.
- Verification: 47 tests / 1256 assertions final connected checks plus 1 tests / 27 assertions
  additional increased-capacity check passed, exit 0, zero errors/failures/skips.
  Initial 13 tests / 283 assertions overlap. Dedicated-test migration/schema and final
  container lint pass. No full run or production/dev migration.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Thirteen later increments after the old 2.71 boundary, 33 since the 2.51 restart:
  tracking only, no automatic pause, counter reset or full-test restart.
- Next: display immutable excess correction old/new rows in existing rental payment
  correction history, current capacity and independent view-only authority. Then
  remaining principal/operational/linked-cash dependent correction flows.
- Detail: [2.84](phase-2-excess-payment-correction-execution.md), [2.83](phase-2-excess-payment-correction-preview.md), [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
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
