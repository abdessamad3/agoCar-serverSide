# Phase 2 increment 2.37 — account archive/reactivation (V3 decision 172)

POST /api/financial-accounts/{id}/archive and /reactivate require current account
expectedVersion, agency requestKey and reason. Independent
financial.account_manage_state defaults to owner/accountant; other users need an
explicit platform-controlled grant and financial visibility. Current user,
agency, membership/assignment and scoped account are refreshed under locks.

Archive requires an exact recorded zero balance and reconciled ledger/state
history, with no future-dated movements awaiting their actual date. No balancing
entry or silent zeroing is created. Current supported financial workflows post
synchronously and have no pending account-transfer drafts; unsupported/unsettled
ledger entries fail existing integrity reconciliation. Future cheque, cash-review
and other pending-money modules must add their account-specific pending checks
before their cutover. An unrelated company/customer debt with no pending movement
assigned to this account is not silently settled by account archival.

One retained FinancialAccountStateChange and the account's archivedAt/stateVersion
projection commit atomically with audit. Reactivation requires the current archive
and reconciled zero balance, and retains earlier archive evidence. The original
opening details and all money entries remain unchanged. History is available via
GET /api/financial-accounts/{id}/state-history, with scoped pagination.

Account lists default to active, with status=archived/all available. Receiving and
refund options omit archived accounts. Direct financial detail/entry/history
reads retain access for authorized viewers. Exact historical retries return their
original event even after reactivation/later deposits; changed key reuse conflicts.
Archive/reactivation does not become an implied account-opening or transfer grant.

FinancialAccountEntry's shared construction boundary rejects new entries for
archived accounts. Existing payment, refund, fee, credit refund, correction, void
and transfer services already refresh/lock the account and run atomically. Thus
this check covers their new cash movements while retained operation retries and
document/history reads remain usable. Failed attempts roll back any payment
temporarily flushed before ledger creation. No new cash or bank movement is
recorded by the state change itself. Noncash expense VAT assessment remains
separate metadata and does not reopen or move an archived account's money.

FinancialAccountStateHistory verifies sequential transitions, scope and current
state/version against retained evidence whenever the shared ledger is reconciled.
State-cache/history corruption therefore blocks both reads and further spending;
an archived account with a nonzero recorded balance also fails reconciliation.
Migration 100 adds the state fields and restrictive retained history, defaults
existing accounts to active/version 1, and refuses evidence-losing downgrades.
Legacy reset and both fixture-cleanup paths include the state evidence.

No frontend or canonical V3 change; no production cutover.

## Verification

Initial focused verification passed 19 tests / 94 assertions. The disposable test
DB started fresh: 100 migrations / 519 SQL statements applied successfully.
Expanded state/payment/transfer/VAT/account compatibility passed 165 tests / 762
assertions. This covers current locked archive/funds/authority against older
snapshots, persisted-proof guards, retained retries after later funding, archive
and reactivation audit rollback, actual transfer/payment/correction rejection
and recovery after reactivation, list/options/history behavior, source scope,
strict payloads and migration 100 down/up over old accounts. Development migration
100 (3 SQL statements), schema validation and container lint passed. Final
archived-balance/payment guards passed 30 tests / 160 assertions. Final full
regression passed 1375 tests / 9051 assertions, exit 0, zero errors/failures/skips.
Dedicated test database/schema, public PHP entrypoint and private document
storage preflights passed. Complete stdout, exit status and JUnit are retained
under /workspace/phase-2-logs/account-state-*. Frontend and original V3 unchanged;
no remote push/deployment or bank operation. Whole Phase 2 remains incomplete.
