# 3.71 — Explicit noncash customer credit application and retained history

Frontendb91a13c4b99f460141cf609a95d9fdaf5c0cf7a0 backup/frontend-3.71 verified.
Real rental detail mounts on-demand retained credit-use history. Four native related views
and either financial view, receipt recording or independent credit-use authority are needed.
Credit-use-only delegates can read use history; full source-wallet browsing still requires
its independent native listing grant (financial view or receipt recording). No new grants
or aggregate authority union are introduced. New use requires a confirmed/priced rental,
fresh current rental history and payment.credit_use, never a role label or financial view.

Actual source-wallet picker emits only a currently listed positive source. No manual ID,
automatic wallet, amount or agreement. Validate original customer/company/agency, versions
and another source rental. Explicit bounded positive amount, agreement note and actual
customer approval capture version/credit version/ID/amount/UUID/reason. No cash account or
receipt is created; native proof keeps cash and new rental income at zero. Server checks
remaining principal/current sources atomically. Proof IDs/versions/amount/consent/reason
must match before the real parent reloads native rental state; no local financial update.

Pending/uncertain command freezes source navigation/selection and permits only an explicit
identical retry. Malformed success remains uncertain. Definitive source conflict requires
fresh use history and a freshly loaded source directory with new approval. Source refresh
invalidates prior choice/amount/agreement. Context/input/destruction cancels private reads.

History distinguishes original available-after-use (historical) from the separate current
wallet. Show retained full restorations or explicit fee-allocation retained/restored split
without reapplying either; validate original use, references, version/amount partitions,
zero cash markers and mutually exclusive restoration/allocation evidence.

98 clean Chrome cases (new use/source picker plus affected customer/rental profile paths)
and24 native use/permission/agreement/version/reconciliation/concurrency/rollback cases420
assertions passed. Evidence rental-credit-use-ui / ui-contract (.xml/.log/.exit).
No native/schema change/full regression/build/deploy; last production build3.68 passed.
Next3.72 actual full/partial customer credit refund and retained outgoing history.
