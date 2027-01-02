# 3.76 — Independent supplier profile/state management and retained history

Frontend43a853286c420a8ed271d32873c1c2f7e1281087 backup/frontend-3.76 verified.
Known listed supplier mounts on-demand profile/state history. Both current histories must
validate before controls open. Financial read alone permits history; contact updates need
supplier.profile_manage, archival/reactivation supplier.state_manage. Creation expense.record,
role labels and aggregate agency authority confer neither. Archived profiles stay readonly;
reactivation has its own current state version and explicit choice/reason/confirmation.

Profile updates begin from the complete fresh native profile, preserve untouched optional
contact/tax/bank/note fields and explicitly clear only user-chosen blanks. Changed values,
reason and confirmation capture a full immutable version/UUID/profile command. State changes
capture their independent state version, action, reason and UUID. Both validate original
scoped supplier/company/agency/actor/version/time/reason proof; contact before/after snapshots
and state action/status must match. Native source verification, archival and mutation remain
atomic and independently authorized. Neither command changes old expense labels, debt,
operating cost or account money. Successful evidence refreshes the real supplier directory.

Unknown/5xx or malformed success retains identical manual retry and locks directory source,
creation, pagination and closing. Definitive conflict requires fresh history and confirmation.
Older four-contact evidence normalizes missing optional fields to null without invented
changes; changed-field history displays retained originals, actor/time/reason. Review updates
the selected readonly card from validated current profile/state rather than keeping stale
list fields; original list and expense snapshots stay separate. Input/context/destruction
cancels private requests and erases contacts/commands. Shared profile helpers preserve native
limits and creation behavior without inferring state or mutation permission.

77 distinct clean Chrome cases: initial76 plus final53 overlapping52 after the fresh-card
review integration was added.29 native profile/state/grant/retry/archival/rollback/concurrency
cases235 assertions passed. Evidence supplier-management-initial-ui, supplier-management-ui
and supplier-management-ui-contract (.xml/.log/.exit). Browser assertions uncounted.
No native/schema/full regression/build/deploy/API restart. Last production build3.72.
Next3.77 explicit expense definition with optional known supplier/vehicle sources, actual
incurred time and native unpaid/current cost summary; actual payment is a separate action.
