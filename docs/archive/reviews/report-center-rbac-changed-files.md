> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CR A-E - changed files

Use source-preservation.json for complete SHA inventory and concurrent delta classification. Existing source-before backup is a rollback reference only; never restore a shared file wholesale.

## Runtime existing (owned delta)

- `docs/CURRENT_PHASE.md`
- `docs/DECISION_LOG.md`
- `docs/HANDOVER_LOG.md`
- `docs/guides/USER_MANUAL_ADMINISTRATION.md`
- `docs/guides/USER_MANUAL_REPORTS.md`
- `faros-app/app/Http/Controllers/AdministrationController.php`
- `faros-app/app/Models/Role.php`
- `faros-app/app/Services/AuditTrailService.php`
- `faros-app/app/Services/Parsing/StatementWorkflow.php`
- `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php`
- `faros-app/app/Services/Reporting/ManagementReports.php`
- `faros-app/app/Services/SecurityAdministration.php`
- `faros-app/app/Services/WorkingCapital/CashReportService.php`
- `faros-app/app/Services/WorkingCapital/CashWorkflowService.php`
- `faros-app/composer.json`
- `faros-app/composer.lock`
- `faros-app/config/faros.php`
- `faros-app/config/security.php`
- `faros-app/resources/views/workspace/premium/administration.blade.php`
- `faros-app/tests/Feature/AdministrationPhase02Test.php`
- `faros-app/tests/Feature/ApV3Test.php`
- `faros-app/tests/Feature/ArV3Test.php`
- `faros-app/tests/Feature/BankV3Test.php`
- `faros-app/tests/Feature/DashboardV3Test.php`
- `faros-app/tests/Feature/StatementWorkflowPhase05Test.php`
- `faros-app/tests/Feature/WorkingCapitalV3Test.php`

## New runtime/tests

- `faros-app/app/Http/Controllers/ApprovalPolicyController.php`
- `faros-app/app/Http/Controllers/ReportCenterController.php`
- `faros-app/app/Services/ApprovalPolicy.php`
- `faros-app/app/Services/PermissionCatalog.php`
- `faros-app/app/Services/Reporting/ReportCenter.php`
- `faros-app/app/Services/Reporting/ReportExport.php`
- `faros-app/app/Services/Reporting/ReportRegistry.php`
- `faros-app/database/migrations/2026_11_17_000013_add_report_role_metadata.php`
- `faros-app/database/migrations/2026_11_17_000014_create_approval_policy_tables.php`
- `faros-app/public/css/report-center.css`
- `faros-app/public/js/report-center.js`
- `faros-app/resources/views/workspace/operations/report-center.blade.php`
- `faros-app/resources/views/workspace/operations/report-closing.blade.php`
- `faros-app/resources/views/workspace/operations/report-funding.blade.php`
- `faros-app/resources/views/workspace/operations/report-print.blade.php`
- `faros-app/resources/views/workspace/premium/access-readiness.blade.php`
- `faros-app/resources/views/workspace/premium/approval-policy.blade.php`
- `faros-app/resources/views/workspace/premium/permission-matrix.blade.php`
- `faros-app/resources/views/workspace/premium/role-metadata.blade.php`
- `faros-app/tests/Feature/ApprovalPolicyCrTest.php`
- `faros-app/tests/Feature/ReportCenterEvidenceCrTest.php`
- `faros-app/tests/Feature/ReportCenterRbacTest.php`
- `faros-app/tests/Feature/ReportExportCrTest.php`

## Shared files; merge ownership

- `docs/architecture/ERD_AND_DATA_DICTIONARY.md`
- `docs/architecture/MODULE_SYSTEM_FLOWS.md`
- `faros-app/app/Http/Controllers/WorkspaceController.php`
- `faros-app/app/Services/AccessControl.php`
- `faros-app/public/css/control-v3.css`
- `faros-app/public/js/control-v3.js`
- `faros-app/resources/views/layouts/dashboard-v3.blade.php`
- `faros-app/routes/web.php`

## Concurrent deltas; preserved, outside CR ownership

- `docs/CODEX_READ_FIRST.md`
- `docs/UI_REDESIGN_GUIDE.md`
- `docs/UI_REDESIGN_PLAN.md`
- `docs/architecture/SAP_CONNECTION_SETUP.md`
- `docs/guides/USER_MANUAL_INTAKE_GMAIL.md`
- `docs/guides/USER_MANUAL_SAP_SETUP.md`
- `docs/reviews/REPORT_CENTER_RBAC_EXECUTION.md`
- `docs/reviews/SAP_TLS_TESTING_PLAN.md`
- `faros-app/app/Http/Controllers/IntakeController.php`
- `faros-app/app/Http/Controllers/ManagementReportController.php`
- `faros-app/app/Providers/AppServiceProvider.php`
- `faros-app/app/Services/Intake/StatementIntake.php`
- `faros-app/app/Services/Reconciliation/BankReconciliation.php`
- `faros-app/app/Support/OperationMessage.php`
- `faros-app/bootstrap/app.php`
- `faros-app/database/factories/UserFactory.php`
- `faros-app/public/css/dashboard-v3.css`
- `faros-app/public/css/operations-v3.css`
- `faros-app/public/js/dashboard-v3.js`
- `faros-app/public/js/operations-v3.js`
- `faros-app/public/js/v3-shell.js`
- `faros-app/resources/views/workspace/operations/statements.blade.php`
- `faros-app/resources/views/workspace/premium/sap.blade.php`
- `faros-app/tests/Feature/SapTlsTestingTest.php`
- `faros-app/tests/Support/ReconciliationFixture.php`
- `faros-app/app/Http/Controllers/GlobalSourceController.php`
- `faros-app/app/Http/Middleware/ApplyGlobalSource.php`
- `faros-app/app/Services/GlobalSourceContext.php`
- `faros-app/app/Services/Sap/SapBankGl.php`
- `faros-app/bootstrap/cache/.gitignore`
- `faros-app/bootstrap/cache/packages.php`
- `faros-app/bootstrap/cache/services.php`
- `faros-app/public/js/bank-gl.js`
- `faros-app/public/js/global-source.js`
- `faros-app/resources/views/workspace/context-denied.blade.php`
- `faros-app/resources/views/workspace/global-source-picker.blade.php`
- `faros-app/resources/views/workspace/global-source.blade.php`
- `faros-app/resources/views/workspace/operations/bank-account-form.blade.php`
- `faros-app/tests/Feature/GlobalSourceTest.php`
- `faros-app/tests/Feature/SapBankGlTest.php`

## Helpers and documents

- `scripts/migrate-report-center-rbac.php`, `scripts/install-report-center-catalog.php`: scoped local/Testing metadata only.
- `scripts/cr-reports-rbac-browser.py`, `scripts/cr-reports-rbac-navigation-check.py`, `scripts/finalize-report-center-evidence.py`: reproducible QA/evidence.
- `docs/reviews/REPORT_CENTER_RBAC_EXECUTION.md`, `REPORT_CENTER_RBAC_ARCHITECTURE.md`, `REPORT_CENTER_RBAC_DELIVERY.md`, `REPORT_CENTER_RBAC_CHANGED_FILES.md`.
- `docs/guides/USER_MANUAL_REPORT_CENTER_ROLES.md`, legacy manuals, canonical Current/Decision/Handover/UI docs, start/read-first index.
- `docs/evidence/cr-reports-rbac/2026-11-17/`: baseline/targeted/full test logs/XML, screenshots/downloads, hashes/backup/composer/audit/gallery.

Formatting delta also touched AppServiceProvider, GlobalSourceContext, GlobalSourceController, ApplyGlobalSource and IntakeController; their concurrent functional changes were retained. No destructive reset/down or SAP business mutation.
