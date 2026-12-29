# Current checkpoint — read this before the long history

- Backend: /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current increment: 2.73; authorized backup/backend-2.73 (verify remote SHA).
- Newest behavior: received-funds-only cancellation fee allocation restores all
  applied customer credit. Sufficient real money => refund only its remainder.
  Insufficient positive real money => retain it, fee shortfall stays pending
  separate owner approval/waiver; later actual collection is independent.
- Final checks: 9 focused/affected tests / 310 assertions, exit 0, zero errors /
  failures/skips. Dedicated-test preflights/schema and container lint passed.
- Initial new test used the wrong collection-response field. Corrected to the
  existing outstandingAfterCollection field; final checks passed. Work pauses
  after resolving that failure under the user's continuous-work stop condition.
- Full regression remains STOPPED BY USER. It was cancelled after 2.71 (exit 137
  caused by explicit container stop, last displayed 61/2035, no complete JUnit).
  Do not restart without a new explicit user request. "Continue" financial work
  after cancellation authorized focused work, not restarting the full run.
- Last successful full baseline: 2.45 / 7e09aad, 1628 tests / 10480 assertions.
- Prior scheduling boundary: 20 increments at 2.71; 2.72–2.73 are two later
  explicitly authorized functional increments (22 since the 2.51 restart).
  No completed full check, automatic counter reset or new full baseline.
- Detail: [2.73](phase-2-cash-funded-pending-fee.md),
  [2.72](phase-2-cash-funded-credit-cancellation.md),
  [verification policy](verification-policy.md).
- Larger scope: /workspace/phase-2-status.md and /workspace/v3-remaining-work.md.
- Remaining cases: zero-real-receipt positive fees, credit-funded/split fees,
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
