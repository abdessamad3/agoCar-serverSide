# Increment 3.00 — explicit installment partial payouts and stable bank-row history

Approved V3 decisions 11/118/119 require a selected installment to retain its paid
portion while only its bank-confirmed remaining amount/due date changes. POST
.../vehicle-financing/{id}/installment-payment-preview and POST
.../{id}/installment-payments select installmentSequence within the current bank
version. Actual confirmation uses the existing independent payout permission,
reviewed proposal, idempotency key, reason and atomic negative account entry.
Amounts cannot exceed either that installment's remaining portion or the current
bank obligation. Early payouts remain separate and never autoallocate to rows.

GET .../{id}/installments projects bank rows with original amount, actual paid,
remaining, paid/partial/unpaid status and overdue flag in the company calendar.
Current global repayment is shown separately, since an unallocated early payout
must await a bank restatement. Historical paid rows omitted from a later table
remain in historicalInstallments, without inventing a current remaining amount.
Snapshot reads, original company/agency attribution and existing history authority
apply. Restricted account balances/raw proposals stay hidden.

A bank update may supply installmentOrigins: one current-version row reference or
null per new row. References normalize to stable canonical origins; new rows get
new origins. Previously partially paid remaining rows require an explicit link,
preventing accidental loss/reset of their paid portion. Origins cannot duplicate,
point outside the reviewed version/loan or reopen a fully paid row. Original bank
versions are immutable. Paid portions and actual account movements never change.
A fully paid row omitted from a remaining-only table is retained historically.

Payment checkpoints apply per canonical row as well as globally. Example: original
3000, actual paid1000, bank changes remaining to1500 and its due date: paid1000,
remaining1500, original3000 are all retained, without inventing500 cash. Pay another
500 under the new version: paid1500, remaining1000. Only row payments occurring
after the bank checkpoint reduce that version's remaining amount. Bank-confirmed
zero tables/explicit closure preserve actual row-payment history separately.

VehicleBankPaymentEvidence verifies row selection, canonical origin and per-row
arithmetic in addition to existing ledger/loan checks. BankInstallmentBalance
finds cumulative payouts already reflected at a checkpoint, including sparse
sequences containing unrelated early/other-row payouts. Mapping input is reviewed
and retained so historical retries cannot silently change row links. Original
early-payout records remain compatible with null installment_sequence.

Migration Version20261230141940 adds only nullable installment_sequence to actual
payout evidence; downgrade refuses recorded allocations. No customer payment,
operating expense, automatic early allocation, production migration or full
regression is introduced. Private bank documents remain approved follow-up work.

Verification: 23 tests / 299 assertions affected checks, plus 2 distinct shared-
fund/cross-version scenarios / 41 assertions and 1 legacy compatibility scenario
/ 16 assertions passed (26 final scenarios / 356 assertions, no overlap across
these three reports). All exit 0, zero errors/failures/skips; dedicated schema
preflight and container lint passed. Initial focused 4 / 69 overlaps later runs.
Coverage includes partial/full row statuses, company-calendar overdue handling,
per-row overpayment, bank3000/paid1000/remaining1500, duplicate/stale cash review,
origin links across three bank versions, old payment/table retries, missing/
duplicate/reopened paid rows, historical omission, original agency transfer,
independent grants, audit rollback, corrupt allocation, zero-table closure,
legacy snapshot shapes and shared funds opened in another agency without global
balance disclosure. No full regression. Evidence: bank-installment-payments-final,
bank-installment-cross-version and bank-installment-legacy-compat XML/exit logs.

3.00 continues the increment numbering after 2.99; it does not claim completion
of a new product phase or the broader approved V3/frontend scope.
