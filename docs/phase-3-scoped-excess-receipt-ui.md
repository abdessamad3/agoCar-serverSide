# 3.69 — Explicit receipt surplus retained as customer credit

Frontendcc024e890bbd764f882d634f410bec533ab236a6 backup/frontend-3.69 verified.
Actual payment form defaults excess consent off. Staff explicitly chooses retention
with customer agreement; amount edits, source refresh, definitive rejection and scope
changes reset it. The native server allocates only current principal and preserves any
consented surplus as customer credit without extra rental income. Payment recording
permission remains independent of financial account balances, credit use and refunds.
The history labels the original receipt's created credit separately from effective
rental allocation and from the current wallet; no automatic application/refund.

Capture consent with the same immutable account/amount/time/reason/version/UUID command.
Verify the native receipt split using exact integer cents (proof integrity only), positive
rental allocation, partition equality, zero outstanding when surplus exists and exact
submitted consent. Never calculate displayed wallet/account/rental balances. Malformed
success and unknown/5xx preserve the command for identical retry, including ordinary
receipts; verified proof alone triggers the real rental parent refresh.

Focused native coverage exposed an older cash-history check ordering regression:
paid cancellation preview looked up a malformed foreign-agency linked credit before
checking its original owned receipt's scope. Move the existing allocation/scope guard
before correction-history lookup so corrupt owned evidence yields409 reconciliation.
Direct foreign-ID protection remains scoped404; no unscoped credit lookup is added.
An integration test URL matcher was also corrected to account for pagination parameters.

73 clean Chrome cases;16 native excess/source/permission/cancellation cases297 assertions;
6 additional affected correction/principal/void compatibility cases166 assertions. Evidence
excess-receipt-ui, excess-receipt-ui-contract and excess-receipt-correction-compatibility
(.xml/.log/.exit). Initial failed logs/JUnit preserved separately and not counted.
No schema change/full regression/deploy/API restart. Last production build3.68 passed.
Next3.70 readonly customer credit directory and actual profile integration.
