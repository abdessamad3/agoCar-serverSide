# Current checkpoint — read this before the long history

- Backend: `/workspace/agoCar-serverSide`, branch `codex/phase-2-company-access`.
- Current increment: 2.73. Git HEAD is the reviewable checkpoint; authorized backup
  branch: `backup/backend-2.73` (verify remote before claiming it exists).
- Newest work: explicit received-funds fee allocation now supports insufficient
  positive real receipts; restore credit, retain received money, owner separately
  approves/waives the pending fee and actual later collection is independent.
- Verification: final focused/affected 9 tests / 310 assertions, exit 0;
  dedicated-test preflights/schema and container lint passed. Initial new test
  read the wrong collection-response field; fixed and retested successfully.
- Prior work batch reached 20/20 at 2.71. Two additional functional increments
  authorized after the user stopped full regression; 22 since the 2.51 restart.
  This is not a successful full check or a reset of the pending full-test count.
- Last successful full baseline: 2.45 / `7e09aad`, 1628 tests / 10480 assertions.
- Cadence and credit-saving rules: [verification policy](verification-policy.md).
- Latest behavior, scope and evidence: [2.73](phase-2-cash-funded-pending-fee.md).
- Larger progress/remaining scope: `/workspace/phase-2-status.md` and
  `/workspace/v3-remaining-work.md`; read only needed sections.
- Canonical specification: `/workspace/rental-platform-v3-specification.md`;
  preserve it unchanged. Frontend `/workspace/agorentalCarFrontEnd` unchanged.
- Use dedicated `agocar_test` only for destructive tests; Docker socket
  `/run/codex-docker/docker.sock`, compose files `compose.dev.yaml` and
  `/workspace/phase-1-cloud.compose.yaml`. Host PHP is unavailable.
- No PR, merge or deployment authorized. Preserve old backup branches and use
  `[skip ci]` for backup commits to respect the full-test cadence.
- Remaining: dependent delivery/return/cancellation/refund/excess-credit and
  multi-settlement correction cases, then other recorded V3 work and frontend.
- Do not claim full V3, whole-stage or market readiness. Explain additions outside
  approved V3 before implementing them. Communicate concisely in Darija.

- Continuous work instruction after 2.65: do not end the turn after successful
  increments; continue until a test fails or the current batch reaches 20. At 20
  run the scheduled full backend regression and report. Keep progress updates.
- Latest verification instruction: notify the user before any full backend run;
  focused checks only during ongoing increments.

- Boundary handoff: the six increments 2.66–2.71 passed focused checks and were
  backed up individually. User notified that full regression is next, not run.
  Stop new functional changes at this boundary; the next continuation should
  handle the pending full regression before starting another batch.
- Batch evidence: [continuous batch checkpoint](phase-2-continuous-batch-20.md).

- Latest instruction: user explicitly stopped the full regression while running.
  Docker test container termination was verified. Exit 137 is user cancellation,
  not a completed regression or evidence of memory exhaustion. Last displayed
  progress: 61/2035 (2%). No complete JUnit result accepted. Counter remains
  20/20; successful full baseline remains 2.45. Do not restart full tests without
  a new user request. Log: /workspace/phase-2-logs/backend-2.71-full-stopped.log.

- Latest continuation: user authorized remaining financial work after cancelling
  full regression. Continue scoped checks only; do not restart full testing.

- Work paused after fixing/verifying the new test failure (user's continuous-work
  stop condition). No new full run. Next cases: zero-real-receipt cancellation
  with fee review; credit-funded or split fees require dedicated proof/reporting
  workflows. Do not weaken existing guards without completing those workflows.
