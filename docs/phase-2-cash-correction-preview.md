# Phase 2 increment 2.52 — explicit linked cash correction preview

Subsequent increment 2.53 records the supported linked correction/approval flow;
see [atomic linked corrections](phase-2-cash-linked-corrections.md) for its current
behavior and remaining scope. The increment description below retains the 2.52
checkpoint context.

V3 decision 140 requires reviewing the selected receipt errors and their explicitly
related portion of an earlier cash settlement before confirmation. This increment
adds the read-only calculation; the atomic correction/approval write workflow is
still pending. Existing ordinary correction/void guards remain in place.

## API and authority

`POST /api/financial-accounts/{id}/cash-settlements/{settlementId}/payment-correction-preview`

Example body (identifiers and versions come from current scoped records):

```json
{
  "expectedVersion": 2,
  "expectedEntryId": 44,
  "corrections": [
    {
      "reservationId": 12,
      "receiptId": 19,
      "expectedVersion": 5,
      "correctedAmount": "400.00",
      "settlementPortion": "100.00"
    }
  ]
}
```

Financial viewing, cash settlement decision, payment correction, rental/customer/
vehicle/pricing viewing permissions are all required in the selected company and
agency. Explicit denials apply even to owners. No new automatic permission grant
is introduced. Cross-agency accounts and receipts are not exposed. Responses use
private, no-store caching. This POST performs no persistence, audit, monetary
movement, version advancement or approval. Repeated previews have no side effects.

The user must select each receipt and a positive related settlement portion;
the system does not infer which employee entry caused the difference. A preview
accepts 1–100 distinct receipts, including several receipts in one rental or in
different rentals. This is a bounded API batch, not a limit on a customer's rental
history. Each rental uses one current version. Decimal strings/integer cents are
used throughout; floating point, duplicate selections, injected scope/money fields,
missing versions and malformed selections are rejected.

## Calculation and retained proof

An approved settlement, active cash account, validated original count/request/
decision/posting proof, and current account entry boundary are required. Receipt
sources follow the retained confirmed agency even if a vehicle moved internally.
The candidate uses the current effective correction amount, not necessarily the
original entered amount, and that amount's entry must precede the count cutoff.
Current agreement, payment history, receipt scope and correction chain are checked.
All selected adjustments are combined per rental before checking the agreed total.

The signed payment error must match the original settlement direction. Each
explicit portion cannot exceed that receipt's error; their sum cannot exceed the
settlement amount. Unrelated settlement amounts remain. Example: original receipt
500 should be 400, followed by a -100 settlement. Preview shows payment adjustment
-100 and settlement reversal +100: cash remains unchanged, rental paid becomes
400. Selecting only 30 of a -50 payment error against settlement -100 instead
shows net cash -20 and remaining settlement -70. Nothing is posted by either case.
Surplus errors use the opposite signs. The resulting cash balance must stay within
the existing supported monetary range, as must the selected aggregate adjustment.

The response includes explicit corrections, old/new receipt amounts, original
actor/time, correction heads and rental versions, combined paid/outstanding values,
current entry/review boundaries, original settlement, proposed reversal, remaining
settlement, net cash change and before/after balances. `previewOnly` and
`requiresLinkedApproval` are true; `actualCustomerRefund` is zero. No actual refund,
new customer payment, expense or inferred cause is created.

## Remaining write scope and limitations

This is a consistent read snapshot, not a lock, reservation, saved proposal or
authorization token. The future write must independently lock/revalidate current
permissions, versions, entry/review boundaries, receipt correction heads, amounts,
link allocations, pending requests and available settlement portion. Never trust a returned or
client-supplied preview as posting authority. No link has been consumed by a preview.

Later approved settlements require a broader linked review and are rejected here;
the system does not guess how errors belong across several settlements. Delivered,
returned, cancelled, voided, excess-credit-backed or refunded sources require their
still-pending dependent operational/financial workflows. Zero corrected amounts
belong to the separately authorized linked void workflow. Recording the selected
corrections, partial settlement reversal, immutable allocation history, approval,
idempotency and rollback remains pending, together with frontend/report integration.
Decision 140 as a whole is not complete.

## Verification

Focused verification passed 36 tests / 570 assertions, exit 0, with zero errors,
failures or skips. Coverage includes shortage/surplus, partial linkage, errors
across rentals and combined within one rental, prior receipt corrections, current
versions and entry boundaries, later settlements, explicit permission denials,
foreign accounts/receipts, corrupt proof, strict input and exact no-write snapshots.
Initial multi-rental fixture lacked pricing authority; fixture ownership was set
before preparing its confirmed target, and the complete focused run passed.
Development PHP syntax, Doctrine schema and dependency-container checks passed.
No migration, frontend change or canonical specification edit is needed.
Affected-path verification passed 166 tests / 2070 assertions, exit 0, with zero
errors/failures/skips, including the complete new preview suite and related cash
request/approval, ordinary correction and historical source paths. Results are
recorded in /workspace/phase-2-status.md.

This is one functional increment under the user's 20-change cadence, not a full
backend run. Last successful full baseline remains 2.45 / 7e09aad. The new interval
is now 1/20 after this increment's affected-path checks passed; the next full run
is expected after 2.71. Logs/JUnit: /workspace/phase-2-logs/cash-correction-preview-*.
