# Increment3.29 — permitted-agency fleet/rental reads

Fleet and rental read endpoints now accept company scope without X-Agency-ID,
matching the approved all-permitted-agencies workspace view. X-Company-ID stays
mandatory. An explicit agency header keeps the existing narrower behavior and
cannot fall back to another agency on denial. WorkspaceReadScopes resolves each
active permitted agency separately and retains each authority; global JWT roles,
query bureau/company IDs and another agency's permissions never widen it.

Fleet queries apply the permitted-agency set, search/status/date filters and full
interval availability before counting and stable pagination. Preparation windows
are resolved separately per agency. Details remain company/agency bounded.

Rental queries require car, optional explicit rental bureau and customer ownership
to agree on the same agency, including when both agencies are permitted. Each row
is serialized with that agency's identity/financial/quote rights. Search terms are
also guarded by source agency plus its vehicle/customer-view permissions; hidden
names cannot be inferred through matches/counts. Record filters intersect required
permissions in the same agency instead of borrowing each permission elsewhere.
Responses add bureau to identify the rental's authorized agency for subsequent
explicit-scope actions. No totals are recalculated or financial rows changed.

No new mutation permission, default grant, role aggregation, plan assignment or
advanced cross-agency financial-report entitlement is introduced. This is core
read transport support; customer-directory/debtor reads, other single-agency APIs
and live frontend workspace integration remain separate. Existing writes keep
requiring explicit agency context. No lifecycle/status synchronization on reads.

Verification:11 focused cases /78 assertions and106 affected existing cases /486
assertions passed (117 distinct cases /564 assertions), exit0, no errors/failures/
skips. Existing tests cover selected-agency privacy/search/availability, saved-price
acceptance, confirmation and related scope behavior. Container lint and test schema
validation passed. No schema change, production data change, API restart,
deployment or full regression. Evidence: aggregate-operational-reads.*,
aggregate-operational-affected.* and aggregate-operational-lint.* under
/workspace/phase-2-logs. Customer/debtor aggregate support is next before the full
frontend workspace selector can be activated.
