# 3.80 — Scoped private expense originals and authenticated image displays

Frontend daa09deda987ac06d25adf8b7e54e2e5a8a9d446 backup/frontend-3.80.
Known expense detail mounts an on-demand attachment section. Selected-agency financial
viewing is required; expense.attachment_upload and expense.attachment_view are independent.
Ownership, financial/payment permissions and aggregate agency grants do not substitute.
Upload-only delegates receive their upload proof without gaining list or download access.

Read effective native upload limits before submitting. Accept supported PDF/raster/HEIC/HEIF
input, optional note, original File and request UUID only; backend detects MIME and sanitizes
stored names. No payment, VAT, supplier debt or operating cost is changed. Freeze original
file/key/note through unknown or malformed outcomes, with identical manual retry even after
limits change. Definitive rejection unlocks and requires fresh effective limits. Pending
upload locks expense filter/detail navigation and other financial forms, while preserving
existing financial state. Success refreshes only attachment metadata when viewing is granted.

Validate scoped document IDs, MIME, names, byte sizes, timestamps and exact known private
paths; discard storage keys/unrelated data. Preview authenticated WebP renditions, including
HEIC displays, or supported originals. Download original bytes separately with matching
native size/MIME and fixed safe filenames. Today's upload limits do not restrict old originals.
Never request external URLs or unlisted document IDs. Cancel requests, clear private drafts
and revoke object URLs on context/input/destruction; timed download cleanup also applies.

112 distinct clean Chrome cases (initial111 plus final32, overlapping31) (attachments, real expense integration, payment/VAT siblings and
private document service);41 native attachment/grant/idempotency/storage/source/rollback
cases348 assertions passed. Initial UI compile found nullable test-reference type, corrected
before the clean run. Evidence expense-attachments-ui / ui-contract (.xml/.log/.exit).
Initial production build passed; final consolidated build follows exports milestone.
Per-type image/PDF limits are checked before upload with an explicit over-limit message;
backend MIME detection remains authoritative. Final32-case rerun covers this added case. No native/schema/full regression/deploy/API restart.
Next3.81: native filtered expense/supplier PDF and Excel exports under list.export.
