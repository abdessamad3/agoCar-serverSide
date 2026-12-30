# Increment 2.88 — export permitted payment correction history

The existing receipt correction history can be exported as PDF or native Excel
XML through /corrections/export/{pdf|excel}. It requires financial viewing and
list.export independently of ordinary viewing/correction authority. The complete
receipt history is exported; pagination/client-supplied filters are rejected.
Direct exports are bounded to 100 corrections and reject longer histories rather
than silently truncating them. Larger queued reports and XLSX remain pending.

Exports show before/after actual amounts, signed differences, credit changes where
applicable, actor/time/reason, current rental allocation and current payment status.
Ordinary void context remains visible alongside its preceding amount corrections;
excess voids appear as their immutable history events. A history report is not a
new payment/refund receipt. The existing renderer preserves decimal amounts,
escapes HTML and keeps formula-like reasons as literal Excel text. No preview
account balances or raw reviewed proposals are included. Headers are private/
no-store with tenant/auth variation and attachment filenames.

Original-agency history remains available after rental archive/internal vehicle
transfer. Current source/credit integrity is checked before rendering; a corrupt
projection cannot produce an apparently valid export. Rendering adds no financial,
proof, audit or version rows. No new schema or production/frontend deployment.

Verification: 9 tests / 164 assertions passed, exit 0, zero errors/failures/skips;
dedicated schema and container lint passed. Covers actual PDF/XML rendering,
complete excess/void and ordinary history, exact signed numeric cells, literal
formula/HTML content, independent grants, unsupported pagination, foreign source,
archived/transfer scope, corruption and no writes. Affected existing history paths
also passed. No full regression restart.
Logs/XML: /workspace/phase-2-logs/payment-correction-history-export*.

Register one completed task after saving this implementation; associated tests
and metadata do not create additional tasks. Continue the approved V3 inventory.
