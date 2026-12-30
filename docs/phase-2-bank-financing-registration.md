# Increment 2.91 — save reviewed vehicle bank financing

Implements the initial persistence step of approved V3 decisions 117 and 119.
POST /api/workspaces/vehicle-financing saves bank metadata, the reviewed schedule,
reason and request key. GET /api/workspaces/vehicle-financing/{id} returns its
immutable initial schedule. No actual payment, cash entry or legacy credit import
is created. Initial obligations must be positive; closure remains a separate step.

Vehicle viewing plus financing.schedule_manage are required to save. Existing
owner/accountant defaults apply; manager/employee require an explicit grant.
Reads require vehicle viewing and schedule management or financial reporting.
Writes recheck current membership and permissions under locks. Scope stays with
the original company/agency even after archival or vehicle transfer, using the
original vehicle reference. Other agencies cannot access it.

The server rebuilds the input and compares the exact reviewed proposal before
saving. Same-key retries return the same financing/version without duplicate
audit; changing the reviewed data conflicts. JSON map ordering is immaterial.
Bank rows retain manual order and exact amounts. Schedule integrity is checked
on reads and retries. Financing, version and audit commit or roll back together.
Migration Version20261230124430 adds only the scoped financing/version tables,
RESTRICT foreign keys and uniqueness constraints; downgrade refuses saved data.
It ran only against the disposable test database, not production.

Verification: 40 tests / 156 assertions, exit 0, zero errors/failures/skips;
container lint and dedicated schema preflight passed. Coverage includes initial
save/retry, changed input, fresh authority, foreign scope, archival/transfer,
manual rows, immutable reference, rollback, corrupt attribution/totals/dates,
JSON order portability and downgrade safety. This was focused/affected testing,
not a full regression. Evidence: /workspace/phase-2-logs/vehicle-bank-financing-final.*.

Next: versioned bank schedule updates/history and separately recorded actual
repayments/closure. No automatic amortization or early-payment distribution.
The historical twenty-change boundary does not stop work or restart full tests.
