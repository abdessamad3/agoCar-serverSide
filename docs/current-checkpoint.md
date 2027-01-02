# Current checkpoint — read this before the long history

- RESUMED by the latest explicit user instruction to continue authorized V3 work.
  Finish verified increments and continue without incremental pauses. Keep checks focused;
  the full backend regression remains cancelled unless the user explicitly requests it.
- Message format: every user-facing commentary/final starts `tach: <cycleCompleted> |
  lousbou3: <weeklyCompleted>`. Read live counter, not a checkpoint's older total;
  never count tests/docs/WIP. Rule is persisted in tracked AGENTS.md.
- Persistent working rules: AGENTS.md; routine reports must not end active work.
- LIVE USER INSTRUCTION: continuous authorized V3 implementation until all tasks finish
  or the user asks to stop. Fix focused failures, verify and continue; routine reports are
  not stopping points. Latest continuation supersedes the earlier stop-after3.85 request.
- Full regression remains STOPPED BY USER. Do not restart without a new explicit
  request. Focused and affected-path checks remain required per functional change.
- Work productivity counter: docs/work-counter.json and docs/work-counter.md;
  CLI scripts/work_counter.py. Started after verified 2.85 at the user's request.
  Each completed, tested, saved functional increment counts once; its test runs,
  retries and docs do not add tasks. Baseline is zero after 2.85; read the counter files for live completed totals.
  Weekly totals use Africa/Casablanca ISO weeks. Cannot observe subscription credit
  balance: only close/reset cycles when the user reports it. No pause threshold.
- Backend /workspace/agoCar-serverSide, branch codex/phase-2-company-access.
- Current verified increment3.93; backup/backend-3.93 (verify remote SHA).
-38 clean focused seasonal command/API cases147 assertions, schema preflight passed;
  evidence seasonal-command-contract. Optional scoped idempotent create/update/archive/no-op
  acknowledgements preserve original accepted response after later changes/archive and require
  fresh grants. Corrected archived lazy-ORM lookup and two test isolation/fixture issues.
- Migration Version20270102132500 adds seasonal_price_command, only applied to agocar_test.
  Accepted acknowledgements protect downgrade; no live migration/deploy/API restart.
- Latest saved frontend3.92 backup/frontend-3.92: private bank documents,120 distinct Chrome,
  final production build bank-documents-production-build passed with existing warnings only.
- Active3.94: seasonal rule UI with selected-agency and known vehicle scope, native effective
  price preview, independent pricing.view/manage, reviewed explicit writes and frozen retries.
  Existing API /api/tarif-saisonnier; do not use unscoped legacy branch. Consider adding owned
  company/agency metadata fields for strict UI proof validation without changing permissions.
- User requested remaining-work table (delivered after3.74), then asked if half is complete.
  No reliable whole-product percentage claimed; counter is increments since2.85, not percent
  of complete V3. Continue all authorized work without incremental pauses.
- Full backend regression remains cancelled. No native/schema/deploy/API restart.
- Credit cycle remains open. User work pause does not indicate credit exhaustion/reset.
- Full platform console, dynamic admin field rules, other operational/financial,
  lifecycle/media/quota/backup execution modules remain. No market-ready claim.
- No full backend regression, production migration, API restart/deploy or preview
  server. Offered preview on request after successful3.41 build.
- Use CI=true for frontend tests/builds to avoid persistent Angular cache growth.
  Removed generated cache alone; no DB/media/backups/browser profile removed.
- No production migration, API restart/deploy, full regression or pause threshold.
- Last successful full: 2.45 / 7e09aad, 1628 tests / 10480 assertions. Full run
  after 2.71 was explicitly terminated (exit 137, last displayed 61/2035,
  no complete JUnit). Not an OOM or a completed regression.
- Sixty later increments after the old 2.71 boundary, 80 since 2.51:
  historical tracking only; no pause, counter reset or full-test restart.
- Future backlog: full platform console;
  continue private gallery selection/archival and inspection media;
  complete media migration and plan/quota coverage/enforcement, plus
  backup execution/success catalog integration. Periodic
  storage checker scheduling belongs to deployment integration. Plan-specific
  upload inheritance and HEIC/display renditions remain with broader V3/frontend
  work. Month/snooze controls in V3 concern compliance reminders; no silent storage
  suppression was added. No market-readiness claim.
- Detail: [3.93](phase-3-idempotent-seasonal-pricing.md), [3.92](phase-3-scoped-bank-documents-ui.md), [3.91](phase-3-bank-document-metadata-choices.md), [3.90](phase-3-scoped-bank-closure-ui.md), [3.89](phase-3-scoped-bank-schedule-amendment-ui.md), [3.88](phase-3-scoped-actual-bank-payout-ui.md), [3.87](phase-3-scoped-bank-installment-status-ui.md), [3.86](phase-3-scoped-bank-payment-history-ui.md), [3.85](phase-3-scoped-bank-financing-definition-ui.md), [3.84](phase-3-scoped-bank-schedule-history-ui.md), [3.83](phase-3-scoped-vehicle-bank-financing-ui.md), [3.82](phase-3-scoped-supplier-expenses-ui.md), [3.81](phase-3-scoped-expense-supplier-exports-ui.md), [3.80](phase-3-scoped-expense-attachments-ui.md), [3.79](phase-3-scoped-expense-vat-ui.md), [3.78](phase-3-scoped-expense-payments-ui.md), [3.77](phase-3-scoped-expense-definition-ui.md), [3.76](phase-3-scoped-supplier-management-ui.md), [3.75](phase-3-scoped-supplier-directory-ui.md), [3.74](phase-3-scoped-expense-directory-ui.md), [3.73](phase-3-scoped-credit-refund-receipt-ui.md), [3.72](phase-3-scoped-customer-credit-refund-ui.md), [3.71](phase-3-scoped-rental-credit-use-ui.md), [3.70](phase-3-scoped-customer-credits-ui.md), [3.69](phase-3-scoped-excess-receipt-ui.md), [3.68](phase-3-scoped-credit-fee-execution-ui.md), [3.67](phase-3-scoped-credit-fee-review-ui.md), [3.66](phase-3-scoped-credit-cancellation-ui.md), [3.65](phase-3-scoped-refund-receipt-ui.md), [3.64](phase-3-scoped-rental-refund-ui.md), [3.63](phase-3-scoped-cancellation-settlement-ui.md), [3.62](phase-3-scoped-paid-cancellation-ui.md), [3.61](phase-3-scoped-unpaid-cancellation-ui.md), [3.60](phase-3-scoped-customer-debtors-ui.md), [3.59](phase-3-scoped-linked-cash-correction-ui.md), [3.58](phase-3-scoped-excess-payment-correction-ui.md), [3.57](phase-3-scoped-payment-correction-ui.md), [3.56](phase-3-scoped-receipt-correction-history-ui.md), [3.55](phase-3-scoped-cash-correction-history-ui.md), [3.54](phase-3-scoped-cash-settlement-ui.md), [3.53](phase-3-scoped-cash-review-ui.md), [3.52](phase-3-scoped-opening-corrections-ui.md), [3.51](phase-3-scoped-transfer-history-ui.md), [3.50](phase-3-scoped-account-transfer-ui.md), [3.49](phase-3-scoped-account-state-ui.md), [3.48](phase-3-scoped-account-statements-ui.md), [3.47](phase-3-scoped-financial-accounts-ui.md), [3.46](phase-3-scoped-rental-payments-ui.md), [3.45](phase-3-scoped-agreement-revision-history-ui.md), [3.44](phase-3-scoped-pending-request-edit-ui.md), [3.43](phase-3-scoped-call-confirmation-ui.md), [3.42](phase-3-scoped-price-review-ui.md), [3.41](phase-3-scoped-rental-request-ui.md), [3.40](phase-3-scoped-vehicle-form-ui.md), [3.39](phase-3-scoped-vehicle-profile-writes.md), [3.38](phase-3-ordinary-fleet-retired-exclusion.md), [3.37](phase-3-scoped-customer-form-ui.md), [3.36](phase-3-scoped-rental-detail-ui.md), [3.35](phase-3-scoped-customer-detail-ui.md), [3.34](phase-3-scoped-vehicle-gallery-ui.md), [3.33](phase-3-live-workspace-entry.md), [3.32](phase-3-fresh-entry-bootstrap.md), [3.31](phase-3-personal-password-workspace-flow.md), [3.30](phase-3-aggregate-customer-reads.md), [3.29](phase-3-aggregate-operational-reads.md), [3.28](phase-3-shared-refresh-lifecycle.md), [3.27](phase-3-verified-workspace-context.md), [3.26](phase-3-private-fleet-images.md), [3.25](phase-3-jwt-api-boundary.md), [3.24](phase-3-authenticated-customer-media-ui.md), [3.23](phase-3-financial-document-images.md), [3.22](phase-3-customer-original-display-images.md), [3.21](phase-3-registered-native-file-usage.md), [3.20](phase-3-private-raster-renditions.md), [3.19](phase-3-reviewed-private-file-backfill.md), [3.18](phase-3-private-registry-backfill-preview.md), [3.17](phase-3-private-registry-integrity-audit.md), [3.16](phase-3-company-recorded-file-usage.md), [3.15](phase-3-private-file-registry.md), [3.14](phase-3-legacy-inspection-file-usage.md), [3.13](phase-3-legacy-credit-file-usage.md), [3.12](phase-3-legacy-maintenance-file-usage.md), [3.11](phase-3-legacy-expense-compliance-file-usage.md), [3.10](phase-3-legacy-vehicle-file-usage.md), [3.09](phase-3-backup-retention-preview.md), [3.08](phase-3-backup-integrity-verification.md), [3.07](phase-3-private-backup-snapshots.md), [3.06](phase-3-platform-backup-settings.md), [3.05](phase-3-company-file-usage.md), [3.04](phase-3-platform-storage-alerts.md), [3.03](phase-3-backend-storage-capacity.md), [3.02](phase-3-configurable-upload-limits.md), [3.01](phase-3-private-bank-documents.md), [3.00](phase-3-bank-installment-payments.md), [2.99](phase-2-bank-zero-restatement.md), [2.98](phase-2-bank-confirmed-closure.md), [2.97](phase-2-bank-payment-history.md), [2.96](phase-2-bank-early-payment-execution.md), [2.95](phase-2-bank-early-payment-preview.md), [2.94](phase-2-bank-funding-basis.md), [2.93](phase-2-bank-financing-list.md), [2.92](phase-2-bank-schedule-versioning.md), [2.91](phase-2-bank-financing-registration.md), [2.90](phase-2-json-snapshot-idempotency.md), [2.89](phase-2-bank-installment-schedule-preview.md), [2.88](phase-2-payment-correction-history-export.md), [2.87](phase-2-excess-receipt-void.md), [2.86](phase-2-excess-principal-correction.md), [2.85](phase-2-excess-payment-correction-history.md), [2.84](phase-2-excess-payment-correction-execution.md), [2.83](phase-2-excess-payment-correction-preview.md), [2.82](phase-2-credit-fee-execution-detail.md), [2.81](phase-2-mixed-credit-fee-execution.md), [2.80](phase-2-partial-credit-fee-execution.md), [2.79](phase-2-pure-credit-fee-execution.md),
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
