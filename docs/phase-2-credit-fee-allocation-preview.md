# Increment 2.75 — read-only preview of credit-retained/split cancellation fees

V3 fee/credit allocation: POST /api/reservation/{id}/credit-fee-allocation-preview
requires expectedVersion, initiator and explicit creditRetainedAmount. It reuses
locked current cancellation eligibility, accepted fee agreement, complete payment /
credit history, full-restoration source versions and account reconciliation.
Independent fee-decision authority is required in addition to existing cancellation,
financial-view and credit-restoration grants, rechecked under current locks.

Requested credit retention cannot exceed applied credit or agreed fee. Remaining
fee is matched to received money; any shortfall stays pending review. Exact cents
preserve received/refund, credit/restoration and fee/shortfall equations. No default
credit-retention amount or implicit choice among credit uses. Source plan shown
is named originalCreditRestorationPlan, not an executable partial-restoration plan.

This increment is advisory only: executionAvailable=false, customer approval
required, no cancellation/credit charge/refund/debt/audit/ledger writes. Passing
this response to existing cancellation execution is rejected; old guards remain.
Actual source allocation, approvals, retention proof and execution remain future
work. Company/zero-fee inputs do not create an unnecessary fee allocation.

Verification: 17 focused/affected tests / 281 assertions, exit 0, zero errors /
failures/skips. Includes exact-cent/invalid/overflow calculations, mixed and credit-
only proposals, source reconciliation, no writes, blocked execution, independent
permissions, stale version, scope and connected existing workflows. Dedicated-test
preflights/schema and container lint passed. Logs/exits/JUnit:
/workspace/phase-2-logs/credit-fee-allocation-preview*. No schema/frontend/canonical
V3 or permission-default changes. Full regression stays stopped by user request.

Work batch: 4/20 (2.72–2.75), distinct from unresolved full-test backlog. Do not end
turns at each successful increment: continue until failed test or work batch 20.
No full-run restart at that boundary without explicit user request.
