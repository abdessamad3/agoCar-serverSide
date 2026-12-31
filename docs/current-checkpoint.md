# Current checkpoint — read this before the long history

- Persistent working rules: AGENTS.md; routine reports must not end active work.
- LIVE USER INSTRUCTION: continue authorized V3 work until complete. Do not stop
  at 20 changes or after fixing a failed test. Fix, verify, report concise progress
  and continue. Only genuine missing decisions or hard blockers justify pausing.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Work productivity counter: docs/work-counter.json and docs/work-counter.md;
  CLI scripts/work_counter.py. Started after verified 2.85 at the user's request.
  Each completed, tested, saved functional increment counts once; its test runs,
  retries and docs do not add tasks. Baseline is zero after 2.85; read the counter files for live completed totals.
  Weekly totals use Africa/Casablanca ISO weeks. Cannot observe subscription credit
  balance: only close/reset cycles when the user reports it. No pause threshold.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current verified increment3.36; backup/backend-3.36 (verify remote SHA).
- Frontendc2ac63ea9040884c8f171f561e796d7a7828869f backup/frontend-3.36: scoped rental
  detail with separate operational/pricing/payment statuses. Money/identity gated
  per same agency and backend visibility; immutable accepted quote uses retained
  snapshot/currency/scope evidence, no current vehicle rate/recalculation.28 clean
  focused/affected Chrome cases passed. No write actions in rental detail yet.
-3.35 customer detail/document independent grants46 Chrome verified;3.34 vehicle
  private gallery31. Scoped document no-policy fails closed; selected-agency writes.
-3.33 live entry/chooser/list UI89 Chrome + production build verified. Aggregate
  authorities remain separate, no combined write grant; unconverted V1 routes go
  to hub. Platform landing currently only personal/password/logout actions.
-3.32 self bootstrap36 browser verified;3.31 password39 API/139 assertions +16
  Chrome;3.29 fleet/rental117/564 and3.30 customer/debtor61/270 verified.
- Next active3.37: customer create/update UI with selected-agency authorization;
  name only required by approved default. Inspect existing scoped writer/controller
  JSON contracts, don't guess extra required fields. Full forms/modules remain.
- Fleet create/update backend is NOT converted yet (only list/show/image methods),
  and catalog currently has vehicle.view/image_upload/archive but no create/update.
  Must implement scoped fleet writer before advertising tenant vehicle forms.
- Latest production UI build3.33 passed; existing giant legacy vehicle CSS budget
  and CommonJS dependency warnings remain. No server was started for preview.
- Use CI=true for frontend tests/builds to avoid persistent Angular cache growth.
  Removed generated cache alone; no DB/media/backups/browser profile removed.
- No production migration, API restart/deploy, full regression or pause threshold.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Sixty later increments after the old 2.71 boundary, 80 since 2.51:
  historical tracking only; no pause, counter reset or full-test restart.
- Next: frontend vehicle/customer/rental details and forms; full platform console;
  continue private gallery selection/archival and inspection media;
  complete media migration and plan/quota coverage/enforcement, plus
  backup execution/success catalog integration. Periodic
  storage checker scheduling belongs to deployment integration. Plan-specific
  upload inheritance and HEIC/display renditions remain with broader V3/frontend
  work. Month/snooze controls in V3 concern compliance reminders; no silent storage
  suppression was added. No market-readiness claim.
- Detail: [3.36](phase-3-scoped-rental-detail-ui.md), [3.35](phase-3-scoped-customer-detail-ui.md), [3.34](phase-3-scoped-vehicle-gallery-ui.md), [3.33](phase-3-live-workspace-entry.md), [3.32](phase-3-fresh-entry-bootstrap.md), [3.31](phase-3-personal-password-workspace-flow.md), [3.30](phase-3-aggregate-customer-reads.md), [3.29](phase-3-aggregate-operational-reads.md), [3.28](phase-3-shared-refresh-lifecycle.md), [3.27](phase-3-verified-workspace-context.md), [3.26](phase-3-private-fleet-images.md), [3.25](phase-3-jwt-api-boundary.md), [3.24](phase-3-authenticated-customer-media-ui.md), [3.23](phase-3-financial-document-images.md), [3.22](phase-3-customer-original-display-images.md), [3.21](phase-3-registered-native-file-usage.md), [3.20](phase-3-private-raster-renditions.md), [3.19](phase-3-reviewed-private-file-backfill.md), [3.18](phase-3-private-registry-backfill-preview.md), [3.17](phase-3-private-registry-integrity-audit.md), [3.16](phase-3-company-recorded-file-usage.md), [3.15](phase-3-private-file-registry.md), [3.14](phase-3-legacy-inspection-file-usage.md), [3.13](phase-3-legacy-credit-file-usage.md), [3.12](phase-3-legacy-maintenance-file-usage.md), [3.11](phase-3-legacy-expense-compliance-file-usage.md), [3.10](phase-3-legacy-vehicle-file-usage.md), [3.09](phase-3-backup-retention-preview.md), [3.08](phase-3-backup-integrity-verification.md), [3.07](phase-3-private-backup-snapshots.md), [3.06](phase-3-platform-backup-settings.md), [3.05](phase-3-company-file-usage.md), [3.04](phase-3-platform-storage-alerts.md), [3.03](phase-3-backend-storage-capacity.md), [3.02](phase-3-configurable-upload-limits.md), [3.01](phase-3-private-bank-documents.md), [3.00](phase-3-bank-installment-payments.md), [2.99](phase-2-bank-zero-restatement.md), [2.98](phase-2-bank-confirmed-closure.md), [2.97](phase-2-bank-payment-history.md), [2.96](phase-2-bank-early-payment-execution.md), [2.95](phase-2-bank-early-payment-preview.md), [2.94](phase-2-bank-funding-basis.md), [2.93](phase-2-bank-financing-list.md), [2.92](phase-2-bank-schedule-versioning.md), [2.91](phase-2-bank-financing-registration.md), [2.90](phase-2-json-snapshot-idempotency.md), [2.89](phase-2-bank-installment-schedule-preview.md), [2.88](phase-2-payment-correction-history-export.md), [2.87](phase-2-excess-receipt-void.md), [2.86](phase-2-excess-principal-correction.md), [2.85](phase-2-excess-payment-correction-history.md), [2.84](phase-2-excess-payment-correction-execution.md), [2.83](phase-2-excess-payment-correction-preview.md), [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
  [2.78](phase-2-credit-fee-review-history.md),
  [verification policy](verification-policy.md).
- Larger scope: /workspace/phase-2-status.md and /workspace/v3-remaining-work.md.
  Broader V3 work and frontend integration remain; no market-readiness claim.
- Canonical /workspace/rental-platform-v3-specification.md unchanged; frontend changed
  in3.24 as described above.
- Destructive tests use agocar_test only; Docker socket
  /run/codex-docker/docker.sock, compose.dev.yaml and
  /workspace/phase-1-cloud.compose.yaml. Host PHP unavailable.
- Authorized backup pushes retain tracked backend Git only, not DB/uploads,
  external docs or frontend. Preserve old backups; commit with [skip ci].
  No PR/merge/deployment/manual CI authorized.
- Communicate concisely in Darija. Explain additions outside approved V3 first.
