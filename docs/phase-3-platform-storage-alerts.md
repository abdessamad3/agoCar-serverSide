# Increment 3.04 — deduplicated private platform storage alerts

The approved80-percent warning now has persistent platform-only alert episodes
and a private recipient inbox. POST /api/platform/storage-alerts/check probes the
configured backend volumes, updates capacity/failure state and notifies active
ROLE_PLATFORM_ADMIN recipients. Repeated checks of the same active condition
update current metrics without creating more notifications or resetting read
state. Recovery resolves it; a later threshold crossing reactivates the same
recipient notification as unread. Newly added platform administrators receive
an existing active warning without resending it to everyone else.

GET /api/platform/storage-alerts is scoped to the current active platform user,
with bounded pagination, active unread count and optional resolved history.
POST .../{id}/read changes only that recipient's read state. Reading does not
clear the physical capacity warning. Tenant owners, revoked platform roles,
recipient/body injection and another administrator's notification IDs cannot
read or change server alerts. Current metrics and last notification time are
separate; inbox order follows notification time rather than every metric refresh.

PlatformStorageNotification has a dedicated table/FK to PlatformStorageAlert,
completely outside legacy/tenant Notification feeds, bulk reads, counts or SSE.
Thus old tenant notification interfaces cannot expose server status or change
platform inbox read state after a role change. No company files, paths, account
balances or financial notifications enter this feed. A failed probe creates its
own warning and does not falsely resolve a previously high but unmeasured volume.
A measured move to a new configured volume resolves the old warning but retains
history. No file is deleted, blocked, moved or charged by these alerts.

app:storage:check uses the same serialized monitor and deduplication for a local
operator/host scheduler. It fails when capacity cannot be measured. It does not
install a scheduler or send email/external messages. Actual periodic scheduling
remains deployment integration work; the native command was not executed against
real development recipients. CLI behavior/delivery are tested only with disposable
fixture users. V3 month/snooze controls concern compliance reminders and are not
silently added to storage warnings here.

Migrations Version20261230181519 and Version20261230182116 add monitor state/seed
and private per-user notifications, with protected downgrade for observed warning
history/recipient state. Only the dedicated test schema was migrated. The monitor
row serializes concurrent checks; rows are reused rather than accumulated per
poll. Ordinary notification read operations do not create noisy activity logs.

Verification:23 tests /105 assertions passed, exit0, zero errors/failures/skips;
schema and container lint passed. Scope covers warning episodes, no repeat spam,
recovery/re-crossing, independent reads, failure/recovery, legacy inbox isolation,
new administrators, recipient/owner/revoked-role denial, manual API/local command,
volume relocation, bounded reads, downgrade protection and existing capacity/
role/command regressions. An early test continued using a manager closed by an
expected denied transaction; reordered its fixture insert before that denial.
No production permission relaxation or full backend regression.
Evidence: /workspace/phase-2-logs/storage-alerts-final.*.
