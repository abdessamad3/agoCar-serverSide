# Increment 2.72 — explicit fee funding from received money, full credit restoration

Approved V3 cancellation/refund/credit workflows: paid cancellation preview and
execution accept optional feeFunding="cash_only" for a target funded by both
customer credit and real received money. Here "cash" means received funds in a
manually recorded cash/bank account, not a restriction to physical cash.

The option is explicit, not a default priority. With positive fees, applied credit
and received money sufficient to cover the entire fee, preview retains only that
fee from the received money, restores every applied credit use in full, and shows
only the remaining received money as refund due. Example: credit 100 + receipt
200, fee 50 => restore credit 100, retain 50, refund due 150. Cancellation itself
creates no refund/payment/ledger movement. The existing actual refund action,
permissions and evidence record the later real refund. Recognized fees are not
posted a second time. No new debt is created automatically.

Missing/unknown funding, insufficient money, inappropriate zero-fee/no-credit
mode, stale/changed review and revoked restoration authority remain guarded.
The retained funding choice is part of the exact reviewed plan and retry identity;
omitting/changing it on retry cannot advance credit twice. Existing fee-free
and company cancellations remain compatible. Full-credit-restoration proof now
accepts positive fees only when the retained explicit allocation proves cash
funding, zero credit retention and sufficient original collection. Corrupt funding
or original cash below the fee blocks credit availability. Audit failure rolls
back cancellation, restoration and credit balance/version together.

Evidence: initial focused/affected 12 tests / 301 assertions; additional atomic /
proof checks 2 / 43, all exit 0 and zero errors/failures/skips. One proof case was
rerun with extra assertions; these are separate runs, not a full suite. Dedicated
test preflights/schema and container lint passed. Logs/exits/JUnit retained under
/workspace/phase-2-logs/cash-funded-credit-cancel*. No schema, permission-default,
frontend or canonical V3 edit. No full regression restarted after user cancellation.
Partial retention from credit, fee funding across sources and insufficient-cash
fee review remain pending next steps; broader V3 and frontend still pending.
