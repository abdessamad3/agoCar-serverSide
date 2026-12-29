# Phase 2 increment 2.51 — atomic cash residual approval

V3 section 8.2 requires acceptance to record one separate shortage/surplus movement,
retaining the count, request, actors and reason. Approval now links one immutable
decision to one cash_settlement ledger entry in the same transaction. It creates
no rental receipt, customer refund, operating expense or physical bank transfer.

## API and authority

`POST /api/financial-accounts/{id}/cash-settlements/{settlementId}/approve`
requires expectedVersion, expectedReviewVersion, expectedEntryId, requestKey,
reason and confirmedResidualAdjustment=true. No amount, actor, company, account
scope or backdated approval time can be supplied. Financial viewing plus existing
financial.cash_settlement_decide authority apply: owner default; other roles need
explicit delegation. Current membership/denials/account scope are rechecked under
locks. Requesting, rejecting and approving remain separate from normal payment
permissions. A pending request can be rejected without a money movement.

Approval requires the latest observation and exactly its unchanged ledger boundary,
a pending version and an active cash account. A newer count or money movement
invalidates that context. The amount is the retained exact counted-minus-expected
residual, within the existing monetary range, and the resulting recorded balance
must equal the counted amount. The decision retains before/after balances and the
entry identity. Occurred/recorded time is the server approval time, not the old
count or original payment date, preserving management-period attribution.

The ledger entry has a request-specific unique key; the decision has one-to-one
request/entry links. Exact approval retries retain the original posting after
later counts, payments or archival, without another entry or audit. Another key,
competing rejection/approval, stale version or revoked grant cannot post again.
Failure at any flush/audit point rolls the decision and entry back together.

## Proof and archive integration

The account ledger validates approved request/decision/entry scope, kind, key,
amount, actor, reason, timestamps and before/after balances. Cash entries require
an approved decision; bank/shared-bank channels cannot be recast to accept them.
The retained cash-review digest/boundary is checked, and the posting must be the
first account entry after the counted cutoff, without an intervening observation.
Missing, changed, cross-linked or orphan adjustment evidence fails closed.
Cash account proof review is batched for the candidate accounts; no money entry
is trusted only because it has the cash_settlement kind.

The original review difference stays unchanged. An approved link can resolve the
latest observation for the existing zero-balance/no-pending-operation archive
rule; it does not erase the count or rewrite earlier entries. Historical reads
and authorized exact retries remain possible on an archived zero account.

## Historical correction boundary — important remaining scope

V3 decision 140's explicit linked multi-payment/previous-settlement correction
workflow is still pending. This increment does not infer a cause or automatically
reverse a prior cash settlement. Ordinary new business movements and corrections
to receipts recorded after the counted cutoff remain available. Potentially
covered older cash receipt corrections/voids and opening restatements require the
linked review workflow instead of silently adjusting cash a second time.

An on-flush guard also prevents an ordinary cash movement backdated before an
already approved observation from being silently inserted after that settlement.
It batches only new non-opening/non-settlement cash entries, and does not apply
to bank entries or to cash observations themselves. Same-second timestamps cannot
prove real-world ordering; current business operations are not automatically
classified as related errors. Historical backfills/corrections requiring this
review remain a documented limitation until the complete authorized linkage flow
exists. This guard must not be presented as that flow's completion.

## Migration and verification

Migration 112 (`Version20261222220000`, 3 SQL) adds the nullable unique entry link
and before/after balances. Existing rejection records stay unchanged. Downgrade
refuses approved/non-null posting evidence. Earlier cash-review migration replay
restores this dependent schema. A shared test fixture trait avoids inheriting and
rerunning all request tests in the approval class.

Focused approval verification passed 21 tests / 178 assertions. Expanded related
verification passed 183 tests / 1065 assertions, exit 0. Final bank-kind/amount
verification passed 4 tests / 91 assertions, exit 0. Successful runs have no errors,
failures or skips. Coverage includes shortage/surplus/max amounts, stale contexts,
permissions, duplicates, audit rollback, orphan/corrupt proof, archive/history,
committed approval/rejection/revocation/scope against older snapshots, and rental
interop proving old receipts require review while new receipt correction works.
Development migration/schema/container checks passed. No frontend or canonical V3
change. The attempted full regression stopped with PHP's 128 MiB memory limit
in PHPUnit's exporter at the oversized attachment dataset, exit 255; it did not
complete and does not establish a new baseline. The unchanged oversized upload
is now generated inside the test rather than retained/exported in provider
metadata. No application memory limit, upload size or rejection assertion changed.
The user explicitly deferred the next full run until six further functional
changes (expected 2.52–2.57). Focused/affected checks continue for each change;
last successful full baseline remains 2.45 / 7e09aad, 1628 tests / 10480 assertions.
The scheduling counter restarts at 0/6 by that override, not by a full-suite pass.
Targeted attachment verification passed 31 tests / 187 assertions, exit 0, with
zero errors/failures/skips and 70.50 MiB reported memory under the unchanged
128 MiB limit. The result is recorded in /workspace/phase-2-status.md. Neither
this checkpoint nor its backup claims that full regression or V3 is complete.
Logs/JUnit: /workspace/phase-2-logs/cash-settlement-approval-*.
