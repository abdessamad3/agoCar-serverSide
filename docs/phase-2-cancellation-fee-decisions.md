# Explicit unpaid cancellation fee decisions (increment 2.19)

`POST /api/reservation/{id}/cancellation-fee-decision` accepts exactly:

- expectedVersion: current positive workspace version (428 when missing)
- cancellationId: positive integer identifying the retained cancellation
- action: approve or waive
- reason: required, trimmed, 1–1000 characters

Invalid fields return 422; changed/ineligible evidence returns 409; unavailable
scoped reservations return 404. Responses are private/no-store. This route is
explicitly allowed after workspace activation; legacy financial actions stay
blocked.

## Eligible decisions and authority

This is the full outstanding-fee decision for a confirmed customer cancellation
with no recorded payment history, no delivery/return evidence and a positive
frozen fee. Company cancellations, zero fees, pending cancellations and paid
settlements are excluded. The cancellation must still match its active accepted
price, scoped confirmation, original agreed total and source geometry. Current
policy settings never reprice a retained agreement.

rental.cancellation_fee_decide defaults to the company owner only (V3 135/136).
Platform administrators may explicitly grant it within an agency. The decision
also requires rental.view, customer.view, vehicle.view, pricing.view, policy.view
and report.financial_view. It does not require or grant cancellation or refund
authority. All authority and relationships are checked again with current locks;
a revoked grant or membership blocks even an identical retry. Platform role
alone gives no tenant authority.

## Evidence and accounting effect

One immutable rental_cancellation_fee_decision belongs to each cancellation.
It saves actor/scope, source version, original client/car IDs, assessed amount,
approved amount, action, reason and UTC time. Approval posts exactly the frozen
unpaid fee as a separate receivable; waiver posts zero. No arbitrary amount or
partial waiver is accepted here. There is no payment, refund, cash/bank movement,
guarantee deduction or change to the cancelled rental's total/status.

The reservation version advances once, atomically with the new evidence and
audit. Identical requests return the saved decision without duplicating debt or
audit. A changed/superseded decision conflicts; later collection, forgiveness of
an already approved debt or correction needs its own retained workflow. Audit
failure rolls back both evidence and version.

The original cancellation remains historical evidence, including its original
feePendingReview fields. Authorized reservation reads separately expose
cancellationFeeDecision as the subsequent decision, with its current review
outcome. A decision cannot silently overwrite the earlier cancellation proof.

## Debt read integration

Agency-scoped customer list/detail, hasDebt filtering and debtors ranking include
approved cancellation fees exactly once alongside ordinary rental debt. The
cancellationFeeDebt component identifies them separately; a cancelled rental's
original agreed total never re-enters ordinary rental debt or rental revenue.
Legacy unscoped balances are unchanged. These existing customer aggregate APIs
keep their numeric read-model format; retained decision amounts use exact decimal
strings and writes never derive amounts from those floating aggregate responses.

Inclusion and totals share the same predicate: approved positive fee, cancelled
zero-total parent, current client/car identity, undeleted related records and
matching agency/company on the decision, cancellation and source relationships.
Queries aggregate in batches rather than loading accepted-price snapshots or
performing a query per customer. Missing financial permission hides both debt
fields and the reservation's decision details.

## Storage and remaining work

Migration Version20261221152529 adds one table and one RESTRICT foreign key (two
SQL statements). A unique cancellation link prevents duplicate decisions. The
migration downgrade and legacy setup/reset refuse to discard decision evidence;
test cleanup deletes the dependent decision table before cancellation history.

Paid cancellation execution and refunds, allocation/collection/correction of fee
debt, post-approval forgiveness, receipts/invoices, frontend and the remaining
Phase 2 work are pending. No automatic penalty, no-show, external bank transfer
or production deployment is introduced here.

## Verification

Focused cancellation, customer/operational reads and debtor compatibility suite:
**177 tests / 1040 assertions**, exit 0. Full backend regression: **857 tests /
3078 assertions**, exit 0. Coverage includes approve/waive, separate fee debt,
combined ordinary debt, batched reads, exact retries, live delegation/denials,
identity/scope isolation, frozen settings, audit rollback and current payment,
delivery, version and decision evidence against an older transaction snapshot.
Development migration 86 applied (two SQL statements); mapping/schema validation
and container lint passed. Test schema, public PHP entrypoint and private storage
preflights passed. No fresh-schema replay or paid cancellation execution claimed.

Logs: `/workspace/phase-2-logs/cancellation-fee-decision-focused.log`,
`cancellation-fee-decision-full.log`, `cancellation-fee-decision-dev-migration.log`,
`cancellation-fee-decision-dev-schema.log`, `cancellation-fee-decision-dev-container.log`.
Original V3 and frontend unchanged; no remote push or production deployment.


Increment 2.24 adds [paid fee-difference decisions and management recognition](phase-2-paid-fees-income.md).
Only the remaining difference becomes approved debt or is waived; retained
advance fees are counted once. Earlier unpaid-only/recognition limits describe
the original increment. Fee collection, correction and full financial integration
remain pending.

## Subsequent increment 2.25

Partial/full collection of approved cancellation fees is implemented separately
in [the fee-payment increment](phase-2-cancellation-fee-payments.md). Collections
reduce the remaining fee receivable and increase recorded cash/bank funds without
changing rental principal payments or recognizing the fee income again. Original
approval terms remain retained; correction/refund and customer-credit allocation
are still separate pending workflows.
