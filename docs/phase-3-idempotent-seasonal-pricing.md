# 3.93 — Retained acknowledgements for keyed seasonal pricing changes

Existing scoped seasonal pricing has version/overlap/access safeguards but an uncertain create
or archived mutation could not be retried exactly. Accept optional requestKey for create,
update and archive without changing unkeyed API behavior or HTTP response shapes. Native UI
will always provide a new key per intended command. Preserve original accepted rental prices.

SeasonalPriceCommand retains immutable original company/agency, rule FK, actor/time, operation,
normalized request input and accepted metadata snapshot. Unique scoped key, RESTRICT rule FK
and protected downgrade. Agency/policy locks and fresh explicit pricing.view/vehicle.view/
pricing.manage checks precede replay lookup. Same operation/source/key/input returns its
original acknowledgement even after later changes or archive. Changed operation/source/key
case/input conflicts; JSON object order does not matter. A keyed no-op retains acknowledgement
without new rule version or audit. Failed save/audit/acknowledgement rolls back together.

Ordinary active-only seasonal reads/writes still hide archived rules. Historical replay checks
original rule agency/company directly against retained rows, avoiding the ORM active-only
filter for that ownership check alone. It does not reopen the archived rule or expose current
foreign-vehicle details. Reject corrupt original attribution. Create/update reply remains
accepted metadata; archive retains its existing204 response. Legacy callers without keys keep
existing behavior; no automatic new rule activation, pricing calculation or rental repricing.

Migration Version20270102132500 adds seasonal_price_command, tested only in agocar_test;
accepted acknowledgements block downgrade. Register its table in test isolation reset. An
initial omitted reset and a detached transfer fixture were corrected. A focused diagnostic
also exposed the archived lazy-relation lookup; the historical ownership check now handles
that explicitly. Diagnostic catchExceptions override was removed. Failed focused evidence is
retained; final seasonal-command-contract passed38 cases147 assertions with zero errors/failures/skips;
schema preflight passed. Functional commit is recorded in the live counter.
No full regression, production migration, deployment, API restart or frontend change in3.93.
Next3.94: selected-agency/per-vehicle seasonal management and native effective-price preview.
