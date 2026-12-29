# Increment 2.74 — credit-only cancellation with independently reviewed fees

Approved V3 cancellation, credit and owner fee review: paid-cancellation preview
and execution support explicit feeFunding="restore_credit_review_fee" when applied
customer credit is positive, there are no effective real collections and the
agreed cancellation fee is positive. The choice is never inferred. A booking
with real collections must use its received-funds workflow; company/zero-fee and
legacy fee-free credit cancellations remain compatible.

All applied credit uses restore in full. Real collection, cash retained, credit
retained and refund due are all zero. The entire fee remains pending its separate
owner-authorized approval or waiver. No automatic debt, income or cash movement
is posted by cancellation. Example: applied credit 100, no real receipt, fee 50:
restore credit 100; fee 50 pending; refund due 0. Owner approval posts/recognizes
50, waiver records 50 waived without debt. Later actual fee collection remains a
separate permission/action and does not recognize income twice. Available credit
is unaffected by either the decision or later fee collection. The rental refund
endpoint rejects a fictitious cash refund from the restored noncash amount.

The old empty-cash-account decision guard is narrowed only for this supported
explicit flow. Before allowing a decision, original payment/credit history is
reconciled, effective cash and applied credit must be zero after restoration, and
persisted restoration rows must match the entire stored plan, original use,
company/agency/client/reservation scope, versions, amounts and available-after
values. The sum must be positive and equal the recorded restored total. Missing
rows, altered total or incompatible funding mode reject the decision. Multiple
uses of the same credit restore in version order and are reconciled as a group.
No dependency/schema or permission default change.

Evidence: initial focused/affected 12 tests / 391 assertions, plus 3 additional
refund/multi-use checks / 134 assertions; all exit 0 and zero errors/failures/skips.
Two cases were rerun with extra assertions; these are separate focused runs, not
a full suite. Dedicated-test preflights/schema and container lint passed. Tests
include both owner decisions, independent permission denial, retry identity,
credit and fee report reconciliation, real collection after approval, no writes
before actual collection, rejected fake refunds, corrupted/missing proof and
compatibility with received-money/legacy fee-free flows.
Logs/exits/JUnit retained in /workspace/phase-2-logs/credit-only-fee-review*.

No new financial/history/audit writes except existing explicitly requested
cancellation/restoration/decision/collection records; no saved reports or new
receipt-print behavior. Frontend and canonical V3 unchanged. Full regression
remains stopped by user request; no full baseline/reset claimed. Remaining:
credit retained to pay fees or fees split across sources, broader operational
corrections, V3 scope and frontend integration. Not market/full-stage readiness.
