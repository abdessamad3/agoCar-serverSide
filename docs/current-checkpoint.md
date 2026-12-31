# Current checkpoint — read this before the long history

- Message format: every user-facing commentary/final starts `tach: <cycleCompleted> |
  lousbou3: <weeklyCompleted>`. Read live counter, not a checkpoint's older total;
  never count tests/docs/WIP. Rule is persisted in tracked AGENTS.md.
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
- Current verified increment3.40; backup/backend-3.40 (verify remote SHA).
- Frontend2a2e02ed5ab85bc88cf815a3fe0c0952d2f8924b backup/frontend-3.40: live scoped
  vehicle create/edit + one explicit sold filter.48 clean Chrome cases passed;
  metadata-only editor's rate stays disabled/omitted; exact decimal strings and
  changed fields only. Positive returned ID/company/agency required before detail.
  New profile keeps V1 draft state; activation/corrections/finance tabs still pending.
- Backend3.39 b8e81815879be7bbb6da7f7b7c0082c46724148f backup/backend-3.39:
  scoped profile endpoints + sold filter129 distinct cases533 assertions and schema/
  mapping/container checks passed. No current-rate rewrite of rental/quote history.
-3.38 ordinary default excludes sold/archive, clarified3.39 explicit sold choice
  works.3.37 customer forms52 Chrome + production build;3.36 rental detail28,
 3.35 document/action grants46,3.34 private gallery31. Unconverted V1 routes go
  to hub. Full platform console and remaining operational/finance modules pending.
- Next active3.41: pending rental request form with selected agency and real scoped
  customer/vehicle lookup, server-owned provisional pricing. No auto confirmation,
  payment, competitor cancellation or accepted price. Inspect existing draft API.
- Last production UI build3.37 passed; later code compiled in focused browser
  bundles. Old legacy CSS/CommonJS warnings remain. No preview server; on request.
- Dynamic field admin config, lifecycle/media/quotas/backup execution still pending.
  No market-ready claim. Full backend regression remains cancelled.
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
- Detail: [3.40](phase-3-scoped-vehicle-form-ui.md), [3.39](phase-3-scoped-vehicle-profile-writes.md), [3.38](phase-3-ordinary-fleet-retired-exclusion.md), [3.37](phase-3-scoped-customer-form-ui.md), [3.36](phase-3-scoped-rental-detail-ui.md), [3.35](phase-3-scoped-customer-detail-ui.md), [3.34](phase-3-scoped-vehicle-gallery-ui.md), [3.33](phase-3-live-workspace-entry.md), [3.32](phase-3-fresh-entry-bootstrap.md), [3.31](phase-3-personal-password-workspace-flow.md), [3.30](phase-3-aggregate-customer-reads.md), [3.29](phase-3-aggregate-operational-reads.md), [3.28](phase-3-shared-refresh-lifecycle.md), [3.27](phase-3-verified-workspace-context.md), [3.26](phase-3-private-fleet-images.md), [3.25](phase-3-jwt-api-boundary.md), [3.24](phase-3-authenticated-customer-media-ui.md), [3.23](phase-3-financial-document-images.md), [3.22](phase-3-customer-original-display-images.md), [3.21](phase-3-registered-native-file-usage.md), [3.20](phase-3-private-raster-renditions.md), [3.19](phase-3-reviewed-private-file-backfill.md), [3.18](phase-3-private-registry-backfill-preview.md), [3.17](phase-3-private-registry-integrity-audit.md), [3.16](phase-3-company-recorded-file-usage.md), [3.15](phase-3-private-file-registry.md), [3.14](phase-3-legacy-inspection-file-usage.md), [3.13](phase-3-legacy-credit-file-usage.md), [3.12](phase-3-legacy-maintenance-file-usage.md), [3.11](phase-3-legacy-expense-compliance-file-usage.md), [3.10](phase-3-legacy-vehicle-file-usage.md), [3.09](phase-3-backup-retention-preview.md), [3.08](phase-3-backup-integrity-verification.md), [3.07](phase-3-private-backup-snapshots.md), [3.06](phase-3-platform-backup-settings.md), [3.05](phase-3-company-file-usage.md), [3.04](phase-3-platform-storage-alerts.md), [3.03](phase-3-backend-storage-capacity.md), [3.02](phase-3-configurable-upload-limits.md), [3.01](phase-3-private-bank-documents.md), [3.00](phase-3-bank-installment-payments.md), [2.99](phase-2-bank-zero-restatement.md), [2.98](phase-2-bank-confirmed-closure.md), [2.97](phase-2-bank-payment-history.md), [2.96](phase-2-bank-early-payment-execution.md), [2.95](phase-2-bank-early-payment-preview.md), [2.94](phase-2-bank-funding-basis.md), [2.93](phase-2-bank-financing-list.md), [2.92](phase-2-bank-schedule-versioning.md), [2.91](phase-2-bank-financing-registration.md), [2.90](phase-2-json-snapshot-idempotency.md), [2.89](phase-2-bank-installment-schedule-preview.md), [2.88](phase-2-payment-correction-history-export.md), [2.87](phase-2-excess-receipt-void.md), [2.86](phase-2-excess-principal-correction.md), [2.85](phase-2-excess-payment-correction-history.md), [2.84](phase-2-excess-payment-correction-execution.md), [2.83](phase-2-excess-payment-correction-preview.md), [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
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
