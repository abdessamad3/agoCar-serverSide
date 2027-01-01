#3.53 — Actual physical cash count and immutable reviewed-period UI

Frontend4b776c1b7dfd04a2eb0b5a136fff550b9afa9a2e backup/frontend-3.53 verified.
Collapsed selected ordinary-cash preview/count/history, scoped financial view and
independent financial.cash_review_record for recording. Native reviewVersion0 and
entry cutoff are preserved (not account/opening versions). Counts start blank with
explicit physical-count confirmation; refresh clears old count/confirmation. Discrepancy
requires a reason; matched counts allow none. Native server supplies expected amount,
difference, status and recorded time. No browser sum, cash posting, income or settlement.

Frozen period/count/reason/key for identical uncertain retry; definite stale boundary
requires refresh. Validate original scope/period/count/expected amount/zero new cash
proof before parent directory reload. Newly loaded review history invalidates a known
stale preview. Historical differences remain neutral recorded facts, not an invented
current unresolved/approved status. Review detail only follows a listed proof ID and
bounded entries in its immutable previous/cutoff range; raw ledger times are displayed
unchanged, with no implicit browser-time conversion. Wider native9-digit discrepancies
are retained exactly. Context changes erase/cancel without claiming server undo.

66 clean Chrome cases:21 cash review,19 statement,26 directory/integration.35 native
cash-review API cases176 assertions passed, including period/replay/authority/audit/
no-money-write and opposite maximum balances. Evidence phase-2-logs/cash-review-ui.xml/
log/exit and cash-review-ui-contract.xml/log/exit. Browser assertions0 uncounted.
No production PHP/schema changes. Last production UI build3.50 passed; no fresh build/
full regression/deploy claimed. Next3.54 residual request/owner-decision UI.
