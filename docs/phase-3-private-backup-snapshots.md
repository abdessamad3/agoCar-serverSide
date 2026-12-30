# Increment 3.07 — internal private backup snapshot staging

PrivateBackupSnapshotStore stages immutable content-addressed blobs and private
JSON manifests for configured source directories plus an explicitly supplied,
non-empty prepared database dump. It streams files in bounded chunks, hashes the
copied bytes, checks stable source identity/size/timestamps and revalidates existing
blob contents before reuse. Unchanged/shared files occupy one stored blob across
snapshots; changed/new bytes add blobs while old manifests retain their original
references. Snapshot IDs cannot overwrite an existing manifest. The publication
point is an atomic manifest rename after all captured blobs are available.

The destination must be private, outside public/ and disjoint from every source.
Linked directories/files/blobs/locks, non-regular files, missing configured sources,
empty dumps, overlapping roots and invalid IDs fail closed. Files are 0600 and
store directories 0700. One nonblocking store lock excludes concurrent writers;
staging temporaries are cleaned on success/failure. A failed snapshot may leave
unreferenced immutable blobs, but never deletes existing history or publishes a
success manifest. Garbage collection is deliberately not implemented here.

This is an internal service, not an HTTP endpoint or a command that exports a
live database. No native snapshot was run against development/company data. Its
manifest explicitly says databaseConsistencyValidated=false: callers still need
a coordinated dump/media snapshot, complete source inventory, independent verify/
restore checks and successful encrypted transfer to the PC before declaring a
recoverable remote backup. Filesystem timestamp/size checks cannot prove a single
instant snapshot of a live mutable tree, and local power-loss guarantees depend
on the underlying filesystem. No scheduler, retention deletion, live export,
network transfer, production backup or automatic recovery is installed.

Default service wiring covers the three private customer/expense/bank roots only;
legacy/public vehicle/inspection media still require inventory/configuration.
Manifest scope is configured_sources_and_prepared_database_dump, not all V3 data.
Source names are relative and no absolute source paths enter the manifest; the
manifest itself remains private because filenames and dump bytes are sensitive.
The service is not yet called by settings or scripts/backup.sh. Its staging root
is var/private/backup-staging, which needs persistent storage at deployment.

Verification evidence: /workspace/phase-2-logs/private-backup-snapshots-final.*.

Verification:23 affected tests /99 assertions, exit0, zero errors/failures/skips;
container lint and schema checks passed. Disposable temporary trees cover reuse,
changed-file history, shared bytes across roots, nesting, corrupt/linked blobs,
private permissions, concurrent writers, immutable IDs, missing/public/overlapping
sources, nonregular locks and empty dumps, plus backup-settings regressions. No
full backend regression.
