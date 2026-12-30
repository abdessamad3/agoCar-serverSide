# Increment 2.77 — immutable customer-approved source allocation review

POST /api/reservation/{id}/credit-fee-allocation-reviews records a complete
current source proposal with explicit customerApproved=true, reason and scoped
request key. It reuses the locked authorized preview (including fee-decision,
financial/cancellation/customer/vehicle/pricing/policy and restoration authority),
reconciles current sources and compares the exact reviewed proposal. A positive
credit retention and complete source choices are required. No default consent.

CreditFeeAllocationReview captures original tenant/agency/client/reservation,
actor, source version, immutable proposal/request and timestamp. Same normalized
consent/request retries return the same record and audit once; changed reason or
sources under that key conflict. Changed booking version/real receipts or altered
proposal conflict; revoked permissions and foreign agency remain blocked. Recording
does not advance the booking, cancel it, modify credit, create debt/refund or post
money. executionAvailable remains false pending dedicated execution proof.

Migration Version20261230062343 creates the indexed scoped-key table and source
FK; downgrade refuses to discard recorded consent. Test fixture cleanup includes
the new table. Customer-approved/current-source constructor invariants protect
association. Review size is bounded (100 source uses / 500 KB) without truncation.
Audit failure rolls back the review and its audit together; prior money unchanged.

Verification: 10 focused/affected tests / 230 assertions, exit 0, zero errors /
failures/skips. Tests include idempotency/no financial writes, false consent,
changed proposal/receipt/version, permissions, scope, audit rollback, protected
downgrade and connected source/aggregate previews. Dedicated-test migrations /
schema and container lint passed. Only agocar_test received test DDL/data; no
production/dev migration or deployment. Logs/exits/JUnit:
/workspace/phase-2-logs/credit-fee-review-record*.

Frontend/canonical V3/default permissions unchanged. Actual retention/execution
remains pending, not silently enabled by a saved review. Work batch 6/20; continue
on success. Full regression stays cancelled; last full baseline remains 2.45.
