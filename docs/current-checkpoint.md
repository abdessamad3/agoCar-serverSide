# Current checkpoint — read this before the long history

- Persistent working rules: AGENTS.md; routine reports must not end active work.
- LIVE USER INSTRUCTION: continue authorized V3 work until complete. Do not stop
  at 20 changes or after fixing a failed test. Fix, verify, report concise progress
  and continue. Only genuine missing decisions or hard blockers justify pausing.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Work productivity counter: docs/work-counter.json and docs/work-counter.md;
  CLI scripts/work_counter.py. Started after verified 2.85 at the user's request.
  Each completed, tested, saved functional increment counts once; its test runs,
  retries and docs do not add tasks. Baseline is zero after 2.85; read the counter files for live completed totals.
  Weekly totals use Africa/Casablanca ISO weeks. Cannot observe subscription credit
  balance: only close/reset cycles when the user reports it. No pause threshold.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment 2.99; backup/backend-2.99 (verify remote SHA).
- New behavior: explicit bank-confirmed zero-obligation restatement after actual
  payouts preserves earlier paid amounts and original schedules, requires a bank
  reference/time/checkpoint and records no extra cash. Closure stays a separate
  explicit confirmation. Initial financing still requires positive obligations.
- Verification: 20 tests / 175 assertions affected checks, exit 0, zero errors/
  failures/skips; schema and container lint passed. No new schema, invented
  installment, production migration or full regression.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Twenty-eight later increments after the old 2.71 boundary, 48 since 2.51:
  historical tracking only; no pause, counter reset or full-test restart.
- Next: installment-specific partial payments with stable row origins across
  bank versions; private bank documents remain. Internal implementation outline:
  /workspace/phase-2-logs/bank-installment-implementation-notes.md. Preserve paid amounts; never infer interest or distribute
  early payments automatically across future installments.
- Detail: [2.99](phase-2-bank-zero-restatement.md), [2.98](phase-2-bank-confirmed-closure.md), [2.97](phase-2-bank-payment-history.md), [2.96](phase-2-bank-early-payment-execution.md), [2.95](phase-2-bank-early-payment-preview.md), [2.94](phase-2-bank-funding-basis.md), [2.93](phase-2-bank-financing-list.md), [2.92](phase-2-bank-schedule-versioning.md), [2.91](phase-2-bank-financing-registration.md), [2.90](phase-2-json-snapshot-idempotency.md), [2.89](phase-2-bank-installment-schedule-preview.md), [2.88](phase-2-payment-correction-history-export.md), [2.87](phase-2-excess-receipt-void.md), [2.86](phase-2-excess-principal-correction.md), [2.85](phase-2-excess-payment-correction-history.md), [2.84](phase-2-excess-payment-correction-execution.md), [2.83](phase-2-excess-payment-correction-preview.md), [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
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
