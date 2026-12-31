#3.44 — Versioned pending request editing UI

Frontendc8161637352756b71bfffeb1f77ddb65264132c5 backup/frontend-3.44 verified.
See frontend docs/scoped-pending-request-edit-ui.md. Shared intake form explicitly
accepts a fresh selected-agency pending/review_required unaccepted request. Separate
rental.view/update and relation read permissions; no create-only/aggregate authority.
Source ID/version independently retained. Prefill actual relations/dates/places,
replacement IDs require scoped lookups; date changes require whole-period car lookup.
PUT sends expectedVersion and changed fields only/null optional clears. No-op avoids
write, parent reload remains authoritative. No client price or money/status changes.
Accepted/confirmed/unversioned records remain closed to ordinary editing. Price and
call children unmount while editing; uncertainty requires reload, no silent retry.
Context changes erase IDs/searches/places and cancel callbacks without claiming undo.

85 distinct clean focused Chrome cases: initial84 rental-edit-ui.xml/log/exit plus
13 final parent cases rental-edit-parent-final-ui.xml/log/exit (12 overlap, one new
actual parent edit/PUT/reload case; includes latest canEdit ID validation). Browser
assertions0 is uncounted.41 native draft API cases169 assertions passed:
rental-edit-contract.xml/log/exit. No production PHP changes or schema. Last full
production UI build3.43 passed; no fresh build claimed. No backend full regression,
API restart/deployment or preview server. Canonical V3 spec unchanged.
Next3.45 dedicated accepted-pending agreement revision/history; never ordinary PUT.
