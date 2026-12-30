# Increment 2.81 — execute mixed credit/real-collection fee allocations

The existing immutable customer-approved source-allocation execution now supports
already applied credit together with real collected funds. The approved split is
recomputed from current scoped receipts, source versions and frozen fee policy.
Execution retains the approved credit portion, restores only its remainder and
reserves only the residual fee from real collections. It posts no new money.

For a 50 MAD fee with 20 retained credit and 200 actually collected, execution
recognizes 20 credit income and 30 retained-advance income, restores 80 from an
original 100 credit use and leaves 170 due for an explicitly confirmed actual
refund. The existing cash/bank refund action creates one outgoing payment and
ledger movement; credit restoration does not create another payout. Once refunded,
credit and fee histories remain valid and income is still 50. A fee completely
funded from credit can leave all real collections refundable. A remaining fee
shortfall still needs independent approve/waive review and separate collection.

Actual receipt/correction/void/refund validation was extracted unchanged from
rental payment history into WorkspaceRentalCashHistory, independent of credit
history. This lets immutable allocation proofs validate real money without a
service recursion. Original source ledgers, current refund evidence and the paid
projection are reconciled for both ordinary history and mixed allocation proofs.
Credit-source histories remain readable for archived rentals and internal vehicle
transfers within the original company/agency attribution. Fee reports separately
recognize retained credit and the remaining retained cash, without double income.

Consent, refreshed write grants, atomic audit rollback and scoped idempotency
remain required. No new migration, deployment or frontend change is included.

Verification: 32 tests / 1111 assertions passed, exit 0, zero errors/failures/skips.
This includes new mixed refunds/decisions, corruption, archived/transfer history,
allocation audit failures and affected corrected/voided/excess-payment and linked
cash paths. Dedicated-test schema preflight and container lint passed.
An initial new corruption test referenced a nonexistent payment_id on ledger
entries; it was corrected to use the existing receipt ledger link. The final suite
passes that case. Initial failed log retained; no full run or baseline reset.
Logs/XML: /workspace/phase-2-logs/mixed-credit-fee-*.

Credit-only, partially funded and mixed allocation executions now have dedicated
proof flows. Broader financial corrections, operational dependencies, other V3
features and frontend integration remain. Continue approved work without a pause
at 20 changes or after a repaired failed test.
