# Increment 2.76 — explicit source-by-source fee retention proposal

The read-only fee-allocation preview optionally accepts creditRetentions: a list
of original creditUseId/amount pairs. Aggregate-only requests remain compatible
and report sourceAllocationComplete=false. Supplied source selections must be a
bounded list, reference current original uses once, stay within each used amount
and sum exactly to creditRetainedAmount. Unknown/foreign IDs, duplicates, extra
fields and unbalanced selections are rejected without exposing foreign sources.

A complete proposal returns proposedCreditAllocations with original use, selected
fee retention, restoration remainder, source/proposed version and proposed credit
availability. Repeated uses of one credit accumulate only that credit's retained
amount; separate credits never share a balance reducer. Omitted uses retain zero.
Full retention can propose zero restoration without inventing a cash refund.
Versions and balances are proposals only: no credit event or restoration is
recorded. Actual allocation requires a dedicated immutable proof/approval and
execution workflow; existing financial write guards remain.

Verification: 22 focused/affected tests / 146 assertions, exit 0, zero errors /
failures/skips. Covers repeated/separate credits, zero-restoration proposals,
source versions, exact source sums, malformed/duplicate/foreign inputs, no writes
and compatible aggregate previews. Dedicated-test preflights/schema and container
lint passed. Logs/exits/JUnit: /workspace/phase-2-logs/credit-fee-source-preview*.
No schema/frontend/canonical V3/default permission edit. Full regression remains
stopped. Continuous work batch now 5/20; keep working through successful changes.
