# 3.79 — Documented expense VAT under independent company and user gates

Frontendd459c245c1ca281892b0475d4bc0b91c85975aff backup/frontend-3.79 verified.
Known expense detail mounts on-demand VAT/current-history review with selected-agency
financial access. Classification separately needs expense.vat_classify, a current enabled
platform-controlled company gate and an unarchived source. No owner, expense/payment record,
policy configuration or aggregate union grants this action. Tenant UI never mutates the
platform company policy. Disabled company VAT retains historical classifications/costs.

Default cost is full gross and recovery zero until explicit documented classification.
Input starts blank with recovery/confirmation false; user enters actual VAT (including zero),
recovery choice, reason and confirmation. Gross comes from the native known expense, and
VAT version starts0 independently of payment/expense versions. No tax rate, payment,
refund or debt discount is inferred. Validate complete native scoped history/current/policy,
chronology, original amounts and cost/recovery proof integrity before enabling a form.
Historical policy versions remain historical; later platform versions can govern a fresh
accepted command. Old assessments stay visible when the current gate is disabled.

Frozen classification/version/UUID survives unknown/5xx or malformed success for identical
manual retry, including original evidence recovery after gate changes. Definitive refusal
requires fresh native review and confirmation. Verified success reloads native expense/cost
totals; original gross supplier debt and actual payments stay unchanged. Native reviewed
cost updates the selected card without dropping the loaded VAT review or reconstructing
list totals. Cross-widget locks protect pending definition/payment/classification workflows.
No blind retry, local cost calculation for presentation or newCashMovement beyond zero.
Private history/commands/recovery flags cancel and clear on input/context/destruction.

79 clean Chrome cases including real detail/read/locked retry/native cost refresh;32 native
VAT/default/nonrecoverable/platform-gate/grant/source/rollback/concurrency cases144 assertions
passed. Evidence expense-vat-ui / ui-contract (.xml/.log/.exit). No native/schema/full regression/
build/deploy/API restart. Last production build3.77. Next3.80 scoped private expense attachments,
independent upload/view authority, original downloads and authenticated image displays.
