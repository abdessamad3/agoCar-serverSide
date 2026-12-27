# Agency cash/bank accounts and opening ledger (increment 2.20)

This is the foundation for manual payment/refund accounting. It creates separate
agency-owned cash and bank accounts and retains their opening evidence. It does
not yet record customer payments, refunds, transfers or shared-bank operations.

## API and authority

- POST /api/financial-accounts: open an account with retained opening evidence.
- GET /api/financial-accounts: paginated current-agency list, kind cash/bank and
  name search; page/limit are bounded to 100 rows.
- GET /api/financial-accounts/{id}: account and recorded balance.
- GET /api/financial-accounts/{id}/entries: paginated retained opening evidence.

Selected-company/agency headers and financial viewing permission are required.
Opening additionally requires financial.account_open, default company owner and
accountant (V3 169); others need platform delegation. Authority is rechecked under
current account/agency/membership/assignment locks before a write or retry.
Platform role alone confers no tenant access. Foreign/nonexistent IDs return the
same 404; even another assigned agency needs its own selected-agency context.
The new path uses the workspace-aware firewall voter as well as the service
checks. The shared resolver now verifies active membership, agency and assignment
state on refreshed managed objects too: a query predicate from an older snapshot
cannot restore authority that a current locking refresh has revoked.
Responses are private/no-store and controller actions are explicitly allowlisted
at the workspace boundary.

## Opening payload

requestKey (8–80 ASCII letters/digits/underscore/hyphen) identifies a retry within
one agency. name is required (1–100 characters); kind is cash or bank. Optional
openingAmount defaults to 0.00, with exact nonnegative decimal validation and a
maximum of 99999999.99 MAD. openedAt is a required explicit-offset ISO date/time,
valid and not in the future; it is normalized to UTC. reason is required (1–1000
characters). Client-supplied scope, balance, shared status or extra fields fail
validation. Negative/overdraft opening policy is not introduced here.

The account and exactly one opening_balance entry are saved with actor, agency,
company, amount, actual opening time, recording time and reason, atomically with
the audit. Opening balances are existing funds, not rental income, profit,
customer payments or a new cash collection. Values are staff-recorded; the app
does not verify or connect to a bank.

Identical retries return the same account and do not duplicate the opening entry
or audit. Amount formatting and equivalent UTC offsets are normalized; changed
payloads under the same key conflict. Database uniqueness protects agency/request
keys and account/entry keys. A revoked grant blocks replay. Audit failure rolls
back both account and entry. Opening details have no edit/delete endpoint.

## Ledger reads and scope

recordedBalance is an exact decimal string derived from ledger evidence, not a
mutable cached balance. Cash/bank accounts are listed individually without an
invented combined bank balance. Aggregate reads are batched for the current page.
Missing opening evidence, an unexpected entry, conflicting agency/company or an
opening amount inconsistent with the retained account return 409 for review;
the API does not silently substitute zero. Idempotent write checks also use
current locking reads, including under an older transaction snapshot.

These accounts have scope agency and shared false. Shared bank accounts with
restricted movement-only visibility (V3 174) need their separate access model and
are not approximated with a partial balance. Future payment/transfer ledger
writers must extend the opening-only integrity checks and classifications.

## Storage and remaining work

Migration Version20261221164047 adds financial_account and financial_account_entry
with two RESTRICT foreign keys and two unique keys (four SQL statements).
Downgrade and legacy setup/reset refuse to erase existing financial evidence;
test cleanup removes entries before accounts.

Payments/allocation, real refunds, transfer pairs and fees, opening corrections,
archive/reactivate, shared accounts, reconciliations, receipts, entitlements and
frontend integration remain pending. No production cutover is claimed.

## Verification

Final focused account/access/boundary/setup suite: **78 tests / 244 assertions**,
exit 0. Full backend regression: **895 tests / 3223 assertions**, exit 0.
Coverage includes cash/bank separation, zero opening defaults, exact normalized
retries, delegation/revocation, global-role isolation, cross-agency visibility,
strict payloads, inconsistent ledger refusal, audit rollback and current account,
assignment, membership and agency changes against an older transaction snapshot.

The initial focused runs exposed the missing workspace firewall route rule and
an inactive-assignment old-snapshot authorization case. Both were corrected and
the final focused/full suites passed. Interrupted launches without a log were not
counted as verification. Development migration 87 applied (four SQL statements);
schema validation and container lint passed. Test schema, public PHP entrypoint
and private document storage preflights passed; no fresh-schema replay claimed.

Logs: `/workspace/phase-2-logs/financial-accounts-final-focused.log`,
`financial-accounts-full.log`, `financial-accounts-dev-migration.log`,
`financial-accounts-dev-schema.log`, `financial-accounts-dev-container.log`.
No frontend change, remote push or production deployment. Original V3 unchanged.

Increment 2.21 extends the opening-only ledger to include validated rental payment
collections and adds receiving-account options without balance exposure. See
[rental payments](phase-2-rental-payments.md). Opening evidence stays retained;
shared accounts, transfers and refunds remain pending. Earlier limits describe
the original 2.20 implementation.


Increment 2.23 adds [actual full refunds and controlled PDF receipts](phase-2-rental-refunds.md),
including linked negative payment/account entries and current derived refund
state. Earlier limits describe the original increment. Partial refunds, paid-fee
decisions, customer credit and other remaining operations are still pending.

Increment 2.33 adds [manual same-agency account transfers](phase-2-account-transfers.md).
One retained transfer links matching outgoing/incoming entries without new rental
income or customer payment. Both sides reconcile before account reads/spending;
shared accounts and cross-agency allocation remain pending. Earlier limits refer
to their original increments.

Increment 2.37 adds [account archive/reactivation](phase-2-account-state.md) for
reconciled zero-balance accounts, with owner/accountant defaults or explicit
grants, retained history and active-only receiving/refund options. Archived
accounts reject new money entries while historical reads/retries remain usable.
