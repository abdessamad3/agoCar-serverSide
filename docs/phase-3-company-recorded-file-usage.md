# Increment 3.16 — separate original-company recorded-byte subtotal

The existing authorized company/platform storage-usage response now includes a
registry subsection aggregated by original company across all agencies. It shows
registered file count and recorded bytes per private category without filenames,
digests, actors, paths or customer data. This is separate from the live native-size
reference inventory: recorded bytes are never added to that total again.

Moving a parent customer or losing its domain references cannot silently transfer
or free immutable original-company file evidence. An out-of-band physical deletion
does not automatically erase the recorded allocation; explicit reconciliation is
needed. Conversely the registry subsection is not a live filesystem/hash check.
It reports measurement=recorded_private_upload_bytes, nativeFileChecksPerformed=
false, coversAllExistingFiles=false, backfillComplete=false and quotaEnforced=false.
Nonpositive corrupted size records are counted as invalid and excluded from the
positive-byte subtotal rather than creating a negative quota credit.

This does not assign plans, activate quota blocking, repair missing files or
backfill legacy evidence. Existing company-wide storage permission/default/
denial and active platform-role checks protect both subsections. Native report
scope and all-media limitations remain explicit.

Verification:34 affected tests /169 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. New cases cover one ledger allocation shared by
multiple references without doubling native sizes, original-company preservation
after a parent scope change, and missing files/deleted references retaining the
recorded allocation. Prior complete company/private/legacy meter checks passed.
Disposable fixtures only; no production migration, real file deletion or full
backend regression. Evidence: /workspace/phase-2-logs/company-recorded-file-usage.*.
