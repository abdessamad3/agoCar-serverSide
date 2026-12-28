# Phase 2 increment 2.49 — manual cash review observations

Approved V3 section 8.2 / cash-review decisions 27 and 140 require a manual count,
recorded expected/count/difference, actor, reason and retained period. This increment
records observations only. Settlement requests, approval/refusal, posting a residual
adjustment and linked historical payment/settlement corrections remain pending.

## API and authority

- `GET /api/financial-accounts/{id}/cash-review-preview` returns the recorded
  expected balance, latest review version, entry boundary and new movement count.
- `POST /api/financial-accounts/{id}/cash-reviews` accepts `expectedReviewVersion`,
  `expectedEntryId`, `countedAmount`, `requestKey`, and an optional `reason`.
  A difference requires a nonempty reason; a matched count needs no forced note.
- `GET /api/financial-accounts/{id}/cash-reviews` paginates review observations.
- `GET /api/financial-accounts/{id}/cash-reviews/{reviewId}` returns the observation
  plus its scoped period's existing ledger movements, paginated separately.

The frontend can keep versions/boundaries and request keys internal. Missing
preview preconditions return 428; newer movements or reviews require refresh
(409). Malformed/negative counted amounts, injected expected balances or approval
fields and invalid inputs are rejected. Exact two-decimal arithmetic is used.
Physical counted cash is nonnegative; a truthful corrected recorded deficit can
be negative. A wide difference column retains the full difference between two
opposite maximum supported balances without clipping or posting it.

Financial viewing is required. The approved recording defaults are owner, manager
and accountant; employees need an explicit `financial.cash_review_record` grant
and financial viewing. Explicit denials, selected company/agency membership and
current authority under locks apply. Only an agency cash account is accepted;
bank/shared-bank accounts and other agencies/companies cannot use these routes.
Preview/history do not implicitly grant recording or access to another account.

## Retained evidence and periods

Each observation stores expected amount, actual counted amount, signed difference
(counted minus expected), actor, time, reason, previous observation, entry boundary
and digest/count of that period's existing ledger entries. The first period includes
the opening entry (an opening balance, not rental income). Later periods start after
the previous recorded-entry boundary. A late-entered payment with an older actual
date belongs to the new recording period; it does not rewrite the old count.
There is no automatic midnight close and no business operation is stopped just
because a review is due. A manual recount with no new entries is a new observation
with zero period movements, not another cash posting.

Entries already remain in the immutable ledger: review metadata retains their
boundary and digest instead of copying bodies or files. History validates sequence,
company/agency, previous observation/boundary, count/digest, expected amount and
exact counted-minus-expected difference. Current financial ledger integrity is also
checked. Broken evidence fails closed. Pagination/counts are scoped to the account.

Recording does not change any account entry, expense, payment, original review or
original transaction. Exact retries return the original observation after later
counts/movements and even account archival, subject to current authority and
integrity checks. Audit failure rolls back the new review atomically. New counts
on archived accounts are refused; historical reads remain available.

The latest unresolved difference prevents archiving a cash account, alongside the
existing zero-balance/pending-movement rules. A new matched observation can confirm
that the count is now reconciled; it does not silently replace an earlier recorded
observation or post a financial adjustment. Do not sum historical review differences
as independent amounts to pay: settlement approval must review current context and
linked corrections, including multiple observations and V3 decision 140, before a
residual movement can be posted. No approval/posting shortcut is implemented here.

Migration 110 (`Version20261222200000`, 2 SQL) adds immutable reviews with unique
account version / agency request key and a restricted account FK. It refuses
removal of retained observations. Setup/reset safeguards include the table.
No original account or money evidence is migrated or rewritten.

## Verification and remaining scope

Initial focused verification passed 29 tests / 145 assertions, exit 0. Expanded
cash/account-state/opening-correction/expense/setup/catalog verification passed
168 tests / 753 assertions, exit 0, zero errors/failures/skips. It covers manual
counts/recounts, no money posting, late-entered old payments, stale movement/review
boundaries, approved roles/denials, old retries, archive guards, malformed inputs,
wide signed differences, audit rollback, history/digest corruption, migration
replay/refusal and committed review/scope/revocation overriding older snapshots.
The 501-expense supplier balance used ~29 SQL statements (limit below 80).
Dedicated test DB/schema/public PHP/private customer storage preflights passed.
Development migration (2 SQL), mapping/schema and container lint passed.
Final checkpoint and remote backup verification are in `/workspace/phase-2-status.md`.
Logs/JUnit: `/workspace/phase-2-logs/cash-review-*`.
This is functional change 4/6 after full baseline 2.45 / 7e09aad (1628 tests /
10480 assertions). No full backend regression is run for this increment alone.

Next approved work includes settlement request/approval/refusal, actual residual
posting, related payment correction links, frontend integration, broader reports
and the other recorded V3 workflows. This is not completion of the financial
module or V3. Canonical V3 and frontend are unchanged.

Increment 2.50 adds retained settlement requests and rejection without posting
money. See `phase-2-cash-settlement-requests.md`; approval with its linked entry
and historical correction integration remain pending.
