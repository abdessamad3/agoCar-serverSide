# Increment 3.14 — legacy damage and return-inspection image inventory

Company file usage now includes manually recorded damage photos, damage linked
to delivery/return inspections and explicit return-photo JSON lists. It accepts
only the registered damage-photos category, expands strict lists and deduplicates
one physical image across manual/delivery/return/list references. Archived rental
or vehicle references remain counted. Unsafe/unsupported references are findings,
not trusted zero-byte files; neither original photos nor financial rows change.

Rental ownership prefers its recorded agency, with the vehicle's agency as a
historical fallback when no rental agency exists. Damage with multiple company
links must agree; contradictory manual/delivery/return ownership is flagged for
reconciliation without reading the image. The aggregate exposes no private
paths, names, customer details or photo bytes. Foreign-company inspection files
are excluded. This does not make legacy public media private or activate uploads.

All-media completeness remains false: global account/ParametresSociete media,
unregistered/stateless uploads and embedded database signatures cannot be guessed
into a company quota, and old transfer/orphan ownership still needs reconciliation.
Modern private-file and legacy registered-file usage remain a metadata inventory,
not an authoritative immutable file ledger or atomic quota enforcement.

Verification:31 affected tests /150 assertions, exit0, zero failures/errors/skips;
schema/container lint passed. Covers shared manual/delivery/return/list images,
archived rentals, contradictory parent ownership, foreign inspection isolation,
unsafe list items and historical missing rental agency, with all prior scoped/
legacy/private file-usage checks. Only disposable fixtures; no live file movement,
production migration or full backend regression.
Evidence: /workspace/phase-2-logs/legacy-inspection-file-usage.*.
