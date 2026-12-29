# Current checkpoint — read this before the long history

- Backend: `/workspace/agoCar-serverSide`, branch `codex/phase-2-company-access`.
- Current increment: 2.71. Git HEAD is the reviewable checkpoint; authorized backup
  branch: `backup/backend-2.71-checkpoint` (verify remote before claiming it exists).
- Newest work: Export agency account directories without shared bank balance leaks.
- Verification: 5 focused/selected connected tests, 63 assertions, exit 0;
  dedicated-test preflights/schema and container lint passed. No full backend run.
- Scheduling counter: 20/20 after 2.71. Batch boundary reached. Full regression
  is pending; no full run has started and the counter has not been reset.
- Last successful full baseline: 2.45 / `7e09aad`, 1628 tests / 10480 assertions.
- Cadence and credit-saving rules: [verification policy](verification-policy.md).
- Latest behavior, scope and evidence: [2.71](phase-2-account-directory-export.md).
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
