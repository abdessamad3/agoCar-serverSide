# Current checkpoint — read this before the long history

- Backend: /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment: 2.75; authorized backup/backend-2.75 (verify remote SHA).
- Newest behavior: read-only preview of explicitly retained-credit / split fees
  using reconciled sources and exact cents. No execution, approvals or money
  changes; executionAvailable=false and existing write guards stay enforced.
- Verification: 17 focused/affected tests / 281 assertions, exit 0, zero errors /
  failures/skips. Test preflights/schema and container lint passed.
- Full regression remains STOPPED BY USER. It was cancelled after 2.71 (exit 137
  caused by explicit container stop, last displayed 61/2035, no complete JUnit).
  Do not restart without a new explicit user request. "Continue" financial work
  after cancellation authorized focused work, not restarting the full run.
- Last successful full baseline: 2.45 / 7e09aad, 1628 tests / 10480 assertions.
- Prior scheduling boundary: 20 increments at 2.71; 2.72–2.75 are four later
  explicitly authorized functional increments (24 since the 2.51 restart).
  No completed full check, automatic counter reset or new full baseline.
- Detail: [2.75](phase-2-credit-fee-allocation-preview.md),
  [2.74](phase-2-credit-only-fee-review.md),
  [2.73](phase-2-cash-funded-pending-fee.md),
  [2.72](phase-2-cash-funded-credit-cancellation.md),
  [verification policy](verification-policy.md).
- Larger scope: /workspace/phase-2-status.md and /workspace/v3-remaining-work.md.
- Remaining cases: credit-funded/split fees,
  dependent delivery/return/refund/excess-credit and multi-settlement corrections,
  broader V3 work and frontend. Do not weaken guards without complete proof flows.
- Canonical /workspace/rental-platform-v3-specification.md and frontend
  /workspace/agorentalCarFrontEnd unchanged. No full V3/market readiness claim.
- Destructive tests use agocar_test only; Docker socket
  /run/codex-docker/docker.sock, compose.dev.yaml and
  /workspace/phase-1-cloud.compose.yaml. Host PHP unavailable.
- No PR/merge/deployment/manual CI authorized. Backups retain tracked backend Git
  only, not DB/uploads/external docs/frontend. Preserve old backups; [skip ci].
- Communicate concisely in Darija. Explain additions outside approved V3 first.

- User corrected premature turn endings after 2.74: continue through successful
  increments until a test fails or 20 functional changes in the current work
  batch. Current work batch 4/20 (2.72–2.75), boundary 2.91. This is a work
  counter only; full-regression backlog and 2.45 baseline remain unchanged.
  No full regression restart, including at 20, without explicit user request.

- Continue now (no final pause): source-by-source credit-retention proposal, then
  dedicated approval/proof/execution. Current work batch 4/20; boundary 2.91.
