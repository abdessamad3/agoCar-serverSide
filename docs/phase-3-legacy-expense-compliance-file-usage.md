# Increment 3.11 — legacy expense and compliance file usage

Company file usage now counts legacy expense invoice files, expense-payment
receipts, insurance evidence and vignette evidence. Attribution follows the
registered expense's agency/company; foreign-company references are excluded.
Archives remain counted, including deleted parent expenses and archived insurance.
Actual canonical sizes are deduplicated across private attachments and all known
legacy categories, so insurance/vignette references to one compliance file count
its bytes once. Financial records and account balances are not read or changed.

Allowed legacy directories are fixed per category: depense-documents,
payment-receipts, compliance/insurance and compliance/vignette. For categories with
multiple historical destinations, the stored exact prefix is required; an
ambiguous basename never guesses a directory. Other-category paths, traversal,
URLs and symlinks remain invalid. Reads do not create upload directories, serve
contents, migrate public files or reveal names/paths/private insurer metadata.

Report scope is registered_private_and_legacy_files_subtotal. It still explicitly
excludes all-media completeness, embedded DB media, unregistered uploads, DB and
backups. Maintenance/inspection/damage/old credit sources and ownership anomalies
remain inventory work before company quotas can be treated as complete.

Verification:20 affected tests /98 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. Covers archive/shared-file accounting, company
isolation, unsafe receipts, both historical compliance prefixes, ambiguous-name
rejection and prior private/vehicle/owner/keyset meter regressions. The first
fixture omitted required legacy creation dates; supplied those fixture timestamps
and reran successfully, without changing production validation. No live file
movement/deletion, production migration or full regression.
Evidence: /workspace/phase-2-logs/legacy-financial-file-usage-final.*.
