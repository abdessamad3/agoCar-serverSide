# Phase 2 increment 2.33 — same-agency manual account transfers

POST /api/financial-accounts/transfers records an actual confirmed movement
between two distinct cash/bank accounts in the selected agency. Independent
financial.transfer_record authority defaults to owner/accountant. Managers and
employees require an explicit grant through existing platform controls (V3
decision 170; corrected in increment 2.34). Financial report visibility is
also required; payment/refund/account-opening permissions are not implied.
GET on the same route returns scoped, paginated retained transfer history.

The request requires sourceAccountId, targetAccountId, exact positive decimal
amount, requestKey, explicit-offset past transferredAt, reason and
confirmedActualTransfer=true. Both account openings must precede the transfer.
Current authority and accounts are refreshed under locks, accounts lock in ID
order, and current ledger evidence determines available funds and destination
monetary limits. Exact normalized retries return the original proof after later
movements; changed key reuse conflicts and current revocation still denies.

One immutable FinancialAccountTransfer links exactly one outgoing negative entry
and one incoming positive entry, with identical amount, time, actor, scope and
reason. Hashed request-key entry identities fit existing storage limits. Both
entries, retained evidence and audit commit atomically; audit failure rolls all
of them back. No Paiement, rental income, operating expense or new customer funds
are recorded. No direct bank integration or external bank instruction is sent.

Ledger reconciliation checks both sides even when reading/spending only one
account. Missing, altered, foreign or mismatched evidence fails closed. Read
reconciliation uses a consistent transaction across transfer proof and aggregate
queries. Regular collection/refund/correction workflows share this ledger.

Migration 97 creates the transfer table with restrictive account/entry references.
Legacy reset and downgrade refuse retained transfer evidence; fixture cleanup
includes the new table. No shared accounts or cross-agency transfer allocation
is introduced. Increment 2.35 adds optional bankFeeAmount (default 0.00) and
[actual bank fee expense/payment evidence](phase-2-transfer-bank-fees.md), as approved
in V3 decision 171. Increment 2.36 adds [expense VAT classification](phase-2-expense-vat.md)
with a nonrecoverable default and current breakdown through the expense summary;
the original transfer cash proof is unchanged.
Approved remaining work includes account archive/reactivation,
shared company accounts and cross-agency allocation, frontend and remaining Phase 2.
A suggested transfer reversal has not been independently approved. See the
[V3 alignment review](phase-2-transfer-v3-alignment.md) for the requirement mapping.
No production cutover.

## Verification

Initial focused verification passed 34 tests / 147 assertions; compatibility with
account reads/opening and existing receipt backfill passed 78 tests / 330 assertions.
Final guards passed 42 tests / 203 assertions, including real old-snapshot
retry/funds/revocation/scope changes, bilateral corruption, account bounds,
strict input, exact retries after later movements and when emptied, independent
permission delegation/denial, audit rollback, downgrade guard and actual-transfer
interaction with later rental payment correction/void. Migration 97 applied in
test and development (5 SQL statements); development schema and container lint
passed. No full fresh-schema replay. Final full regression passed 1287 tests /
8588 assertions, exit 0, zero errors/failures/skips. Dedicated test database/schema,
public PHP entrypoint and private document storage preflights passed. Logs/JUnit
are retained under /workspace/phase-2-logs/account-transfer-*. Frontend and original
V3 unchanged. No remote push, deployment or external bank operation. Phase 2
remains incomplete.
