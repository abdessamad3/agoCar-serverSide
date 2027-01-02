# 3.88 — Reviewed actual bank payouts with purpose-limited source/account choices

Frontend 9994758091517a43974f006858b5dc92338af322 backup/frontend-3.88 verified.
The selected-agency bank destination now supports both full authorized financing reads and
narrow actual-payout delegates. A global financing directory preserves original contract
attribution after vehicle archive/agency transfer; creating new financing remains inside a
known vehicle. The same composed bank workflow is mounted in vehicle detail. Root and child
permissions require vehicle.view plus their independent report/schedule/payout grants, with
no aggregate union, role-name shortcut or inferred account-directory authority.

Necessary native metadata APIs: GET vehicle-financing/payment-sources and GET {id}/payment-options.
Both require existing financing.payment_record plus vehicle.view, selected agency only, strict
bounded pagination and no unsupported filters. Source choices optionally filter a known vehicle,
retain original bank registration and expose only actionable contract IDs/labels/current debt
metadata. They exclude purchase/down-payment basis, audit reasons and financial account balances.
Account choices expose only active local ID/name/kind, including a local shared-bank reference
without its underlying global bank ID/opening/balance. Foreign sources, archived local accounts,
corrupt cash evidence and zero/closed-obligation new-payment account discovery are rejected.
Register these GET actions in the workspace read boundary; no new business permission, migration
or financial mutation was added to metadata reads.

The payout form explicitly selects a known contract, fresh native installment projection and
known source account. User enters actual past date/time, amount and reason, chooses an actual
installment OR an early payout, reviews native proposed bank/account balances under existing
visibility rules, then separately confirms the payment actually happened. No external transfer,
interest calculation, inferred payment date/amount/account or automatic early-payout allocation.
Validate current table/version, stable chosen origin, scoped proposal, amount/time/account,
zero-write preview and exact native proof. Retain immutable cash/remaining-at-payment proof;
reload current native projection after success rather than calculating current balances locally.
A following read failure cannot repeat an already verified payment or erase its proof.

Capture deep-frozen endpoint/body/review/UUID through unknown/5xx/malformed-success outcomes.
Identical retry stays usable when other controls are locked and after later bank changes; no
blind automatic retry. Definitive refusal requires fresh source/account review and confirmation.
Temporary cross-command disable retains drafts; definition and payout locks are separate so
neither disables its own retry. Root same-context navigation is blocked while the bank command
is unresolved. Explicit company/agency changes cancel/clear private state. After verified payout,
a context-checked deferred read refreshes only a known selected financing after its UI lock clears.
Historical/source/account extras are whitelisted; shared balances remain hidden. EN/FR/AR copy
and phone/tablet layout use existing theme variables and touch-sized controls.

132 clean Chrome cases passed across actual payouts, wrapper, global navigation, vehicle detail
and existing bank workflows.33 focused native picker/grant/source/payout/corruption/rollback cases
307 assertions passed. Initial native fixture account label and duplicate test request keys were
corrected; both failed runs are retained as bank-payout-initial-ui-contract and
bank-payout-fixture-key-ui-contract. Final evidence bank-payout-ui / ui-contract (.xml/.log/.exit).
Final production build bank-payout-production-build passed with existing legacy stylesheet/
CommonJS warnings. No full backend regression, deployment, migration or API restart.
Next3.89: explicit reviewed replacement bank tables, stable original installment mapping and
bank-confirmed zero-obligation table evidence. Closure and private bank documents remain next.
