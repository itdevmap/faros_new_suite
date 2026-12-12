> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase10 — exact changed-file index

Compared with the precode secret-free inventory: **33 changed, 19 new, 0 removed** files. This observed diff includes16 separately authorized SAP amendment files listed separately; no Phase10 ownership claim for them. Shared security/decision/handover docs retain both amendments. Git unavailable; SHA inventory/archive are review evidence, not a claimed commit.

[Plan/ownership/acceptance/rollback before coding](phase-10-plan.md), [delivery](phase-10-delivery.md), [ERD/dictionary/security](phase-10-architecture.md), [manual](../guides/user-manual-reports.md).

Phase10 reuses existing Dashboard for operational reporting; existing accepted preview remains. Core changes are bounded source-scoped calculations, explicit three-source namespace/read permissions, authenticated workflow/report evidence, one additive immutable management_reports table/two guards, scoped UI and reports.export metadata. No changed Bank/AR/AP/WorkingCapital business engines, authentication or framework. Two prior preview regressions now assert403 plus fixture suppression for unprivileged Production Dashboard instead of its old empty shell; permission negative strengthened. Financial date validation explicitly Asia/Jakarta; UTC audit/capture unchanged.

## Reporting backend/schema/routes/security

| Status | File |
|---|---|
| changed | [faros-app/app/Http/Controllers/WorkspaceController.php](../../../faros-app/app/Http/Controllers/WorkspaceController.php) |
| changed | [faros-app/config/security.php](../../../faros-app/config/security.php) |
| changed | [faros-app/routes/web.php](../../../faros-app/routes/web.php) |
| new | [faros-app/app/Models/ManagementReport.php](../../../faros-app/app/Models/ManagementReport.php) |
| new | [faros-app/app/Services/Reporting/ManagementReports.php](../../../faros-app/app/Services/Reporting/ManagementReports.php) |
| new | [faros-app/app/Http/Controllers/ManagementReportController.php](../../../faros-app/app/Http/Controllers/ManagementReportController.php) |
| new | [faros-app/database/migrations/2026_11_17_000012_create_management_reports_table.php](../../../faros-app/database/migrations/2026_11_17_000012_create_management_reports_table.php) |

## Reporting Blade/CSS/shared layout

| Status | File |
|---|---|
| changed | [faros-app/resources/views/layouts/dashboard-v3.blade.php](../../../faros-app/resources/views/layouts/dashboard-v3.blade.php) |
| new | [faros-app/resources/views/workspace/operations/reports.blade.php](../../../faros-app/resources/views/workspace/operations/reports.blade.php) |
| new | [faros-app/public/css/management-reports.css](../../../faros-app/public/css/management-reports.css) |

## Tests and guarded tooling

| Status | File |
|---|---|
| changed | [faros-app/tests/Feature/DashboardV3Test.php](../../../faros-app/tests/Feature/DashboardV3Test.php) |
| changed | [faros-app/tests/Feature/PremiumUiTest.php](../../../faros-app/tests/Feature/PremiumUiTest.php) |
| changed | [scripts/final-local-audit.php](../../../scripts/final-local-audit.php) |
| changed | [scripts/migrate-faros-authorized.php](../../../scripts/migrate-faros-authorized.php) |
| changed | [scripts/source-evidence.py](../../../scripts/source-evidence.py) |
| new | [faros-app/tests/Feature/ManagementReportsPhase10Test.php](../../../faros-app/tests/Feature/ManagementReportsPhase10Test.php) |
| new | [scripts/extend-phase10-catalog.php](../../../scripts/extend-phase10-catalog.php) |
| new | [scripts/phase10-reports-browser-check.py](../../../scripts/phase10-reports-browser-check.py) |

## Phase10 documentation and shared indexes

| Status | File |
|---|---|
| changed | [docs/CODEX_READ_FIRST.md](../legacy/codex-read-first.md) |
| changed | [docs/CURRENT_PHASE.md](../legacy/current-phase.md) |
| changed | [docs/DECISION_LOG.md](../legacy/decision-log.md) |
| changed | [docs/HANDOVER_LOG.md](../legacy/handover-log.md) |
| changed | [docs/UI_REDESIGN_GUIDE.md](../legacy/ui-redesign-guide.md) |
| changed | [docs/architecture/ERD_AND_DATA_DICTIONARY.md](../architecture/erd-and-data-dictionary.md) |
| changed | [docs/architecture/MODULE_SYSTEM_FLOWS.md](../architecture/module-system-flows.md) |
| changed | [docs/architecture/PERFORMANCE_AND_WORKFLOW.md](../architecture/performance-and-workflow.md) |
| changed | [docs/architecture/ROLE_PERMISSION_MATRIX.md](../architecture/role-permission-matrix.md) |
| changed | [docs/architecture/SECURITY_AUTH_AUDIT.md](../architecture/security-auth-audit.md) |
| changed | [docs/architecture/SYSTEM_ARCHITECTURE.md](../architecture/system-architecture.md) |
| changed | [00_START_HERE/README.md](../onboarding/start-here.md) |
| changed | [README_CODEX.md](../root/readme-codex.md) |
| new | [docs/guides/USER_MANUAL_REPORTS.md](../guides/user-manual-reports.md) |
| new | [docs/reviews/PHASE_10_ARCHITECTURE.md](phase-10-architecture.md) |
| new | [docs/reviews/PHASE_10_CHANGED_FILES.md](phase-10-changed-files.md) |
| new | [docs/reviews/PHASE_10_DELIVERY.md](phase-10-delivery.md) |
| new | [docs/reviews/PHASE_10_PLAN.md](phase-10-plan.md) |

## Separately authorized SAP amendments — observed and preserved

| Status | File |
|---|---|
| changed | [faros-app/app/Support/OperationMessage.php](../../../faros-app/app/Support/OperationMessage.php) |
| changed | [faros-app/app/Services/Sap/SapClient.php](../../../faros-app/app/Services/Sap/SapClient.php) |
| changed | [faros-app/app/Services/Sap/SapPolicy.php](../../../faros-app/app/Services/Sap/SapPolicy.php) |
| changed | [faros-app/app/Services/Sap/SapRegistry.php](../../../faros-app/app/Services/Sap/SapRegistry.php) |
| changed | [faros-app/config/sap.php](../../../faros-app/config/sap.php) |
| changed | faros-app/resources/views/workspace/premium/sap.blade.php (referensi historis tidak tersedia: `../../faros-app/resources/views/workspace/premium/sap.blade.php`) |
| changed | [faros-app/tests/Feature/SapFrontendCredentialsTest.php](../../../faros-app/tests/Feature/SapFrontendCredentialsTest.php) |
| changed | [faros-app/tests/Feature/SapPhase03Test.php](../../../faros-app/tests/Feature/SapPhase03Test.php) |
| changed | [docs/architecture/SAP_CONNECTION_SETUP.md](../architecture/sap-connection-setup.md) |
| changed | [docs/guides/USER_MANUAL_SAP_SETUP.md](../guides/user-manual-sap-setup.md) |
| changed | [docs/ui/UI_07_SAP.md](../ui/ui-07-sap.md) |
| new | [faros-app/app/Services/Sap/SapHostResolver.php](../../../faros-app/app/Services/Sap/SapHostResolver.php) |
| new | [faros-app/tests/Unit/SapEndpointPolicyTest.php](../../../faros-app/tests/Unit/SapEndpointPolicyTest.php) |
| new | [docs/reviews/SAP_SAVE_500_FIX_PLAN.md](sap-save-500-fix-plan.md) |
| new | [docs/reviews/SAP_URL_SETUP_DELIVERY.md](sap-url-setup-delivery.md) |
| new | [docs/reviews/SAP_URL_SETUP_PLAN.md](sap-url-setup-plan.md) |

## Preservation and rollback

- [Before inventory](../../evidence/phase-10/2026-11-17/session.json), [source-before archive](../../evidence/phase-10/2026-11-17/source-before.zip), [after inventory](../../evidence/phase-10/2026-11-17/inventory-after.json), [machine diff](../../evidence/phase-10/2026-11-17/inventory-diff.json), [preservation verification](../../evidence/phase-10/2026-11-17/source-preservation.json). Collector includes bootstrap source; excludes bootstrap cache, actual env/vendor/storage/evidence. Source archives are local review originals, not deployment packages.
- Original14 migration files,7reconciliation services,3WorkingCapital services, shared signed-audit current-read fix, accepted preview/fixture sources and composer.lock unchanged. Six accepted PNG hashes separately equal. Both schemas15migrations/runtimeCRUD; populated rollback refused, empty Testing down/up only before capture.
- [Separate SAP URL delivery](sap-url-setup-delivery.md) and save500/URL plans describe concurrent ownership/tests, optional DNS override and current user instruction superseding mandatory allowlist. Preserve its messages/registry/client/policy/resolver/config/form/tests/docs. Shared layout directive boundary was corrected by Phase10; do not restore whole files over either task.
- Restore only reviewed owned source deltas after checking intervening work; no destructive financial/audit/report history rollback, reset, credential/key change or local dummy seed. Keep audit current-read fix; approved/report snapshots require forward repair. Own QA scopes deactivated/revoked with history retained. Existing user/server/DB preserved.
- Integrated final306tests/3554assertions PASS with unchanged executable code hashes during verification;19Phase10 test cases. Browser45/0/21screens, code-backed capture/export/CSRF/permissions and six preview preservation. Exact earlier failing XML/results retained with sanitized diagnostics; see delivery for calendar and concurrent-SAP findings.

Evidence directory files/screenshots/comparison/failed runs are excluded from source inventory to avoid recursive/self-referential hashes. Referenced core delivery links were validated; no hosted image or Git commit fabricated.
