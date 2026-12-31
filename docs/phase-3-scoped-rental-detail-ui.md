#3.36 — Scoped rental detail and retained quote visibility

Frontend c2ac63ea9040884c8f171f561e796d7a7828869f, backup/frontend-3.36; frontend
docs/scoped-rental-detail-ui.md records detail/limits. Rental row opens read-only
record scope with strict ID/agency validation. Rental/pricing/payment states remain
separate. Money optional and requires own-agency permission+server flag; customer
and car identity are separately checked. Accepted quote amount/currency come only
from the retained snapshot after exact reservation/company/agency and pricing rights
validation; no current car rate or posted-total substitute. Authorized quotation
agents do not gain collected-payment access. Scope changes cancel/clear the view.

28 clean Chrome cases:10 rental detail,9 parent chooser,2 root integration,7 list
transport.0 errors/failures/skips; reporter assertions0 means uncounted. Evidence
/workspace/phase-2-logs/rental-detail-final-ui.xml/log/exit. Earlier10 overlap.
Last production build3.33 passed; later focused bundles compiled. No full backend
regression, migration/deploy, API restart or preview. Rental forms/financial actions
and remaining V3 modules still pending. Next: customer create/update UI.
