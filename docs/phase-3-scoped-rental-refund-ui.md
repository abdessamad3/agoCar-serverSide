#3.64 — Independent actual rental refund and scoped obligation review

Frontend39c326fa7fb4728495f0e9443ce518c9b4f47e11 backup/frontend-3.64 verified.
New private GET /api/reservation/{id}/refund-preview provides the current version,
original/remaining refund due and retained actual proof without exposing account
balances, quote or cancellation authority. Existing refund source/history checks keep
historical obligations after customer archival/vehicle transfer and reject corrupt,
foreign or changed collection evidence. No filters/source overrides, money write,
receipt request or printing in this read. Explicit READ_DIRECTORIES registration keeps
the workspace boundary closed for unrelated legacy endpoints.

Actual rental-detail child can use payment.refund plus source views without financial
view, quote-update or cancellation permission. Financial-only viewers read but cannot
refund. Fresh server scope/version, minimal independently granted refund-options, and
only currently listed outgoing IDs; unexpected aggregate balances discarded. Full due
is fixed by native obligation. Explicit actual return confirmation, reason, valid
past device-time (seconds supported) no earlier than cancellation, and UUID required.
No bank transfer initiated or receipt downloaded automatically. Native transaction
revalidates original collections, funds, actual full amount, receipt issuance and audit.

Frozen exact manual uncertain retry; definitive conflict reloads source, malformed
proof remains uncertain. Validate posting/receipt/version/account/amount/time and actual
refund proof before parent GET. Current balance/net paid never estimated in browser.
Recorded refund/due read with no duplicate copy request. Context/input erases/cancels.

41 clean Chrome cases;52 native refund review/actual write/historical/scope/permissions
and workspace-boundary cases615 assertions passed. Initial focused run caught missing
read-route registration (403), corrected before clean final scope/boundary verification.
Initial failed evidence preserved as rental-refund-ui-contract-initial, not counted.
Final evidence phase-2-logs/rental-refund-ui and rental-refund-ui-contract (.xml/.log/.exit).
Browser assertions uncounted. No schema/full regression/deploy/API restart. Production
UI build3.63 passed (cancellation-finance-production-build.log/exit0), existing legacy
CSS/CommonJS warnings; precedes3.64. Next3.65 receipt copy/history PDF request UI with
live native limits/extra-copy permission, no automatic retry of copy issuance.
