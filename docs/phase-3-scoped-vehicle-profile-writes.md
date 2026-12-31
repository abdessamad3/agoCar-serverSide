#3.39 — Scoped vehicle profile writes

POST /api/workspaces/vehicles and PUT /api/workspaces/vehicles/{id} accept strict
bounded JSON profile fields, selected company/agency headers and fresh actor/scope
permission. vehicle.create/update default to owner/manager in the assigned scope;
explicit grants/denials remain separate, and image upload still has no default grant.
Setting prixJour additionally requires pricing.manage. Global roles/stored bureau
never choose authority. Class is explicitly converted in the workspace boundary.

The actor, agency, company membership and agency assignment are refreshed under
write locks before authorization; the vehicle is refreshed/checked under a row lock.
A changed permission cannot be borrowed from an older repeatable-read snapshot.
Agency/creator/status/image/purchase/compliance fields cannot be supplied through
this profile endpoint. Technical text/numbers/booleans and exact non-negative daily
rates are validated; year/mileage/fuel/make/model/rate are explicit creation fields.
New cars retain V1's initial draft state. Lifecycle transitions remain in their own
workflow; the status-write guard is never disabled. Retired profiles require the
dedicated history/correction workflow. Weekly/monthly/purchase/compliance fields
remain untouched for their later dedicated V3 integrations; not silently removed
from the final agreed scope. Technical VIN/doors/power round-trip in scoped reads.

Profile mutation and activity history commit atomically. Failed audit rolls back
create/update; no-op update does not duplicate audit/timestamp. Changing current
vehicle rate leaves existing rental rates/totals/paid status and immutable accepted
quote records unchanged. No account ledger movement, price reacceptance, rental
lifecycle synchronization or public/private file write occurs.

Correction to3.38: V3§6.4 explicitly allows a sold-car filter. Ordinary reads still
exclude sold/archive; voitureStatus=vendu returns only permitted sold cars. A sold
car never receives period availability=disponible/reservee, and combining sold with
those rentable filters returns no rows. Archived listing stays out of the ordinary
endpoint; its access design remains in the agreed archive work. Existing historical
details/rentals remain viewable under their own scope/permissions.

Verification:90 writer/catalog/boundary/operational cases412 assertions plus39
provisioning/access cases121 assertions =129 distinct cases533 assertions,0 errors/
failures/skips. Evidence scoped-vehicle-writes-final.xml/log/exit and
vehicle-grant-provisioning.xml/log/exit; schema/mapping/container lint passed.
Explicit platform grant allows an employee to create without legacy admin, grants
neither edit nor photos, and can be revoked with the same token. Earlier29 initial and89
pre-sold-filter cases overlap with the final run. No full backend regression,
production migration, frontend change, API restart/deploy or preview server.
Latest frontend3.37 customer forms52 Chrome + production build passed. Remaining
vehicle forms, acquisition/lifecycle/media/quotas/platform console are not complete.
