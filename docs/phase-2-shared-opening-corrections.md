# Phase 2 increment 2.43 — whole shared-bank opening corrections (V3 169/174)

A shared bank originally opened as 2000 can be corrected to 1800 with exactly
one -200 ledger entry, regardless of linked agency count. Original bank definition,
original account opening amounts/times and original opening entries stay intact.
The difference is posted to the original opening agency channel, even when the
authorized actor operates from another linked agency. No supplier expense,
customer payment, rental income or actual bank transfer is invented.

## API and permissions

POST /api/shared-bank-accounts/{id}/opening-corrections accepts expectedVersion,
requestKey, newAmount, correctedAt and reason. GET on the same path returns
paginated retained corrections and reconciled whole-bank metadata. Full bank
reads now expose originalOpeningAmount, currentOpeningAmount and openingVersion.
Opening version is independent of bankVersion (archive/reactivation history).

Current explicit full bank visibility, financial visibility and the existing
financial.account_correct_opening action are required. Correction authority is
required in every linked active/currently accessible agency. It retains the V3
168 default-deny distribution: ownership/accountant role or full read access
alone never grants this sensitive correction. No new role defaults are added.
History needs full bank visibility and financial read access, not action authority.
Platform administration has no implicit tenant business access.

Inputs reuse the ordinary account correction validator: exact nonnegative opening
amount, explicit-offset actual past correction time no earlier than original
opening, positive current version, nonempty reason, scoped request key and no
unsupported fields. The caller cannot submit the posting account or agency.
One-agency correction endpoints remain blocked for shared bank channels.

## Retained proof and concurrency

SharedBankOpeningCorrection is immutable and freezes the linked ordinary
FinancialOpeningCorrection DTO as a JSON snapshot, bank/company, source version
and external request key. One existing opening-correction ledger entry and one
channel proof are retained; no duplicate delta is posted to secondary channels.
The internal channel request key is reserved and bound to bank/external key.

SharedBankOpeningHistory validates the original primary channel, ordinary opening
chain and ledger proof, parent sequence/snapshot/key binding, and absence of any
independent correction on a secondary channel. Missing parent/child or mismatched
snapshot/ledger/scope fails closed on bank reads, individual channel ledger reads
and further money operations. Normal limited views still suppress openings,
opening versions and correction entries; full bank correction history is the
authorized place to read those facts.

Current actor, company money mutex, bank/channel rows, memberships/assignments,
all agency permissions and full visibility are reread under locks. Exact retries
return original proof after later corrections or archival without another delta
or audit. Changed key reuse conflicts; revocation still blocks retries. Audit
failure rolls back the parent, channel proof and delta together.

Archived banks reject new corrections and retain historical reads/retries.
Reactivation is required for a new correction. Neither the original bank opening
date nor earlier issued documents are rewritten by this workflow.

## Negative funds and monetary limits

A truthful opening correction can reveal negative current funds after previous
spending. That spending remains unchanged. Actual positive bank deposits, rental
collections and cancellation-fee collections can partially restore negative
balances; their receiving-limit checks use signed recorded funds. Negative funds
still cannot authorize a new outgoing transfer. No fictitious collection or
automatic zeroing is created by the correction.

Both ordinary and shared opening corrections check the resulting recorded
balance against the existing supported monetary bounds before posting a delta.
A valid-sized new opening must not push current accumulated funds outside those
bounds and leave subsequent financial parsers unable to read the account.

## Migration and acceptance

Migration 106 adds the immutable parent table and restrictive bank/channel-proof
references (3 SQL statements), leaving existing money/state records unchanged.
Down refuses parent or orphan shared-channel correction evidence. Legacy reset
guards and test cleanup include the new table. Existing ordinary opening routes
keep their API; only their pure payload validator is reused internally.

Initial focused verification passed 26 tests / 162 assertions, exit 0, including
test migration/schema checks. Development migration 106, schema validation and
container lint passed. Expanded affected verification passed 234 tests / 1408
assertions, exit 0, including current-snapshot retries/revocation, one-delta
posting, opening/state version independence, actual negative-funds recovery,
archive/history/permission protections, audit rollback, migration replay/refusal
and existing financial guards. The 30-agency shared-bank read remained within
its performance bound (~170 SQL statements, limit below 200).
Final ordinary/shared opening and monetary-bound verification passed 75 tests /
373 assertions, exit 0. Successful runs have zero errors/failures/skips. Dedicated
test DB/schema, public PHP entrypoint and private document storage preflights
passed. Logs/JUnit: /workspace/phase-2-logs/shared-opening-*.

This is completed functional change 4/6, after full baseline 2.39 / df9a36d
(1464 tests / 9449 assertions). Full backend regression remains scheduled after
six functional changes per docs/verification-policy.md; none is run for 2.43 alone.

Later association/decommission edits and existing-account adoption, broader
reports/export, frontend and other documented V3 work remain pending. No new
reversal, external bank integration or unapproved feature is introduced.

Canonical V3 SHA256 remains cbcbff48bd63717980abec6a0821099cc495b0a79dc2462f7770d7fbafe98668.
Frontend unchanged; no remote push, PR or deployment.
