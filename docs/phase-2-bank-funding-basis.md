# Increment 2.94 — declared financing basis separate from bank obligations

Approved V3 decision 10 defines financed amount as purchase amount less the down
payment. The bank table remains authoritative for scheduled obligations; its
sum cannot be treated as purchase principal or used to invent interest.

Initial schedule preview/create now accept optional financingBasis with
purchaseAmount and downPaymentAmount. Exact decimal validation derives
financedAmount (150000 minus 30000 equals 120000). Both inputs must be provided
together, purchase must be positive and down payment must leave positive financing.
Preview includes the derived basis, and save compares it against the reviewed
proposal. Identical retries preserve it; changed/unreviewed amounts conflict.

The immutable original financing stores the declared basis independently from
bank-schedule totals. Updates preserve it, even when a revised bank table has a
different total. Reads and retries check its arithmetic and scope. Listing shows
the original basis separately from the latest schedule. Historical records with
no declared basis stay null/unknown; no amount is inferred from installments or
backfilled. Existing version snapshots without a basis remain compatible.

These declared amounts do not record a down-payment cash movement, purchase
payment, bank interest or loan repayment. Real payments remain separate work;
financedAmount is the original financed amount, not a computed current balance.
Authority remains the existing bank schedule/view authority, with no new defaults.

Migration Version20261230133941 adds nullable JSON funding_basis only. It was
applied to the disposable test database; downgrade refuses stored basis data.
Canonical V3 and frontend are unchanged. Existing production records are untouched.

Verification: 20 tests / 117 assertions passed, exit 0, zero errors/failures/skips;
schema preflight and container lint passed. Coverage includes exact arithmetic,
minor units/limits, malformed/missing/negative/fully-paid input, stale/forged
review, retry mismatch, version preservation, unknown legacy basis, original
save/retry, latest list summaries, corruption, no cash writes and downgrade
safety. Evidence: /workspace/phase-2-logs/bank-funding-basis.*. No full regression.
