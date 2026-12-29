# Increment 2.56 — reviewed receipt corrections without a settlement movement

V3 decision 140 now supports compensating receipt errors whose net related effect
is zero, and an explicitly reviewed old error unrelated to the settled residual.
Receipt corrections/voids remain real immutable journal entries. No dummy zero
cash reversal, new customer payment, actual refund or expense is created.

The existing preview accepts optional `settlementEffect: "keep_settlement"` only
with zero `settlementPortion` on every selected receipt. Its returned plan retains
that explicit choice, original residual, source heads, boundaries and versions.
Default related mode still requires positive portions; their signed net may now
be zero. Opposite net reversals and over-consumption remain rejected. An approved
fully consumed settlement can still anchor an unrelated reviewed correction.

Recording recalculates the complete reviewed plan under existing locks and current
financial-view, settlement-decision, context and per-operation correction/void
permissions. A zero reversal stores a null reversal reference and posts only the
nonzero receipt corrections/voids. The batch/version, reason, actor, audit, source
and original count/decision remain retained. Exact retries cannot post twice.
History validates the first real child entry as the boundary when no reversal
exists, contiguous child journal order, zero portions only in explicit keep mode,
the unchanged residual, amounts, actor/time, scope and atomic rollback. Altered
mode, false posting references or mismatched net proof fail closed.

Migration 115 makes only the correction batch's reversal reference nullable;
existing reversal records stay unchanged. Downgrade refuses no-reversal groups.
Earlier empty cash-review replay restores this dependency in order. Ordinary
positive-portion groups retain their previous behavior and response shape.

Initial checks passed 4 tests / 107 assertions. Focused and selected connected
checks passed 47 / 1103, exit 0, zero errors/failures/skips: zero-net groups,
explicit unrelated corrections/voids, consumed residuals, retries, permission and
tenant denials, malformed modes/portions, proof corruption, late child/audit
rollback, downgrade protection, earlier schema replay, and representative old
positive/negative/mixed/void/allocation/current-snapshot paths. Development
migration/schema/container checks passed. Post-replay dedicated test schema
validation also passed, exit 0; its result is retained
with `/workspace/phase-2-logs/cash-no-reversal-*` evidence.

This uses the user's cost-aware workflow: targeted checks instead of repeating
the former broad subset, no full backend run. Counter becomes 5/20 after this
increment; last successful full baseline remains 2.45, next expected after 2.71.
No frontend, canonical V3 or permission-default changes. Dependent delivered/
returned/cancelled/refund/excess-credit flows, revising an already reviewed link,
broader multi-settlement review, UI and reports remain pending.
