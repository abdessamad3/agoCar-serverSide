# Increment 2.68 — local calendar filtering of transfers

V3 financial-report periods: transfer history accepts dateFrom/dateTo using the
server-resolved company/agency timezone and shared strict calendar parser.
Inclusive local days, UTC exclusive next midnight, optional bounds; client zone,
impossible/reversed dates rejected. Matching count/pages use the filtered query.
Legacy unfiltered shape retained. Existing account evidence checks and original
agency visibility remain: destination sees the transfer without source-bank-fee
expense details. No new income, payment, financial/audit write. Tests cover local
midnight, one-sided ranges, destination fee mask, no writes, invalid input and
connected tenant isolation/shared DST cases. Container lint passed separately.

Verification: 11 focused/affected tests / 40 assertions, exit 0, zero errors/failures/skips. Dedicated-test preflights/schema passed. Evidence: /workspace/phase-2-logs/transfer-calendar.*. No full backend run. Counter 17/20; next scheduled boundary 2.71. Last successful full baseline remains 2.45. Frontend/schema/canonical V3 unchanged. Remaining operational corrections, broader V3 and frontend work persist.
