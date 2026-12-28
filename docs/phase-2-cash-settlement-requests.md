# Phase 2 increment 2.50 — cash settlement requests and rejection

Approved V3 section 8.2 requires investigating a cash difference, requesting the
remaining settlement, and an authorized decision. This increment records requests
and rejection. Approval is deliberately unavailable until it can atomically post
its linked ledger adjustment in the next approved work; it cannot report approved
without financial evidence. Neither endpoint in this increment moves money.

## API and permissions

- `POST /api/financial-accounts/{id}/cash-settlements`: JSON reviewId,
  expectedReviewVersion, expectedEntryId, requestKey, reason.
- `GET /api/financial-accounts/{id}/cash-settlements`: paginated, newest first;
  optional status all/pending_approval/rejected.
- `GET /api/financial-accounts/{id}/cash-settlements/{settlementId}`.
- `POST .../{settlementId}/reject`: expectedVersion, requestKey, reason.

A request amount is derived from the retained counted-minus-expected difference;
clients cannot inject an amount, actor, company or approval flag. It must refer to
the latest cash observation with no subsequent ledger entry, after investigation.
Zero differences cannot request adjustments. A wide truthful observation exceeding
the existing single-ledger-entry amount bound remains retained but cannot be
truncated or partially posted by this endpoint: underlying records need review.

Financial viewing and current selected company/agency scope apply throughout.
`financial.cash_settlement_request` has no automatic roles under V3 decision 168
because request defaults were unspecified. The platform grants it explicitly.
`financial.cash_settlement_decide` defaults to the company owner under section 8.2;
other users, including managers/accountants, require an explicit grant. Explicit
denials override the owner role. Recording a cash count or an expense does not
imply either new action. A financial viewer may see pending/rejected requests
without authority to create or decide them.

## Retention and duplicate prevention

Requests retain the review/account/company/agency, requester, signed amount,
review/entry boundary, reason and time. One request per observation and at most
one pending request per cash account prevent overlapping residual proposals.
After rejection, a fresh observation can support a new request; old notes and
reasons cannot be silently edited or the old request reopened.

Rejections retain a distinct decision actor/time/reason and version. The one
request/one decision FK and current write locks prevent duplicate decisions.
A rejected request remains rejected on retry; the original request stays intact.
Resource responses contain immutable request/decision objects with the **current**
status/version/permissions, rather than presenting a historical retry as newly
pending. Exact retries never duplicate audit, requests, decisions or money.

New counts and ordinary business payments remain available while a request is
pending. If observation/entry boundaries change, reads flag requiresFreshReview.
Nothing automatically cancels or approves that stale request: an authorized
rejection remains possible without a money movement. A new proposal needs a fresh
current observation and resolution of the prior pending request. Future approval
must recheck all boundaries and post exactly one residual entry atomically.
Historical observations are not independent amounts to sum or post repeatedly.
The linked multi-payment/previous-settlement correction flow of V3 decision 140
remains separate pending work.

A pending request blocks cash-account archive even if a subsequent matched count
made its latest difference zero, preserving the existing no-pending-operation
archive rule. Rejecting the request leaves the historical count and funds intact;
normal zero-balance/archive rules still apply. Historical read/retry access remains.

History checks request scope, source review/version/cutoff and exact residual, and
decision scope/version/outcome/reason, against the validated cash-review/ledger
history. Source accounts and authority are locked/revalidated before writes.
A newly committed request/decision cannot be hidden by an older repeatable-read
snapshot. Audit failure rolls back its new request or decision with no money entry.

Migration 111 (`Version20261222210000`, 5 SQL) adds immutable request/decision
proof with restricted FKs, one request per review, one decision per request and
agency request-key uniqueness. Downgrade refuses retained evidence. Legacy reset
safeguards include both tables. The older empty cash-review migration replay test
now rolls back/restores its dependent settlement tables in dependency order.

## Verification and remaining work

Initial test discovery found a fixture helper colliding with PHPUnit's final
count() method; it was renamed before verification. Focused verification then
passed 24 tests / 200 assertions, exit 0. Final related verification passed
154 tests / 791 assertions, exit 0, zero errors/failures/skips. Coverage includes
shortage/surplus requests, rejection/no money writes, actor separation, stale
observations, pending archive guards, default/delegated/denied rights, scope,
strict request/decision input, idempotency after rejection and later requests,
wide residual protection, history corruption, audit rollback, committed request/
scope/revocation overriding old snapshots (including rejecting a newly visible
request), downgrade refusal and dependency-aware cash-review migration replay.
Dedicated test DB/schema/public PHP/private customer storage preflights passed.
Development migration (5 SQL), mapping/schema and container lint passed.
Final checkpoint and backup verification are in `/workspace/phase-2-status.md`.
Logs/JUnit:
`/workspace/phase-2-logs/cash-settlement-request-*`.

This is functional change 5/6 after full baseline 2.45 / 7e09aad (1628 tests /
10480 assertions); no full backend run for this increment alone. Next: authorized
approval plus atomic linked residual posting, then the sixth-change full run.
Historical settlement/payment correction links, broader reports, frontend and the
other remaining V3 work persist. Canonical V3 and frontend are unchanged.
