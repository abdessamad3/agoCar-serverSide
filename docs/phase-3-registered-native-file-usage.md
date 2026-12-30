# Increment 3.21 — native inventory includes recorded private file ownership

Company storage usage now measures private files named by immutable registry rows
as well as current document/legacy references. Canonical filesystem keys still
count bytes once across both sources. Registered ownership takes precedence: a
current customer/expense/bank reference pointing at another company's registered
key produces a scope finding before reading it. Original recorded ownership does
not move because a parent customer moved. Its native file remains counted for the
recorded company, even without an ordinary current domain reference.

A missing recorded file is now visible in native findings even after its parent
references were removed, while recorded allocation bytes remain unchanged. This
prepares correct native accounting for generated display companions: once each
retained file is registered, both actual file sizes enter the native comparison
without adding the ledger subtotal again. The registered_private_files category
covers registered private keys; legacy/current-reference categories remain separate
migration diagnostics. referenceCountIncludesRegistry=true makes the expanded
reference counter explicit, while uniqueFiles/usedBytes remain deduplicated.

Unknown/unsafe configured private roots produce findings rather than healthy zero
usage. This still does not prove all historical/global/unregistered media coverage,
verify every content hash, backfill files, release quota or change permissions.
The original-company allocation subtotal remains a separate recorded-byte measure.

Verification:57 affected tests /343 assertions, exit0, no errors/failures/skips;
schema/container lint passed. Covers no double counting, retained native ownership
after a parent move, missing orphaned owned files and foreign-ownership precedence,
plus existing company/legacy/registry/backfill/permission and file-meter checks.
The earlier parent-move test now expects the owned file to remain in native usage,
reflecting the stronger registered-source coverage. No production changes or full
backend regression. Evidence: /workspace/phase-2-logs/registered-native-file-usage.*.
