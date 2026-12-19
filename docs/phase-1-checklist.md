# Phase 1 acceptance checklist

- [x] Preserve existing source on an isolated local branch.
- [x] Add repeatable frontend type, browser-test and production-build commands.
- [x] Run frontend checks (55 tests and production build passed).
- [x] Prepare separate PHP/MariaDB dev and test stack with local-only API.
- [x] Add explicit database reset guard and regression cases.
- [x] Complete backend image build and locked dependency installation.
- [x] Run fresh active migrations in `src/Migrations`, validate schema, run guard and backend suites.
- [x] Start dev API and verify frontend/API interoperability.
- [x] Finalize local implementation tickets against the 44-destination/180-decision inventory.

Actual execution evidence and blockers: `/workspace/phase-1-status.md` in the task workspace.
This checklist records implementation status, not a production-release approval.
