# Increment 2.82 — read original allocation and current settlement separately

GET /api/reservation/{id}/credit-fee-allocation-executions/{executionId} exposes
an existing allocation execution to separately authorized financial viewers.
Viewing requires the six source/financial view grants, not cancellation, credit
use/restoration, refund, fee decision or payment recording authority.

The response distinguishes recordedExecution/recordedAllocation (immutable original
outcome) from currentSettlement (live outstanding refund, fee decision and collection)
and reconstructed currentCreditBalances. Thus a refund that was originally 170
stays visible in the original record after its live obligation becomes zero. A
pending fee difference remains in the original allocation after approval/waiver;
current debt shows only the unpaid approved difference. Historical outcome flags
are not used as a replacement for current settlement state.

Original company/agency and rental/execution IDs are jointly checked, including
archived rentals and internal vehicle transfers. Complete allocation/cash proofs,
credit projections and approved/waived decision plus actual collection evidence
must reconcile before showing current financial amounts. No movement, audit or
version change occurs on viewing. Responses are private/no-store; unsupported
filters and foreign identifiers are rejected. No new schema or frontend screen.

Verification: 13 tests / 403 assertions passed, exit 0, zero errors/failures/skips.
Tests cover refund completion, approval/waiver/partial collection with all write
authority denied, every view grant, foreign IDs, original-agency archive/transfer
history, corrupt credits/decision/collection and unchanged financial/audit rows.
Affected review-history and mixed execution/refund paths also passed. Dedicated
schema preflight and container lint passed. No full regression restart.
Logs/XML: /workspace/phase-2-logs/credit-fee-execution-detail*.

Continue approved remaining financial correction work. Latest user instruction
removes twenty-change and repaired-failure pauses; full regression stays cancelled.
