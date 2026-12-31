#3.49 — Ordinary account archive/reactivation and retained state history

Frontend3437ee516fcdf49a9cc3dcb52e459784a12819e5 backup/frontend-3.49 verified.
Statement integrates on-demand paginated native state history, exact selected scope
and report.financial_view; write requires independent financial.account_manage_state,
matching fresh history version/status, zero recorded balance and explicit reason.
Shared-bank lifecycle is excluded from this ordinary-account workflow. No local zeroing,
fund movement, ledger deletion or owner/role-label bypass. Native locks recheck live
funds, unresolved cash counts/settlements and future movements before the state change.

Frozen UUID/version/reason/action command; only identical explicit retry on uncertainty.
Definitive rejection requires reload. Scope, action/status/version, reason and zero
new-money proof must match. Old idempotent proofs never overwrite the current status:
parent refreshes the filtered directory, which unmounts stale statement/state controls.
Historical rows are not assumed to be current state. Context changes cancel/erase.

59 clean focused Chrome cases:18 state,19 statement,22 directory including real
nested archive -> directory reload.27 selected native state API cases132 assertions
passed: zero/nonzero/permission/live snapshot/audit rollback/replay checks. Evidence
phase-2-logs/account-state-ui.xml/log/exit and account-state-ui-contract.xml/log/exit.
Browser assertions0 is uncounted. No backend production/schema changes. Last production
UI build3.47 passed; no new build/full regression/deploy claimed. Continue3.50 transfers.
