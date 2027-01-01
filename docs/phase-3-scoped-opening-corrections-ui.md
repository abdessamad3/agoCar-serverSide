#3.52 — Ordinary account opening correction/history UI

Frontend6ce8f460f97beda88700962bb8e5305a7bcf1cc9 backup/frontend-3.52 verified.
Collapsed selected-account correction/history, report.financial_view for reads and
independent explicit financial.account_correct_opening for new active-account edits.
No role-label shortcut or shared-bank ordinary correction. Fresh native openingVersion
is distinct from account state version. Original opening, effective opening, reviewed
balance and immutable signed adjustment history remain separate server values.

Exact changed nonnegative amount, actual past offset correction time after opening,
reason and explicit confirmation; no browser balance recomputation. Frozen request
key/version/old/new/time/reason for identical uncertain retry. Scope/ledger/version/
amount/time/reason and zero new expense/income proof must match before parent reload.
No rewriting original funds, actual payments, expenses or physical bank movements.
Archived history stays visible; native locks enforce live version/settlement constraints.
Context changes erase/cancel; no undo-of-committed-HTTP or durable cross-browser claim.

63 clean targeted Chrome cases:19 correction,19 statement,25 directory including real
nested correction -> fresh server balance with unchanged original opening.38 selected
native authority/version/audit/ledger/current-funds cases145 assertions passed. Evidence
phase-2-logs/opening-correction-ui.xml/log/exit and opening-correction-ui-contract.xml/
log/exit; browser assertions0 uncounted. No backend production/schema changes. Last
production UI build3.50 passed; no fresh build/full regression/deploy claimed.
Next3.53 actual cash counting/reviews; no automatic residual settlement.
