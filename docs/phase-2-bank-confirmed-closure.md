# Increment 2.98 — explicit bank-confirmed financing closure

Approved V3 decisions 12 and 117 distinguish zero recorded remaining obligation
from confirmed closure. POST .../vehicle-financing/{id}/closure-preview accepts
current schedule/payment versions, bank confirmation reference and actual
confirmation time. It requires recorded actual payment evidence and zero current
bank obligation. A positive outstanding obligation cannot be erased by closing.
The bank confirmation must not precede the actual payments.

POST .../{id}/closure additionally requires the reviewed proposal, stable request
key, reason and confirmedBankClosure=true. Existing bank-table management authority
and vehicle viewing apply: owner/accountant defaults; manager needs a separately
delegated grant. Payout permission alone grants no closure authority. Authority is
freshly checked under original-agency/financing locks on save and historical retry.

Immutable VehicleBankClosure preserves bank reference, versions, paid sequence,
actor, reason and confirmation/recording times. An identical retry returns its
original result without duplicate audit; changed data/keys conflict. Confirmation
and audit commit/roll back together. No extra cash, expense, payment, revised bank
installment or write-off is generated. A fully paid loan stays pending bank update
until this explicit confirmation is accepted.

Current financing detail/list and payout history show bank-confirmed closed state;
original payment events retain their event-time flags. New payout/table proposals
are rejected after closure, while identical old payout retries still return their
original immutable result. Foreign agencies cannot access historical financing
following vehicle transfer/archive. Corrupted closure attribution/proposal blocks
current-state reads and retries. Reopening or deleting closure is not introduced.

FinancialActualTime centralizes the existing strict UTC normalization for actual
bank payment and bank confirmation times. Migration Version20261230140740 adds
only immutable closure evidence with unique financing/key constraints and RESTRICT
attribution. Only the disposable test schema is migrated; downgrade refuses saved
confirmations. Separate bank-confirmed zero-obligation restatements, installment
partial-payment mapping and private bank documents remain other approved work.

Verification: initial 17 tests / 114 assertions, then final affected checks
29 / 199 passed, exit 0, zero errors/failures/skips; schema preflight and container
lint passed. Covers explicit confirmation/no cash, pending zero state, stable
retry, blocking new operations with retained old events, positive-debt rejection,
stale versions/confirmation time, manager delegation/revocation, audit rollback,
corruption, original agency transfer/archive, protected downgrade and actual-time,
existing payout-history and stale-table regressions. No full regression.
Evidence: /workspace/phase-2-logs/bank-closure-final.*.
