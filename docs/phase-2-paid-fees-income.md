# Paid fee differences and scoped recognition report (increment 2.24)

The existing cancellation-fee-decision endpoint now supports the unresolved fee
difference on a paid cancellation, using the same owner-only default and explicit
platform delegation. No new role defaults or money-movement permissions are added.

## Approve or waive only the remaining difference

For an agreed fee of 500 and a collected advance of 300, the retained 300 stays
allocated to the fee. The pending decision is 200: approve creates a receivable
of 200, while waive posts zero and forgives only that difference. It does not
refund or waive the retained 300. The unpaid path remains compatible: with no
advance, the whole fee is pending review.

Current scoped payment history, the original reviewed payment references, paid
cache and all receiving ledgers must still reconcile. Frozen fee and confirmation
terms, original total/identity/geometry, source version, live membership/grants
and audit remain checked. Paid refund history, a positive refund due, legacy or
changed collection evidence, missing ledger openings and zero differences are
excluded. No collection, refund, account entry or rental-total change is created.

The decision's assessedAmount and approvedAmount refer only to the pending
amount. New basis, retainedAdvanceAmount and waivedAmount fields explain it.
The original cancellation assessment stays immutable; its current projection
shows pending zero after a valid decision, the approved/waived difference, debt
flag and recognized fee total. Scoped paymentStatus becomes cancellation_fee_due
while an approved fee is unpaid; pending review uses cancellation_settlement_pending
and a resolved cancellation without fee debt uses cancelled_settled.

Identical requests do not duplicate the decision, debt or audit. Changed requests
conflict; later collection/correction/forgiveness needs its own workflow. Revoked
authority blocks retry and audit failure rolls back the decision and version.

## Financial report and recognition dates

GET /api/workspaces/cancellation-fees is an agency-scoped management report. It
requires financial viewing plus rental/customer/vehicle/pricing/policy views.
Platform role alone does not provide tenant access. Optional from/to parameters
must both be explicit-offset ISO timestamps, with a later exclusive end; they are
normalized to UTC. Default is all history. Page/limit are bounded to 100 rows.
Responses are private/no-store; all summary and page queries share a consistent
transaction snapshot and the same scope/source predicates.

The report derives immutable events, without writing a second income journal:

- retained_advance: the agreed amount kept from an advance, at cancellation time.
- fee_approved: the newly approved receivable, at decision time.
- fee_waived: a non-income waiver event, at decision time.

An October cancellation retaining 300 and a November approval of 200 therefore
recognize 300 in October and 200 in November. A later decision never rewrites the
earlier period. A waiver of a pending amount has zero income effect because the
amount was not recognized before approval. Returning the refundable excess does
not subtract the retained fee a second time.

Exact decimal summary fields distinguish recognizedFeeIncome,
retainedAdvanceIncome, approvedDifferenceIncome and waivedDifferences. A new
recognition event's newCashMovement is zero: an advance was received earlier and
approval is not collection. These figures are not rental revenue, a bank balance,
a full profit/loss report, a VAT computation or a legal invoice.

Events use stable source IDs and include reservation, cancellation, decision,
client and vehicle references without loading full price snapshots. Historical
scope remains the cancellation/decision agency; an internal vehicle transfer does
not move fee income or approved debt to its new agency. Company/source identity
checks prevent cross-company or mismatched-client records from entering totals.
Soft-archived source history remains in the financial report. Existing customer
debt reads retain their current archive constraints and expose the approved fee
component separately from ordinary rental debt.

## Storage and remaining work

No new migration is required: existing decision amounts and retained cancellation
snapshots already hold the evidence. The 89-migration schema is unchanged.
Fee collection/allocation, post-approval correction, customer credit and other
financial operations remain pending, as do shared accounts, transfers,
handover/return, entitlements and frontend integration. Phase 2 is incomplete;
no production cutover or complete accounting implementation is claimed.

## Verification

Compatibility/feature focused suite: **161 tests / 1932 assertions**, exit 0.
Final paid/unpaid decision-status checks: **4 tests / 117 assertions**, exit 0.
Full backend regression: **1013 tests / 4814 assertions**, exit 0. Coverage includes
paid approve/waive without duplicate cash movement, unpaid compatibility, exact
fee debt, original snapshot preservation, period attribution and exclusive UTC
bounds, pagination totals, related-record denials, internal vehicle transfer,
refund compatibility, stale cash/ledger refusal, revocation and audit rollback.

Development schema validation and container lint passed. Test schema, public PHP
entrypoint and private document storage preflights passed. Schema remains at 89
migrations; no new migration or fresh-schema replay is claimed. Frontend and
original V3 unchanged; no remote push or production deployment occurred.

Logs: `/workspace/phase-2-logs/paid-fee-income-focused.log`,
`paid-fee-income-status.log`, `paid-fee-income-full.log`,
`paid-fee-income-dev-schema.log`, `paid-fee-income-dev-container.log`.

## Subsequent increment 2.25

Partial/full collection of approved cancellation fees is implemented separately
in [the fee-payment increment](phase-2-cancellation-fee-payments.md). Collections
reduce the remaining fee receivable and increase recorded cash/bank funds without
changing rental principal payments or recognizing the fee income again. Original
approval terms remain retained; correction/refund and customer-credit allocation
are still separate pending workflows.
