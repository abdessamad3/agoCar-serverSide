#3.60 — Scoped customer debts, telephone and server-ranked totals

Frontend7447bc79c3383e332f4765826cc97a0c3cb7802c backup/frontend-3.60 verified.
Collapsed selected-agency finance child requires both customer and financial view;
no role-label grants or aggregate authority. On-demand search/native pagination and
ranking, all-matching grandTotal from server rather than adding this page. Native
outstanding and cancellation-fee fields remain separate; no browser debt arithmetic.

Customer telephone and optional foreign number are displayed, with bounded digit-only
sanitized tel links. Missing contacts remain a dash. Retain only list name/contact/debt
fields, not returned identity-document/email data. Detail follows only a listed ID via
existing scoped customer component. Opening/reading never collects/forgives/refunds debt.
Context/input changes cancel requests and clear contacts, totals and selected detail.
Missing amounts/totals, foreign scope or denied reads never become a successful zero.

43 distinct clean Chrome cases (15 debtors,28 actual finance parent), initial43 and
final affected15 after label correction; do not add overlapping cases.26 native
selected/aggregate customer-read cases140 assertions passed. Evidence phase-2-logs/
customer-debtors-ui, customer-debtors-final-ui and customer-debtors-ui-contract
(.xml/.log/.exit). Browser assertions uncounted. No PHP/schema/full regression/deploy.
Last production UI build3.58; no later build claimed. Next3.61 explicit pre-delivery
unpaid cancellation and its advisory fee review; paid/refund workflow remains separate.
