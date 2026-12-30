# Increment 2.89 — preview bank-supplied vehicle financing schedules

Approved V3 decisions 117 and 119 now have a scoped schedule-preview API. A user
can provide a count, usual installment, first due date, frequency and optional
different last amount, or enter/edit explicit bank rows. The approved example
12 installments (11 × 2500 and a final 2300) totals exactly 29800 MAD.

Monthly generation keeps the original numeric day, clamped for shorter months
without drifting subsequent dates; weekly/daily intervals are also explicit.
Manual bank rows retain their entered order, dates and amounts, including distinct
rows on one due date. No principal/interest or early-payment redistribution is
inferred. Zero bank amounts stay zero and never imply an actual payment.

The dedicated financing.schedule_manage permission defaults only to company owner
and accountant. A manager/employee needs an explicit platform-controlled grant,
with explicit denials overriding it. It grants this specific workflow, without
requiring unrelated global financial reporting access. Vehicle viewing and current
company/agency membership remain mandatory, freshly checked under locks. Foreign
vehicles are not exposed; an archived vehicle can still have bank obligations
reviewed without being reactivated. Platform access does not imply tenant authority.

This increment is advisory only: no loan, installment, debt, payment, ledger or
audit row is created. Responses are private/no-store. Resource bounds are 600 rows
and the common exact-cents money limit. Save/versioning and actual repayment are
separate remaining steps; legacy unsafely scoped credit routes stay blocked.

Verification: 25 tests / 79 assertions passed, exit 0, zero errors/failures/skips,
including exact bank example, manual edits, same-day lines, monthly leap/year-end
cases, periods, boundaries, owner/accountant/delegation, revocation, archive,
invalid input, no writes and existing permission-catalog checks. Dedicated schema
preflight and container lint passed. An initial test expected 403 for a removed
membership; corrected to the established nondisclosing Workspace-not-found 404.
No production permission weakening, schema migration or full run.
Logs/XML: /workspace/phase-2-logs/bank-installment-schedule-*.

Next: persist the reviewed bank contract/schedule with immutable history and
original agency attribution; actual repayments and bank updates stay separate.
Register this completed preview once, then continue under the no-pause rule.
