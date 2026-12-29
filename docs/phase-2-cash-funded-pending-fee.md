# Increment 2.73 — insufficient received funds, credit restoration and reviewed fee difference

Extends 2.72's explicitly selected feeFunding="cash_only" to real collections
that are positive but smaller than the agreed fee. All applied customer credit
still restores in full; it is not seized or treated as a cash refund. Only the
received amount is retained. The remaining fee goes to the established separate
owner-authorized approval/waiver workflow; no debt or additional collection is
posted automatically. Example: credit 100 + real receipt 200, fee 300 => restore
credit 100, retain 200, refund due 0, fee difference 100 pending review.

Approval recognizes/posts only the remaining 100; waiver records it without debt.
Actual later fee collection remains separate and creates exactly one receipt /
ledger entry without recognizing income twice. Credit availability remains 100
through either decision and later collection. Existing view/decision/collection
and restoration grants continue to apply independently. No new permission,
schema or API action is added. Zero-real-receipt and credit-funded fee allocations
remain guarded for dedicated workflows; a fee-funding choice is never invented.

Credit restoration proof now checks all allocation equations, including retained
minimum, cash refund excess and pending fee shortfall. Malformed, inconsistent,
changed or zero-cash funding is rejected. Existing fully covered and zero-fee
cancellations remain compatible. Cancellation is still atomic and creates no
new money movement, and full regression remains stopped by user instruction.

The initial focused run stopped on a new test assertion using outstandingFeeDebt
for the fee collection response. The existing response correctly returns
outstandingAfterCollection; the test was corrected without changing the API.
This is recorded as an initial test failure, not a financial production failure.

Final focused/affected verification: 9 tests / 310 assertions, exit 0, zero errors,
failures/skips; dedicated-test preflights/schema and container lint passed.
Covers pending fee approval and waiver, denied owner decision, no automatic debt,
credit availability, no ledger movement before actual collection, one later entry,
unchanged recognized income after collection, and connected sufficient-money,
refund, retry/proof/rollback and legacy fee cases. Logs/exits/JUnit retained in
/workspace/phase-2-logs/cash-funded-pending-fee*.

Full regression was not restarted. Last successful full baseline remains 2.45;
prior 20-change batch reached its boundary at 2.71 and its full run was cancelled.
Two later functional increments were explicitly authorized (22 since 2.51), not
a reset or a passed full suite. Work pauses after resolving the new test failure,
under the continuous-work stop condition. Broader financial cases, V3 and frontend
remain pending. No schema/frontend/canonical V3 edits or deployment.
