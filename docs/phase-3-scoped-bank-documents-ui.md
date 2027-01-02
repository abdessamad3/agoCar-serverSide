# 3.92 — Independently delegated private bank document interface

Frontend 83c7ec7a787df4cf7e761043830cff78164debe5; backup/frontend-3.92 verified. Reuse3.91 native metadata choices and
existing private document/limits APIs. Global financing entry and vehicle composition now
support vehicle.view plus independent document_view/document_upload without financial report,
bank table management or payout permissions. Aggregate roles are not unioned across agencies.

On-demand minimal contract choices retain original registration after transfer/archive; choose
only listed contracts. Select known contract/table-version/actual-payment/closure targets by
native labels, version/sequence and event time; no hand-entered event IDs or financial fields.
Strict scoped bounded pagination/type/version metadata checks and whitelisting. Documents can
be listed across the contract or filtered to an explicit target. Upload requires a selected
known target. View-only cannot upload; upload-only cannot list/preview/download existing files.

Protected original bytes and private WebP display variants use authenticated scoped Blob reads,
exact native endpoint/MIME/size checks, safe fixed download names, no public storage URL and
object URL revocation on close/context/destroy. Keep old originals readable when limits change.
File preflight uses fresh effective separate image/PDF limits; PDF/JPEG/PNG/WebP/HEIC/HEIF only,
with native MIME authoritative and optional note. Server stores private original/display files
and scoped metadata; no payment/expense/closure/table mutation is created by attaching evidence.

Capture immutable file, target, financing endpoint, optional note and UUID for identical manual
retry after unknown outcomes. Reject mismatched upload proofs without unlocking. Definitive
refusal clears pending command and requires fresh limits. Context/target/source changes cancel
private work and erase local draft/URLs. Temporary sibling disable preserves drafts. Source/
target navigation is locked through unresolved upload; global directory/payout/definition locks
compose while the active document retry stays usable. Success reloads only authorized documents.
EN/FR/AR text, touch controls, existing theme variables and responsive image previews.

Evidence: bank-documents-ui and bank-document-entry-ui. 117 initial clean Chrome cases plus35 final entry/composition cases,32 overlap =120 distinct
verified cases. The three new entry/composition cases were checked after the initial cohort
compiled. Production build passed with only the existing stylesheet/CommonJS warnings.
The already completed native contract suite3.91 (45 cases443 assertions) covers unchanged
uploads/downloads/limits/target scope and the metadata choices; it was not repeated for UI-only
source changes. Production milestone bank-documents-production-build. No full regression,
new native source/schema, live migration, deployment, API restart or preview server.
