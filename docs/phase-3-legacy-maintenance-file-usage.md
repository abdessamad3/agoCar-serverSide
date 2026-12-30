# Increment 3.12 — registered maintenance file lists and technical evidence

Company storage usage now includes oil-change single/listed attachments, repair
and AdBlue file lists and technical-inspection evidence. It scans rows with
bounded keyset pagination and expands only explicit JSON lists. Non-list JSON,
objects or unsafe individual references are findings, not silently empty usage.
Repeated references in one list or across scalar/list fields count their actual
canonical bytes once. Empty lists consume no file bytes. Files remain untouched.

Maintenance evidence follows its registered expense's company. Technical evidence
can validly have no expense; its required vehicle then supplies company ownership.
When both exist but their companies disagree, the report flags a scope mismatch
without reading the file. Technical evidence for archived vehicles remains in the
usage total. No current vehicle transfer is guessed into a financial operation.

Fixed historical prefixes cover vidange, reparation/damage-receipts, adblue and
technical-inspection/compliance. Ambiguous basename, traversal, foreign-prefix,
URL and link safeguards remain. No names, proof contents or private descriptions
enter the response. The subtotal still excludes inspection/damage/old-credit,
unregistered/global/embedded data pending their inventory, and enforces no quota.

Verification:25 affected tests /118 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. Covers multiple/duplicate maintenance references,
malformed list items and JSON-object lists, technical ownership mismatch and a
valid technical record without an expense, plus all previous scoped/archived/
legacy/private meter checks. The initial 23-check pass prompted the additional
valid no-expense and malformed-object cases; the final 25-check run passed.
No production migration, file movement/deletion or full backend regression.
Evidence: /workspace/phase-2-logs/legacy-maintenance-file-usage-final.*.
