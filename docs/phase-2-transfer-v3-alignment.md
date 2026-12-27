# Phase 2 increment 2.34 — transfer authority aligned with approved V3

The canonical V3 specification is the requirement source. Decision 19.170 states
that account transfers default to company owner/accountant; managers and employees
need an explicit platform-controlled grant. Increment 2.33 incorrectly included
manager in the default transfer roles. This increment removes that default.
Financial-view permission remains required and does not itself authorize a transfer.

The API regression verifies that a manager can read scoped financial history but
cannot create a transfer until explicitly granted financial.transfer_record.
Removing that grant blocks an exact retry without changing the retained transfer
or either balance. Owner/accountant defaults, employee delegation, explicit
denials and current-snapshot authority/funds checks remain covered. The payment
interoperability fixture now grants its manager transfer authority explicitly.

## Approved financial-account requirements and remaining work

| V3 decision | Implemented scope | Remaining approved scope |
| --- | --- | --- |
| 169 — opening balance | Actual opening amount/date, zero default, owner/accountant defaults, retained entry; 2.39: later amount correction with linked difference, reason/date and retained original. 2.43: one whole shared-bank correction with full visibility/all-agency explicit action grants, primary-channel delta and retained snapshot | Existing-account adoption/association workflows, broader financial report/UI integration |
| 170 — actual transfer | Atomic paired entries, no new income, actual confirmation, exact retries; owner/accountant defaults corrected here. 2.41: same-company cross-agency accounts, authority on both sides, shared-bank funds, destination attribution, scoped incoming history and permitted-account options | Broader financial reports/export and frontend integration |
| 171 — actual bank fees | 2.35: optional actual bankFeeAmount, zero default, one linked paid expense/payment and source debit. 2.36: documented expense VAT classification and current cost breakdown, nonrecoverable default | Overall expense/tax report integration remains pending |
| 172 — account archive/reactivation | 2.37: zero reconciled balance/no future pending movement, owner/accountant defaults or explicit grant, retained state history and reactivation; archived accounts reject new entries. 2.42: whole shared-bank lifecycle, global-zero validation, atomic channel proofs and retained history | Association/decommission workflow for retired linked agencies; future pending-money modules must integrate account-specific pending checks before cutover |
| 173 — supplier expense balance | 2.38: scoped supplier/expense definitions, gross/paid/remaining balance and actual partial/full payments without a second cost; optional due dates and retained evidence. 2.44: basic supplier contact editing with explicit grants, versions and before/after history; old expense names remain frozen. 2.45: retained V1 contact names, city, ICE, manual bank details and notes in scoped profiles and evidence. 2.46: explicitly granted supplier archive/reactivation with retained state proof, list status filters and settlement of historical balances. 2.47: private attachments for converted expense records and transfer bank-fee expenses with independent explicit file grants. 2.48: date/vehicle/category/literal search filters with scoped totals and canonical fee predicates | Specialized expense-source conversion, legacy supplier/expense/file adoption, attachment deletion review and expense/payment corrections/refunds |
| 174 — shared company bank account | 2.40: new shared banks with one opening, agency posting channels, platform-controlled per-bank full visibility, hidden balances for limited readers and reconciled global spending funds; 2.42: whole-bank archive/reactivation; 2.43: whole-bank opening corrections | Existing-account adoption, later association/decommission edits, broader reports/export and frontend integration |

An automatically offered reversal of an erroneous transfer was a subsequent
implementation suggestion, not an independently approved V3 decision. It is not
implemented by this increment and is not used to replace the remaining approved
requirements above. No canonical specification change, schema change, frontend
change or production cutover.

## Verification

Targeted authorization, platform membership provisioning, transfer, catalog,
workspace access and rental-payment interoperability verification passed
85 tests / 333 assertions, exit 0, zero errors/failures/skips. Dedicated test
database/schema, public PHP entrypoint and private document storage preflights
passed. The full suite was not repeated for this permission-only fix; the last
full baseline is increment 2.33 (1287 tests / 8588 assertions). Logs/JUnit:
/workspace/phase-2-logs/transfer-permission-alignment.log and .xml.
No remote push/deployment or bank operation. The matrix records partial
implementation honestly and does not mark all transfer requirements complete.
