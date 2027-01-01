#3.65 — Private refund receipt PDF copies and request history

Frontendcd5515331d1c36eee1ea2c44f14efd8154a38456 backup/frontend-3.65 verified.
Actual recorded-refund child requires scoped source views and refund or financial read,
not cancellation, refund execution or generic list.export authority. On-demand native
receipt-request history includes actor/time, reason, standard/extra flag and limit at
that request (-1 unlimited). Native total covers all pages. Historical limit snapshots
do not replace the current live server policy. No auto query, PDF or new money refund.

Explicit POST requests one saved original PDF copy. Extra reason uses independent
receipt.extra_copy; native policy rechecks live limits, permission and required reason.
No unsupported request key or automatic retry: copy issuance is not idempotent. Double
clicks are blocked; every response, including uncertain network/invalid MIME, requires
reviewing fresh history before a new explicit request. Do not invent a new local count.

Private scoped Blob, bounded PDF MIME/size and fixed safe filename; revoke temporary URL
on timeout, source/context change or destroy. Extra-copy reasons remain escaped text.
Copy output never emits financial parent refresh or repeats the actual refund. Actual
refund receipt state stays retained. No physical printer-count claim; these are issued
PDF requests governed by the native copy policy.

41 clean Chrome cases (17 copies,24 actual-refund parent including real child);6 native
copy limit/history/audit/concurrent policy cases105 assertions passed. Evidence phase-2-
logs/refund-receipt-ui and refund-receipt-ui-contract (.xml/.log/.exit). Browser assertions
uncounted. No PHP/schema/full regression/deploy/build. Last production UI build3.63.
Next3.66 explicit applied-credit restoration on paid cancellation with independent
permission and supported fee-funding choices; partial credit fee retention remains its
separate reviewed allocation/consent workflow.
