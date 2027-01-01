#3.51 — Agency transfer history and privacy-preserving exports

Frontendae429a5a5d74296008e1c95f7f6fad62df26f518 backup/frontend-3.51 verified.
On-demand collapsed agency transfer history in financial accounts; selected agency
and report.financial_view, independently from transfer-record authority. Current
company and at least one posting agency must match. Explicit allowlist stores only
visible fields: source fees/debit are kept only for selected-source viewers, never
for destination-only views (even unexpected extra fee properties are discarded).
Hidden fees render as unknown, not zero. No balances or income are computed locally.

Company-calendar bounds/pagination, apply filters before export. Separate list.export,
all filtered native rows up to100, no pagination in PDF/Excel XML requests; exact
MIME/size/safe filenames/Blob cleanup and context cancellation. No writes or bank API.

42 clean focused Chrome cases:18 history/privacy/export,24 directory/integration.
2 selected native export/calendar API cases38 assertions passed, including native
destination-mask export behavior. Cross-agency posting/privacy remains covered by
unchanged3.50 native suite67/375. Evidence phase-2-logs/transfer-history-ui.xml/log/exit
and transfer-history-ui-contract.xml/log/exit. Browser assertions0 means uncounted.
Last production UI build3.50 passed; no fresh build/full regression/deploy claimed.
Next3.52: independently granted ordinary-account opening corrections and history.
