# 3.70 — Scoped customer credit liability directory in the real profile

Frontend1fed6de92f2b053f337436ee4ab1ee4c685e4fb8 backup/frontend-3.70 verified.
Actual customer profile mounts an on-demand readonly directory. Selected company/agency,
customer/rental/vehicle/pricing views and either financial view or payment recording are
required exactly as the existing native listing. No authority from role labels, aggregate
agency union or credit use alone; no background fetch or additional account balances.

Show the native all-pages available total separately from per-credit effective capacity,
original capacity after correction, available/used/refunded amounts, original receipt/rental
references and optional native rental-versus-cancellation-fee usage breakdown. No page sum,
netting against customer debt, expiry invention or balance reconstruction. Missing values
remain absent instead of becoming zero. No application/refund action is added by reading.

Validate customer/currency, money/version/time, source IDs, uniqueness, no-cash/income markers,
page metadata and complete optional usage breakdown; whitelist retained rows and discard
unrecognized identity/bank/debt fields. Page changes clear previous balances while loading;
reconciliation failure never becomes zero. Input/context/destruction cancels private reads.

42 clean Chrome cases (31 directory,11 actual customer profile) passed; browser assertions
uncounted. Evidence customer-credits-ui (.xml/.log/.exit). Existing native source listing,
archival/agency/permission/reconciliation compatibility was verified in3.69 and is reused
without repeating an unchanged native run. No PHP/schema change/full regression/build/deploy.
Last successful production frontend build3.68. Next independent noncash credit use UI.
