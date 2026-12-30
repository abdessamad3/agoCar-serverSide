# Increment 2.78 — source-review history/detail with separate viewing authority

GET /api/reservation/{id}/credit-fee-allocation-reviews provides newest-first
paginated summaries; /{reviewId} returns the immutable full review. Financial,
rental/customer/vehicle/pricing/policy viewing grants are required; decision,
restoration and confirmed-cancellation write grants are not inherited or required
for history. Denying those writes still permits authorized reading, while creation
remains denied. Foreign/missing sources and reviews stay 404.

History remains attributed to the original booking agency after an internal car
transfer and stays readable for an archived source, within the original company.
Summaries select only small scalar metadata/amounts, not up to 100 large proposal
blobs. Detail is one bounded recorded proposal. Positive bounded pagination and
100-row page limit; unknown/scope-injection filters rejected. Invalid recorded
consent/amount shapes fail closed. Every read marks requiresFreshValidation=true;
stored consent does not assert current eligibility or allow execution.

Booking state/version at read is separate from immutable source version. Private
no-store JSON. No audit, review, financial or other read side effects. Tests cover
pagination/detail equivalence, no writes, independent read/write grants, scope,
invalid inputs, missing IDs and original-agency/archived history.

Verification: 5 focused/affected tests / 137 assertions, exit 0, zero errors /
failures/skips. Dedicated-test migrations/schema and container lint passed. Logs /
exits/JUnit: /workspace/phase-2-logs/credit-fee-review-history*. No schema/frontend/
canonical V3/default permission edit. Creation/consent regression cases also pass.
Actual financial execution remains pending. Work batch 7/20; keep going on success.
Full regression remains stopped; old full baseline is unchanged.

Latest user instruction: stop after this current fix and its checks to discuss
plans. Completed and verified; work paused at 7/20. No next feature started.
