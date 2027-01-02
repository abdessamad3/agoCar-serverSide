# 3.91 — Purpose-limited native bank document choices

Existing V3 independent financing.document_view/document_upload delegates need selectable
contracts and historical targets without unrelated financial-report/table/payout authority.
Add GET vehicle-financing/document-sources and GET {id}/document-targets?targetType=...
with the existing vehicle.view plus either document grant, selected agency only. No owner
shortcut, new business permission, financial read widening or monetary mutation.

Sources expose original financing ID, vehicle ID/registration, company/agency, bank name and
contract reference only. Retain the original first bank-table registration across vehicle
archive/agency transfer; reject inconsistent original attribution. Optional exact vehicle ID
and strict bounded native pagination, no unsupported filters. No basis, amounts, debt state,
accounts/balances, audit reasons, paths or file digests are exposed.

Targets require a known owned financing and explicit financing/schedule/payment/closure type.
Return only type/ID, version or payment sequence where applicable and native event timestamp.
Each target is rechecked against the original contract/company/agency. Include historical
payments and closure targets even after full payment/closure; no current-state inference or
financial recalculation is needed for document attribution. Native pagination avoids unbounded
historical lists. Register both actions as reads in the workspace boundary; private no-store.
Existing upload/list/download permission separation and immutable event ownership remain intact.

Focused existing document suite plus new choices, role/permission, malformed query, original
agency, corruption, minimal payload and zero-write checks: bank-document-choices-contract.
45 clean focused cases443 assertions passed, zero errors/failures/skips;
schema preflight passed in agocar_test. Commit is recorded in the live counter. No schema/migration, frontend change, deploy,
API restart or full regression. Next3.92 connects private document UI to these known choices.
