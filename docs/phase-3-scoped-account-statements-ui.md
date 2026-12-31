#3.48 — Scoped account movements and PDF/Excel statement exports

Frontend7fe155e7c8e9b7c332ac2896ca2a7c87764de91a, backup/frontend-3.48 verified.
Directory opens only a listed account. Fresh scoped account evidence precedes bounded
movement reads. Shared account validation/sanitization is reused without changing
opening behavior; hidden shared-bank global balances/openings remain excluded.
Signed ledger amounts/reasons/actors/offset times are retained, no browser balance
sum or rental-income inference. Calendar bounds remain company-local dates; native
metadata must match the filter. Changed filters restart pagination. Current balance
explicitly covers all movements, independently of the filtered history.

Separate list.export permission; apply changed filters first. Exports use the same
protected scope/date bounds with no pagination, all native matching rows up to100;
413 asks to narrow the range without silent truncation. PDF MIME and native Excel
XML MIME/extension are checked, fixed safe filenames, bounded Blob download, context/
destroy cleanup and delayed URL revocation. No writes, public file route or bank
connection. Context/input changes erase/cancel. Unknown future movement kinds have a
neutral label. No new backend PHP/schema behavior.

60 clean targeted Chrome cases:19 statement,21 directory,18 home,2 root.7 selected
native statement/calendar/scope/export/shared-opening API cases70 assertions passed.
Evidence external phase-2-logs/account-statement-ui.xml/log/exit and
account-statement-contract.xml/log/exit. Browser assertions0 means uncounted.
Last production UI build3.47 passed; no new build/full regression/deploy claimed.
Next3.49: independent account archive/reactivate and state-history UI.

Efficiency workflow resumed per user: complete implementation/integration tests
before a single affected run, avoid redundant successful reruns and duplicate docs.
