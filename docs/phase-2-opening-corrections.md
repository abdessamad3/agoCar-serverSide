# Phase 2 increment 2.39 — opening amount corrections (V3 169/168)

An opening entered as 2000 can be corrected to 1800 by retaining the original
account/opening entry and adding one linked correction of -200. A later change
to 2100 adds +300. These are opening corrections, not customer payments, rental
income, supplier expenses or actual internal transfers. No direct bank access.

## API and authority

POST /api/financial-accounts/{id}/opening-corrections accepts expectedVersion,
requestKey, newAmount, correctedAt and reason. GET on the same path returns
paginated retained history and the currently reconciled account.

This is a separate sensitive action: financial.account_correct_opening has no
default role grants under V3 168 because V3 169 specifies initial-entry defaults
but does not independently distribute later correction authority. Platform
membership provisioning can explicitly grant it. Financial visibility and current
company/agency access remain required; an action grant alone is insufficient.
Existing owner/accountant defaults for initial account creation remain unchanged.

All sources remain agency-owned. Same-company other-agency and foreign sources
are inaccessible from the selected agency. Shared accounts (174) remain pending.

## Retained accounting and concurrency

FinancialOpeningCorrection is read-only evidence linked to an immutable ledger
entry, with original/revised amounts, signed difference, sequential opening
version, actual correction time, recording time, actor, reason and request key.
Original openingAmount, openedAt, reason and opening entry remain unchanged.
Account responses separately expose currentOpeningAmount and openingVersion;
the existing account state version remains independent.

Input uses exact nonnegative two-decimal opening amounts, explicit-offset past
times no earlier than original opening, a nonempty reason and optimistic version.
No-op corrections are rejected. Correction time is not a rewrite of original
opening time or a retroactive rewrite of earlier issued documents.

User, agency, membership/assignment and account are refreshed under write locks;
the correction chain and ledger are reread under locks. A concurrent committed
correction supersedes an older transaction snapshot. Exact historical retries
return the original proof even after later corrections or archival, without
repeating the entry/audit. Changed key reuse conflicts; current revocation still
blocks retries. Audit failure rolls back both proof and entry.

Ledger reconciliation batches correction chains for up to 400 accounts, validates
scope, contiguous versions, old/new/difference, entry kind/key, amounts, dates,
actor/reason and source links. Orphan entries or inconsistent history fail closed.
All existing account-funded operations consume the same revised ledger balance.

A truthful correction can reveal a negative current balance after earlier
spending: the retained spending is not erased and no fictitious deposit is
created. Existing funds checks block further spending beyond available funds.
Archived accounts reject new corrections; an exact earlier retry remains readable.
Reactivation is required for new movements, and normal archival still requires
a zero reconciled balance and no supported pending movement.

## Migration and remaining work

Migration 102 adds one correction table and restrictive account/entry references
(3 SQL statements). Down refuses existing correction proof or orphan correction
entries. Legacy reset guards and test cleanup include the new table. No existing
account or opening entry is rewritten. No frontend or canonical V3 change.

Shared account visibility, cross-agency transfers, cash-count review/settlement,
broader reporting and frontend integration remain pending under their own V3
decisions. This increment does not implement a general unexplained balance edit.

## Verification

Initial focused verification: 32 tests / 117 assertions passed, exit 0, including
test migration/schema validation. Expanded concurrency/interoperability verification
passed 193 tests / 891 assertions, exit 0, including current-snapshot retries,
stale versions, revocation/scope, transfer funds, archived retry, audit rollback,
retained-proof corruption and migration refusal. Development migration 102
(3 SQL statements), schema validation and container lint passed.
Full backend regression passed 1464 tests / 9449 assertions, exit 0, zero
errors/failures/skips. Dedicated test database/schema, public PHP entrypoint and
private document storage preflights passed. Logs/JUnit are retained under
/workspace/phase-2-logs/opening-correction-*; full run also retains its exit code.

Canonical V3 SHA256 remains cbcbff48bd63717980abec6a0821099cc495b0a79dc2462f7770d7fbafe98668.
Frontend source unchanged. No remote push, PR or deployment.
