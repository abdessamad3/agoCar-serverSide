# Increment 2.80 — partial credit funding and explicit fee-difference review

A customer-approved credit-source allocation can now retain part of a cancellation
fee and restore the unused applied credit, with the uncovered difference awaiting
an independent authorized approve/waive decision. No debt or real money is posted
by the execution. All applied credit may also be consumed while a difference
remains. Multiple uses of the same credit retain their individual versions.

The immutable execution keeps the original pending amount; a later decision does
not rewrite that earlier event. Cancellation detail and fee reports combine credit
retained at cancellation with only the independently approved difference. Waiving
the difference preserves the credit-funded income. Actual collection uses the
existing separate fee-payment flow and does not recognize income a second time,
change the original rental paid total or consume customer credit again.

Both decision and later fee collection validate the original scoped execution and
reconstruct current credit/rental history. Missing proofs, modified allocations or
incorrect balance caches fail closed, including after a prior valid approval.
Legacy full credit restoration and cash-funded cancellation decisions retain their
existing checks. Consent, fresh role authority, audit rollback and idempotency
remain required. No schema change or deployment is needed for this increment.

Verification (overlapping suites, not additive):
- Initial focused and legacy credit execution: 22 tests / 745 assertions, exit 0.
- Final partial decisions/collections, corruption and audit failure checks plus
  affected legacy cancellation/report paths: 19 tests / 546 assertions, exit 0,
  zero errors/failures/skips. Test-only schema preflight and final container lint pass.
- Logs/XML: /workspace/phase-2-logs/partial-credit-fee-*.
- Full regression remains cancelled; last completed baseline stays 2.45.

Next: mixed real collected money and retained credit, with complete cash/refund
backing and source-specific fee reporting. Continue without a twenty-change or
repaired-failure pause under the latest user instruction.
