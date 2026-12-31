#3.32 — Fresh frontend entry bootstrap

Frontend: 1b588d8187d9b3d7bdc1e8490f8eaed93e74bb23, backup/frontend-3.32.

Fresh /auth/me response determines legacy/tenant/platform/forced-password/no-access
or error mode. Strict ID/role/boolean validation, shared request, cancellable on
identity change. Cached user/role/company choices never grant authority. Login and
logout emit session identity changes after credential replacement/clear; token
rotation does not. Context discovery clears on new identity, not only logout.

36 focused Chrome cases passed, no failures/errors/skips; reporter assertions0
means not counted. Evidence /workspace/phase-2-logs/workspace-entry-ui.xml/log/exit.
No backend full test, migrations, API restart/deploy or global live UI integration.
Next: entry guards/shell and company/agency chooser with fresh permission UI.
