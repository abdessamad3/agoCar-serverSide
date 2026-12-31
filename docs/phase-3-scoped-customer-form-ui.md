#3.37 — Selected-agency customer creation and editing

Frontend a63afbf167312e00ff68e02204fa934f859d2b6c, backup/frontend-3.37; frontend
docs/scoped-customer-form-ui.md has detailed scope/limits. customer.create/update
require selected matching agency; owner labels grant nothing. Name-only default
requirement, contact basics + collapsed optional fields, trimmed/length/date/email
inputs. Invalid optional fields expand with validation. Fixed payload whitelist;
server owns scope/creator, updates send changed fields only and explicit optional
clears as null. No financial/unknown fields or automatic duplicate merge/retry.
Positive returned ID required before opening a newly created checked profile. A
create-only grant does not fetch denied lists/details. Context changes cancel and
clear. Client HTTP cancellation does not undo a committed server write. Admin field
configuration and cross-reload/exactly-once create semantics not claimed complete.

52 clean Chrome cases:12 form,11 parent,9 customer detail,18 document,2 root.
0 failures/errors/skips; reporter assertions0 means uncounted. Evidence
/workspace/phase-2-logs/customer-form-final-ui.xml/log/exit; earlier35/51 overlap.
Production frontend build exit0: customer-form-production-build.log/.exit. Existing
legacy vehicle CSS budget/CommonJS warnings remain. No backend full regression,
production migration, API restart/deploy or preview server. Next ordinary fleet
sold/archive exclusion per V3; scoped fleet writer/forms and other modules pending.
