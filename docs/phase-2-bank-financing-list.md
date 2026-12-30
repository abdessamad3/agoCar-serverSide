# Increment 2.93 — scoped bank financing discovery

Approved V3 destination 24 (financing) can now retrieve its recorded bank
financing instead of requiring a previously remembered identifier. GET
/api/workspaces/vehicle-financing defaults to all records in the selected
company/agency, newest first, with page/limit (20 by default, maximum 50).
Optional vehicleId filters on the immutable financing vehicle identity. Foreign
or unrelated vehicle filters return an empty list without exposing their data.

Each summary includes original bank metadata and the latest verified bank-table
version/total/reference, without embedding every installment. Full rows and old
versions stay in the existing scoped detail/history endpoints. These totals are
bank-supplied scheduled obligations, not an inferred payment/settlement status.
No repayment, bank balance or cash movement is created by reading the list.

Original company/agency attribution and original vehicle reference survive
archival or transfer. The list does not join the vehicle's new agency or expose
its changed registration. Reads require vehicle.view and either financial report
viewing or explicit schedule management; current denied permissions and inactive
membership apply. All responses are private/no-store. Pagination/filter bounds
are validated and corrupted schedule totals conflict rather than being displayed.

The shared history pagination validator now also serves listing, without changing
its accepted limits. No new schema, role defaults or bank integration.

Verification: initial focused 4 tests / 53 assertions and final affected checks
6 tests / 91 assertions passed, exit 0, zero errors/failures/skips. Tests cover
latest version, pagination, vehicle filtering, foreign isolation, archived/
transferred vehicles, read grants/denials, inactive membership, corruption, no
writes, and existing schedule-history pagination. Schema preflight and container
lint passed. No full regression. Evidence: /workspace/phase-2-logs/bank-financing-list-final.*.
