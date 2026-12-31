#3.35 — Scoped customer detail/document actions

Frontend 478f54869912e56e83f0503e7b4e1f20443631cb, backup/frontend-3.35; see frontend
docs/scoped-customer-detail-ui.md. Customer ID/agency checked before rendering
identity/docs. Financial values optional per same-agency financial permission;
actual zero distinct from missing money. Document view/upload/archive/expiry update
are separate explicit capabilities. Aggregate reading uses explicit record scope;
mutations require selected matching agency. Owner label grants nothing. Upload-only
can upload without reading existing metadata/previews. Date update uses customer.update.
Scoped no-policy fails closed; legacy no-workspace/no-policy preserved. Policy and
identity changes cancel callbacks/revoke Blob URLs. Archive labels en/fr/ar; backend
retention unchanged. Identity refresh after expiry update avoids fetching files again.

46 clean distinct Chrome cases:8 customer detail,18 document,8 parent chooser,
2 root integration,10 gallery.0 failures/errors/skips; reporter assertions0 means
uncounted. /workspace/phase-2-logs/customer-detail-final-ui.xml/log/exit. Earlier21/45
runs overlap, not additional. Last production build3.33 passed; later focused bundles
compiled. No backend full regression, migration/deploy, API restart or preview.
Next: rental detail; customer forms/merge/debt and full platform console still pending.
