#3.40 — Live vehicle forms and explicit sold filter

Frontend 2a2e02ed5ab85bc88cf815a3fe0c0952d2f8924b, backup/frontend-3.40. See frontend
docs/scoped-vehicle-form-ui.md. Selected agency + vehicle.create/pricing.manage
for Add; metadata edits need vehicle.update. Disabled unauthorized rate is omitted
from payload, changed fields only, exact decimal price strings and typed integers.
No invented year/mileage/rate; positive matching returned ID/scope before profile.
Context change cancels/clears. New car keeps initial draft state; no automatic state
transition or purchase/compliance/weekly-monthly write. Photo grant remains separate.
One supported status selector: all/available for whole period/booked/sold. Sold
clears/hides rental dates and cannot inherit availability. Return to All uses normal
hidden-retired default. Other agreed statuses/multiselect remain subsequent work.

48 clean Chrome cases:14 form,13 parent,11 gallery/detail,8 list transport,2 root.
0 errors/failures/skips; reporter assertion0 means uncounted. Evidence
/workspace/phase-2-logs/vehicle-form-final-ui.xml/log/exit; earlier28/43 overlap.
Latest production build3.37 passed; focused browser bundles compile this increment.
Pair with backend3.39 profile/sold API129 cases533 assertions. No full backend
regression, migration/deploy, API restart or preview. Next pending rental request UI.
