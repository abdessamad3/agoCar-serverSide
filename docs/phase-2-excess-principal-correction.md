# Increment 2.86 — preserve other settlements when correcting excess principal

The existing reviewed excess-receipt correction can now change its rental
principal allocation. Current other payments and applied credit are retained:
corrected money covers the original agreed rental total less those other settled
amounts, and only its excess becomes the source credit's new capacity. The paid
projection and credit capacity update atomically, without repricing the agreement,
rewriting the original receipt or creating a refund or new payment.

A 700 receipt originally allocated 600 rental/100 credit can be corrected to 500,
leaving 500 paid and 100 real rental debt, with credit capacity zero. If another
100 is subsequently collected, correcting the original receipt again to 650 keeps
its rental share at 500 and retains 150 credit. Other applied credit also counts
as noncash settlement and is preserved. Debtors, further collections and later
cancellation/refund use the corrected principal rather than the original amount.

Immutable proofs validate both principal and capacity at each historical source
version against the original accepted/confirmed total. Existing unchanged-principal
proofs remain readable, and a subsequent current-model adjustment can follow them.
History includes old/new rental allocation and the debt at that correction. Credit
use/refund commitments, source authority, money/ledger limits, counted-cash and
operational guards remain in force. Audit failure rolls back the changed paid
projection as well as the ledger, proof, capacity and versions. No new schema.

Verification:
- Final focused scenarios: 12 tests / 336 assertions, exit 0.
- Final connected correction/credit/refund/fee/history paths: 45 tests / 1158 assertions,
  exit 0, zero errors/failures/skips. These suites overlap.
- Dedicated-test schema preflight and final container lint passed; no full run.
- A refund scenario initially lacked payment.refund in its test actor. The test
  explicitly grants that permission; production authorization was preserved.
- Logs/XML: /workspace/phase-2-logs/excess-principal-*.

The productivity counter starts after 2.85. This is its first eligible completed
functional task; register it once after the implementation commit is saved.
Continue approved V3 work, with no twenty-change or repaired-failure pause.
