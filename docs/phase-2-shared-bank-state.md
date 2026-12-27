# Phase 2 increment 2.42 — whole shared-bank archive/reactivation (V3 172/174)

A shared bank is archived/reactivated as one physical account across all linked
agency posting channels. Actual global bank funds must be zero and no supported
future/pending movement may remain. Agency movement subtotals are not separate
bank balances: opening 1200 attributed to A and actual payment -1200 attributed
to B can close at global zero, retaining both postings exactly as recorded.
Archival creates no balancing entry, supplier expense or customer payment.

## API and authority

POST /api/shared-bank-accounts/{id}/archive and /reactivate accept expectedVersion,
requestKey and reason. GET /{id}/state-history returns paginated whole-bank state
events and reconciled current bank state/funds. Bank reads expose status,
bankVersion and archivedAt; bankVersion is the whole-bank version, independent of
ordinary accounts' state APIs. Shared bank lists default to active, with
status=archived|all supported. Receiving/refund/transfer options naturally exclude
archived channels. Limited readers see status but no bank funds or full history.

Actions require a current explicit per-bank full-visibility grant plus financial
visibility and the existing financial.account_manage_state permission in every
linked agency. Owner/accountant defaults remain approved defaults for that action;
managers/employees need explicit action grants. Full read permission alone does
not grant management rights or another agency membership. All linked agency
contexts must remain currently accessible/active for a state write. Broader
association/decommission workflows for retired agencies remain pending.
Platform administrators have no implicit tenant business action access.

Current actor, company money mutex/shared-bank locks, memberships/assignments,
agencies, bank and channel caches/proofs are checked under locks before writes.
Per-bank visibility is rechecked with a current locking read. Old snapshots or
stale cached active channels cannot bypass a committed archive or revocation.
Exact historical retries return original proof after reactivation/later funds;
changed key reuse or new stale versions conflict. Live revocation blocks retries.

## Retained state and money

SharedBankStateChange is immutable and freezes action/version, actor/reason/time
and one existing FinancialAccountStateChange ID for every linked channel.
All child proofs share one recording instant and server-reserved request keys;
channel caches advance together in the same transaction. Parent/child histories,
scope, contiguous versions, keys, actor/reason/time and current cache states are
reconciled. A missing parent/child, independent channel transition or partial
archive fails closed. Audit failure rolls back both layers and every channel.

The ledger permits retained nonzero agency subtotals on archived shared channels,
while a reconciled archived physical bank must still have global zero funds.
Shared child DTOs identify whole_shared_bank balance scope and never falsely
claim their individual agency movement subtotal was zero. Global state is checked
once for a whole-bank reconciliation rather than repeated for every channel;
individual source/entry checks remain enforced.

All existing entry factories reject archived channels, covering incoming as well
as outgoing money. Historical sources/entries, statement views and exact prior
payment/transfer retries remain available under current authority. Reactivation
records another retained event; it does not rewrite the original opening or any
previous money/document. Individual one-agency archive/opening-correction APIs
remain blocked for shared channels.

Current converted money workflows are synchronous; the pending check covers
future-dated entries across every channel. Future cheque/other pending-money
modules must add their account-specific pending checks before cutover, just as
for ordinary account archival. No external bank operation is initiated.

## Migration and verification

Migration 105 adds the parent state proof and restrictive bank reference (2 SQL
statements). It leaves existing openings, entries and active channel caches
unchanged. Down refuses retained parent or orphan shared-channel state evidence;
legacy reset and test cleanup include the new table.

Initial focused verification passed 21 tests / 142 assertions, exit 0, including
test migration/schema validation. Expanded concurrency/compatibility verification
passed 269 tests / 1501 assertions, exit 0, including current committed archive/
revocation versus older snapshots, incoming/outgoing blocking, exact historical
retries, archive/reactivation audit rollback, migration replay/refusal, ordinary
account state and existing transfer/payment/expense/VAT guards. Development
migration 105, schema validation and container lint passed. Final affected-state
verification passed 78 tests / 489 assertions, exit 0. The 30-agency bank read
used approximately 166 SQL statements (regression limit below 200), with global
state reviewed once rather than per channel. Successful runs have zero errors,
failures or skipped tests. Dedicated test DB/schema, public PHP entrypoint and
private document storage preflights passed. Logs/JUnit are retained under
/workspace/phase-2-logs/shared-bank-state-*. No frontend or canonical V3 edit
and no remote push/PR/deployment.

Functional batch progress is 3/6 after this increment. Last full
baseline remains 2.39 / df9a36d (1464 tests / 9449 assertions). The user requested
focused tests per change and a full backend run only after six functional
increments; no full regression is run for 2.42 alone.

Shared opening corrections, association edits/existing account adoption, broader
reports/export, frontend and other previously documented V3 work remain pending.
