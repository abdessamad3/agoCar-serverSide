# Increment 3.08 — independent read-only backup evidence verification

PrivateBackupSnapshotVerifier reads an existing private snapshot independently of
its original source tree or database dump. It validates manifest identity/format,
dates and file-reference types, unique relative source/path identities, exactly
one nonempty prepared database dump, digest/size consistency and the actual bytes
of every unique referenced blob. Same-size corruption, missing/linked files,
traversal (including Windows separators), duplicate identities and unsupported
claims/fields fail closed. The returned manifest digest can bind later reviewed
operations to these exact manifest bytes. It is an integrity hash, not proof of
authenticity against a compromised backup administrator or storage host.

Verification uses a shared nonblocking store lock, does not create a missing
store, and does not modify originals, blobs, manifests or permissions. It reports
integrityVerified separately from applicationRestoreValidated=false,
databaseConsistencyValidated=false and remoteTransferVerified=false. It is an
internal service, not a public backup download/restore endpoint. A successful
hash check alone is never called a successful application restore or PC transfer.

The writer now rejects nonportable control/backslash filenames before publishing
and bounds manifest size to the verifier's supported 64MiB limit. An oversized
manifest fails without publishing a false success; larger catalogs would require
a streaming manifest format before raising this implementation limit. Historical
supported manifests keep their format and remain independently verifiable after
source removal. No existing file retention/deletion is performed.

Verification:41 affected tests /85 assertions, exit0, zero failures/errors/skips;
container lint and schema validation passed. Includes all snapshot-writer checks
plus independent corruption/missing/link/duplicate/traversal/manifest/date/type/
database-reference failure cases, no-source verification, write-lock exclusion
and read-only behavior. Disposable files only; no live snapshot/DB export, remote
PC connection, production migration, application restore or full regression.
Evidence: /workspace/phase-2-logs/backup-snapshot-verification-final.*.
