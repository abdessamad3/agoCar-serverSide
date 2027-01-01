# 3.73 — Private credit refund receipt PDFs under live native copy policy

Frontend5d1edc65eabe9d7360ae2d6dfda07860ff74a240 backup/frontend-3.73 verified.
Reuse the existing private refund receipt component with an explicit credit source.
Credit mode binds customer/wallet and actual ready refund; rental mode retains original
rental/cancellation binding. Ambiguous simultaneous sources are rejected. Actual known
credit-refund history mounts this child; no arbitrary refund-ID entry or background PDF.

Credit copy history uses the exact customer/wallet/refund path and validates every native
row's refund/actor/time/limit/reason. Its native response lacks the rental history's outer
refundId; common row checks remain mandatory. Copy POST contains only optional authorized
extra-copy reason, never a rental refundId or another financial command. Download a bounded
private PDF using a fixed credit-refund ID filename; existing rental filename stays stable.

The native live copy policy and independent receipt.extra_copy grant govern each issuance.
Old limit snapshots (including unlimited) do not become current authority. Each copy POST
is non-idempotent: no blind retry, automatic issuance or financial write. Every outcome
invalidates local copy history and requires a fresh review before another deliberate copy.
Missing/foreign/ambiguous evidence fails closed; context/input/destruction cancels private
requests and revokes Blob URLs. Counts refer to issued PDFs, not physical printer copies.

81 clean Chrome cases covering both source modes, actual credit refund integration and
existing rental refund behavior;2 native rental/credit receipt policy/copy cases42 assertions
passed. Evidence credit-refund-receipt-ui / ui-contract (.xml/.log/.exit). No native/schema/
full regression/build/deploy/API restart. Last successful production frontend build3.72.
Next3.74 selected-agency expense directory and known expense details in approved finance UI.
