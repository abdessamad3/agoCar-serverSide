# Current checkpoint — read this before the long history

- Backend: `/workspace/agoCar-serverSide`, branch `codex/phase-2-company-access`.
- Current increment: 2.58. Git HEAD is the reviewable checkpoint; authorized backup
  branch: `backup/backend-2.58` (verify remote before claiming it exists).
- Newest work: scoped correction-history PDF export using all filtered groups,
  separate export/view grants, protected rendering and unchanged financial data.
- Verification: 9 focused/selected connected tests, 166 assertions, exit 0;
  dedicated-test preflights/schema and container lint passed. No full backend run.
- Scheduling counter: 7/20 after 2.58. Next expected full run after 2.71.
- Last successful full baseline: 2.45 / `7e09aad`, 1628 tests / 10480 assertions.
- Cadence and credit-saving rules: [verification policy](verification-policy.md).
- Latest behavior, scope and evidence: [2.58](phase-2-cash-correction-export.md).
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
