# Phase 2 increment 2.40 — shared bank scope and explicit visibility (V3 174)

One company bank is linked to 2–100 active agencies of that company. The original
opening is recorded exactly once; the other agency channels have zero openings.
Every actual movement keeps its agency attribution and original retained source
proof. Agency channels identify posting scope inside one bank, not separate real
bank balances or an allocation of funds that a user must enter twice.

## Creation and endpoints

POST /api/shared-bank-accounts accepts the existing opening definition (requestKey,
name, openingAmount default zero, openedAt, reason) plus agencyIds. The selected
agency must be included. The creator needs current financial visibility and the
approved financial.account_open permission in every linked agency. An owner can
create across their company under those defaults; one-agency users cannot add
unpermitted agencies. Cross-company, inactive, duplicate and invalid IDs fail.
Cash cannot be shared by this workflow. Existing ordinary accounts stay unchanged.

GET /api/shared-bank-accounts lists the selected agency's shared banks. GET /{id}
and /{id}/entries distinguish agency_movements from full_bank. Full entries are
paginated. Ordinary /api/financial-accounts options identify sharedBankId and keep
the selected agency's posting channel ID for existing payment APIs.

## Full visibility is per bank and explicit

PUT /api/platform/companies/{companyId}/shared-bank-accounts/{bankId}/members/{memberId}
accepts enabled, expectedVersion (zero when absent), and reason. Only a currently
active platform administrator can grant/revoke full visibility. The target must
be an active membership of the bank's company. Each change retains before/after
audit evidence; stale versions conflict and audit failure rolls back the grant.
GET on the same platform path returns the current grant/version for administration
without returning any bank balance or business movements.

Company ownership or an accountant/manager role does not implicitly grant the
bank-specific full view. A grant for bank A does not expose bank B. It does not
grant a platform administrator tenant financial access, and does not remove the
requirement for current company/selected-agency membership and financial-view
permission. A grant cannot cross companies or create other agency memberships.

Limited readers see their agency's movements, never another agency's entries,
the company's opening, global bank balance or a mislabeled partial bank balance.
Generic account list/detail/entries paths suppress the same sensitive fields:
shared channel data omits openingAmount/currentOpeningAmount/openingVersion and
recordedBalance, and opening/correction entries are excluded for local views.
Full readers use the dedicated bank endpoint for reconciled full balance/history.
Legacy exports remain blocked by the existing workspace cutover boundary; future
report/export adapters must use the same scope, not raw channel totals.

## Existing money workflows and concurrency

Rental collections, refunds, payment void/correction, cancellation fee payments,
expense payments and same-agency bank/cash transfers keep their existing
permissions, source validation and evidence. Their scoped account IDs identify
the selected agency's posting channel. Shared-bank spend limits use the full
reconciled bank funds internally without returning that amount to a limited user.
An agency can spend actual bank funds even when its own movement subtotal is
negative; a shared channel is not an independent cash account.

Money writers acquire the company's bank mutexes before agency/account locks.
This serializes cross-agency use of shared funds before any posting. Current
locked bank/channel/source/entry reviews supersede older repeatable-read
snapshots. Global reconciliation checks all linked agencies, opening once,
company/source scope and retained existing ledger proof; an inconsistent channel
blocks global reads and spending. No external bank connection or actual bank
transfer is initiated.

Example: original 1200, agency B supplier payment 300, agency A bank-to-cash
transfer 200 -> one bank balance 700. Agency A's limited view only shows its
-200 movement; B's view shows -300. No invented 1000/900 bank balances are shown.

## Migration and scope boundaries

Migration 103 adds shared bank definitions/access grants and nullable bank links
on financial accounts (8 SQL statements). Original account balances and source
evidence are untouched. Down refuses any shared bank/grant/channel evidence;
legacy reset and test fixture cleanup include the new tables.

The initial agency set is retained rather than silently moving old sources.
Link/unlink of existing ordinary accounts, later association edits, whole-bank
archive/reactivation and shared opening corrections remain pending acceptance
work under 174/172/169. The ordinary one-agency archive/correction endpoints
explicitly reject shared channels; they cannot alter or archive part of a bank.
Same-company transfers across different agencies remain the pending 170 scope.
Broader reports/export integration and the frontend are pending. No claim that
all financial V3 requirements or production cutover are complete.

## Verification

Initial focused verification passed 14 tests / 79 assertions, exit 0, including
test migration/schema validation. Expanded integrity/concurrency/compatibility
verification passed 286 tests / 1294 assertions, exit 0. An additional focused
shared-bank/ordinary-account run passed 62 tests / 272 assertions, exit 0.
Development migration 103, schema validation and container lint passed.
Final affected-path verification passed 68 tests / 424 assertions, exit 0, after
preserving the ordinary receiving-option response shape and adding shared rental
collection/void checks. The first run of that final filter had one incorrect test
expectation: it expected agencyId in an existing collection response that does not
expose that field. The corrected check verifies retained receipt bureau_id instead;
the complete affected filter then passed. Both logs are retained. Platform grant
read/reload verification passed 3 tests / 18 assertions, exit 0. Successful
verification runs have zero errors, failures and skipped tests. Dedicated test
database/schema, public PHP entrypoint and private document storage preflights
passed. Logs/JUnit are in /workspace/phase-2-logs/shared-bank-*.

Per the user's instruction during this increment, full regression runs after six
functional increments. This increment is change 1/6 after the last full baseline
2.39 (1464 tests / 9449 assertions, commit df9a36d). No full regression is run for
2.40 alone. See docs/verification-policy.md and /workspace/phase-2-status.md.

Frontend and canonical V3 unchanged; no remote push, PR or deployment.
