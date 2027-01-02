# 3.75 — Scoped supplier directory and explicit supplier creation

Frontend229cf1b2caad15351367368c04620d09059122c0 backup/frontend-3.75 verified.
Actual expenses page mounts an on-demand supplier directory. Financial viewing is required
in the selected company/agency; creation separately requires expense.record. Ownership,
aggregate agency grants and supplier.profile_manage do not substitute for creation authority.
No profile editing, archival or payment is inferred from creation or directory viewing.

Default all-state directory, explicit status/contact search and stable applied-filter paging.
Only listed suppliers can be opened; retain native agency/version/state metadata and full
validated profile fields while discarding unrelated financial data. Name alone is mandatory
for creation. Phone/email/address, contact names, city, ICE, manual bank reference and notes
are optional with the native limits. Blank optional text becomes null; no raw bank action.

Freeze the complete profile and UUID for unknown-response retries, locking list/cancel/new
creation while unresolved. Validate scoped current native supplier before list reload; for
an unedited version1 resource, all submitted fields must match. Native exact create retries
return the current resource (including later profile edits/archival), not an immutable original
creation snapshot; preserve that current version/profile without demanding another supplier.
Definitive input rejection permits correction, while malformed/unknown success retains its
original command. Context/input/destruction removes private contact/bank drafts and requests.
Supplier creation does not record an expense, payment, financial debt or account movement.

67 clean Chrome cases including actual expense/supplier integration;24 native creation,
optional-field/backcompat/archival retry/rollback cases156 assertions passed. Evidence
supplier-directory-ui / ui-contract (.xml/.log/.exit). No native/schema/full regression/build/
deploy/API restart. Last successful production frontend build3.72. Next3.76 independently
authorized supplier profile/history and state management, preserving old expense snapshots.
