#3.54 — Residual cash settlement request and independent decision UI

Frontend3855df8f10502e57b60833f8ff28f21c4987862d backup/frontend-3.54 verified.
Selected ordinary cash only, financial view for history; independent request and
approval/rejection grants. Request basis comes from latest native count and matching
preview cutoff/version; no arbitrary amount, auto approval or physical money transfer.
Approval requires server eligibility, fresh count/cutoff, explicit residual confirmation
and reason. Stale approval can still be rejected where native permission allows.

Paginated state history, scoped immutable request/decision proofs, original approved
movement distinguished from remaining linked-correction amount and historical balances.
Frozen command and UUID permit identical uncertain retries. Definitive4xx requires
refresh; malformed success remains uncertain. Verified success refreshes the directory
from server balances. Shared proof helper extracted without changing cash-count rules.

90 clean Chrome cases:23 settlement,21 cash review,19 statement,27 directory including
real nested approval and authoritative balance refresh.65 native cash-settlement API
cases546 assertions passed. Evidence phase-2-logs/cash-settlement-ui and
cash-settlement-ui-contract (.xml/.log/.exit). Browser assertion count is uncounted.
No production PHP/schema changes, full regression, deployment or API restart.
Production UI milestone build passed: cash-settlement-production-build.log/exit0;
existing legacy vehicle CSS budget/CommonJS warnings. No deploy/preview opened.
Next3.55 linked correction history for approved cash settlements; execution requires
independent preview and explicit approval, never an automatic consequence of a review.
