# Phase 2 increment 2.27 — explicit noncash credit use

V3 19.123 requires customer agreement and retained source/target links, without
another cash receipt. POST /api/reservation/{id}/credit-uses applies one retained
overpayment credit to another confirmed rental for the same customer and current
agency. Cross-agency/company/customer allocation remains unavailable. The target
must be active and match its accepted agreement. Both current rental and credit
versions, a request key, positive amount, customerApproved=true and an agreement
reason are required. The amount cannot exceed either available credit or target
principal remaining. This records the authorized staff member's confirmation of
agreement, not a digital signature or outbound customer communication.

New permission payment.credit_use defaults to owner; platform provisioning can
delegate or deny it independently of cash recording and financial viewing.
Related rental/customer/vehicle/pricing views are still required. Authority is
refreshed under locks; an old token or snapshot cannot retain revoked authority.

One immutable CustomerCreditUse retains original credit/target/price/confirmation,
scope, customer and vehicle IDs, actor, agreement reason/time, source versions,
amount and historical remaining balances. Only the source credit's used_amount
and usage_version projection and the target paid/version cache change. No
Paiement or financial account entry is created and no additional rental income
is recognized. Actual later cash receipt uses the remaining principal after
credit settlement. Exact retries return original evidence, even after another
use, while changed reuse conflicts. Audit failure rolls back all affected state.

WorkspaceCustomerCreditHistory validates actual source receipt/ledger backing,
all retained uses and the credit projection with current reads for writes.
Rental payment history distinguishes applied credit from cash, reconciles both
with the target paid cache and preserves the historical cash-payment snapshot
shape. Customer credit reads expose original, used, available and credit version;
credit has no expiry and source archive does not erase it. Archived customers
still cannot start a new rental or receive a new application. GET on credit-uses
paginates authorized target evidence with consistent snapshot reconciliation and
no account balance exposure.

Migration 92 adds the credit projection and restrictive source/target use evidence.
Downgrade refuses any retained use or changed projection; legacy reset preserves
history. A persisted proof can advance the credit only once. The previous credit
backfill test now unwinds/replays 92 around 91 in the disposable test DB.

At the end of increment 2.27, cancellation (including advisory preview) of a credit-funded
target returns 409 pending a credit restoration settlement workflow. It must not
turn previously applied credit into an invented cash refund. Source rental cash
cancellation/refund remains independent of the original excess credit. Restoration,
credit refunds, corrections, cross-agency allocation, other credit sources,
frontend and remaining Phase 2 operations are pending. No production cutover.

## Verification

Focused credit/compatibility checks passed 53 tests / 792 assertions, including
current committed uses and revoked authority against an older transaction
snapshot. Full backend regression passed 1091 tests / 5981 assertions, exit 0.
Test database/schema, public PHP entrypoint and private document-storage checks
passed. Migration 92 applied in test and development; development schema validation
and container lint passed. Existing-receipt migration backfill test unwound and
replayed 92/91; no full fresh-schema replay claimed. Logs are retained under
/workspace/phase-2-logs/credit-use-*.log. Frontend and original V3 are unchanged;
no remote push/deployment, external communication or bank operation was performed.
Whole Phase 2 remains incomplete.

## Subsequent increment 2.28

[Fee-free cancellation restoration](phase-2-credit-restoration.md) now restores
credit through reviewed paid-cancellation preview/execution with independent
authority. Pure credit produces no cash refund; mixed settlement leaves only
actual cash due. Use history includes linked restoration events. Credit-funded
nonzero cancellation fee allocation and actual credit refunds remain pending.
