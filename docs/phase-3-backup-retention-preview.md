# Increment 3.09 — safe local backup retention preview

PrivateBackupRetentionPreview independently verifies the entire local staging
manifest catalog under a shared lock before calculating candidates. One corrupt,
missing, linked or unexpected catalog entry aborts the preview; it never plans
against only the readable subset. Catalog and per-manifest digests bind the
reviewed set. This is an internal read-only service, not an HTTP/cron deletion job.

New manifests may explicitly classify their schedule as daily/weekly/monthly.
Unclassified/older manifests remain readable and are kept for review rather than
silently assumed daily. Only the selected schedule is considered for candidates;
other schedules stay protected. Daily retention uses local calendar days in the
configured timezone; weekly/monthly use the configured successful-copy count.
The latest verified local copy of that schedule remains protected even beyond
the retention interval. Tied timestamps are retained conservatively, and a
future-clock anomaly cannot displace protection of the last known-time copy.

The preview lists protected blob digests across every retained manifest, and
only lists a candidate's exclusive blobs as potentially released. Shared data
remains protected when any retained copy references it. It performs no unlink,
permission change, source deletion, remote operation or history rewrite.

The response says scope=verified_local_staging_catalog, readOnly=true,
deletionAuthorized=false and remoteSuccessfulBackupCatalogValidated=false.
Verified local staging copies are not successful remote/application backups.
Actual pruning requires a persisted execution/transfer-success catalog, reviewed
scope, integration and the same last-success/shared-file protections. Unknown
snapshots are not garbage. No automatic cleanup was installed or run. The PC
connection and coordinated DB/media/application restore remain pending.

Verification:55 affected tests /117 assertions, exit0, zero errors/failures/skips;
schema/container lint passed. Disposable fixtures cover daily exact boundary,
Moroccan offset/calendar behavior, weekly/monthly counts and adjustments, newest
and tied-copy protection, future-clock safety, old/unclassified manifests,
shared/exclusive blobs, unchanged files/catalog digest, corrupt/unknown catalog
aborts and all snapshot-writer/integrity-checker regressions. No full regression.
Evidence: /workspace/phase-2-logs/backup-retention-preview-final.*.
