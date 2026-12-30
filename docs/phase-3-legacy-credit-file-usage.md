# Increment 3.13 — registered legacy credit documents and receipts

Company file usage now includes legacy vehicle-credit document and payment-
attachment paths under the fixed credit-documents and credit-payments directories.
Attribution follows the registered credit's vehicle/company; foreign-company
files are excluded. Archived vehicles retain document/receipt usage. Multiple
references to the same canonical contract file consume one file's actual size.
Missing evidence produces an incomplete finding rather than a trusted zero.

The meter does not calculate or update debt, loan installments, payment history,
financial-account entries or notices. Names, original filenames and document
contents are not returned. Modern immutable bank-document scope remains separate;
legacy loans lack an immutable original-company file ledger, so this is their
current registered ownership inventory, not a reconstruction of transfer history.
Ambiguous/unattributed legacy ownership still requires reconciliation before
complete quota enforcement. Inspection/damage and unregistered/global/embedded
media remain outside the all-media completeness claim.

Verification:27 affected tests /132 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. Covers archived legacy contracts and payment proofs,
duplicate references, foreign scope, missing evidence, unchanged bank balance and
no account-entry creation, with all previous company/private/legacy meter checks.
No live file movement/deletion, production migration or full backend regression.
Evidence: /workspace/phase-2-logs/legacy-credit-file-usage.*.
