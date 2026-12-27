# Phase 2 increment 2.35 — optional actual bank fees (V3 decision 171)

The existing manual transfer API accepts bankFeeAmount as an optional exact
nonnegative decimal. Omission defaults to 0.00; explicit invalid/null values are
rejected. No automatic percentage, invented charge or external bank operation is
introduced. Transfer authority remains owner/accountant by default, with explicit
manager/employee grants. A positive fee also requires expense.record, rechecked
under current membership/assignment locks; a fee-free transfer needs no expense
authority.

The destination receives only the transfer amount. The source books the transfer
plus the actual fee and must have funds for both. For example, a bank with 2000
transferring 1000 to cash with a 10 fee ends at 990; cash receives 1000. Transfer
principal stays separate from the fee expense and creates no rental income or
customer payment.

A positive fee creates exactly one paid Depense (frais_bancaires), one linked
PaiementDepense and one negative transfer_bank_fee source ledger entry. Their IDs
and fee amount are retained on the immutable transfer proof. Both principal
entries, fee expense/payment/entry, transfer and audit commit in one transaction.
No fee expense/payment/entry is created for zero. Exact retries normalize amounts
and dates, retain the same proof and cannot charge/create an expense again;
changed fee reuse conflicts. Current fee/expense authority is still required on
write retries.

Ledger reconciliation validates the expense's scope, type, amounts, paid status,
dates, actor and reason; its linked expense payment and fee ledger entry must
agree with the retained proof. Missing or altered fee evidence fails closed on
both accounts and subsequent spending. The fee leg is distinct from both transfer
legs. Unique restrictive references prevent shared fee evidence and physical
deletion; corruption checks also reject zero fees retaining positive-fee links.

Migration 98 backfills old transfers to zero fee with null references, retaining
their original amounts, dates and entries. Downgrade refuses positive fees,
linked fee evidence or orphan fee entries. API cleanup already covers expense
tables; command-test isolation now clears them too, avoiding retained actor rows
attaching to reused fixture user IDs.

VAT treatment follows the approved conservative default: the full actual fee is
recorded as expense with no inferred recoverable VAT. Company VAT configuration
and explicit recoverability classification remain part of the pending expense/VAT
implementation; this increment does not claim a VAT breakdown or legal filing.
The API rejects unsupported tax fields instead of silently treating a requested
recoverable amount as classified. General expense endpoints, shared/cross-agency
accounts, archive/reactivation, frontend and remaining V3 work remain pending.
No canonical specification change or production cutover.

## Verification

Initial verification exposed explicit null being defaulted to zero; strict
missing-versus-null handling corrected it. Compatibility verification then passed
115 tests / 536 assertions; final fee/payment interoperability guards passed
67 tests / 347 assertions. Coverage includes the exact 1000+10 example, zero and
invalid fees, combined debit bounds, separate expense grants/denials and current
revocation against old snapshots, corruption of each linked record, audit rollback,
exact retries, preserved customer refund due and actual refund after a fee, and
old-transfer migration down/up without rewriting entries. Positive fee evidence
blocks downgrade. Development migration 98 (7 SQL statements), schema validation
and container lint passed. Completed full-regression JUnit reports 1313 tests /
8756 assertions, zero errors/failures/skips. The original command session was
unavailable after a resumed turn; complete JUnit and partial stdout are retained,
without claiming a shell exit code. Dedicated test database/schema, public PHP
entrypoint and private document storage preflights passed. No full fresh-schema
replay. Logs/JUnit are under /workspace/phase-2-logs/transfer-bank-fee-*.
Frontend and original V3 unchanged; no remote push/deployment or bank operation.
Phase 2 remains incomplete.

## Subsequent increment 2.36

[Expense VAT classification](phase-2-expense-vat.md) now adds the company expense
VAT gate, explicit documented VAT amount and authorized recoverability review.
Current operating-cost/VAT breakdown is read from the linked expense summary;
the transfer retains its original cash proof and recording-default metadata.
Overall expense/tax reports and rental/invoice VAT pricing remain pending.
