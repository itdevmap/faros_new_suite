# Phase10 — exact changed-file index

Compared with the precode secret-free inventory: **33 changed, 19 new, 0 removed** files. This observed diff includes16 separately authorized SAP amendment files listed separately; no Phase10 ownership claim for them. Shared security/decision/handover docs retain both amendments. Git unavailable; SHA inventory/archive are review evidence, not a claimed commit.

[Plan/ownership/acceptance/rollback before coding](PHASE_10_PLAN.md), [delivery](PHASE_10_DELIVERY.md), [ERD/dictionary/security](PHASE_10_ARCHITECTURE.md), [manual](../guides/USER_MANUAL_REPORTS.md).

Phase10 reuses existing Dashboard for operational reporting; existing accepted preview remains. Core changes are bounded source-scoped calculations, explicit three-source namespace/read permissions, authenticated workflow/report evidence, one additive immutable management_reports table/two guards, scoped UI and reports.export metadata. No changed Bank/AR/AP/WorkingCapital business engines, authentication or framework. Two prior preview regressions now assert403 plus fixture suppression for unprivileged Production Dashboard instead of its old empty shell; permission negative strengthened. Financial date validation explicitly Asia/Jakarta; UTC audit/capture unchanged.

## Reporting backend/schema/routes/security

| Status | File |
|---|---|
| changed | [faros-app/app/Http/Controllers/WorkspaceController.php](../../faros-app/app/Http/Controllers/WorkspaceController.php) |
| changed | [faros-app/config/security.php](../../faros-app/config/security.php) |
| changed | [faros-app/routes/web.php](../../faros-app/routes/web.php) |
| new | [faros-app/app/Models/ManagementReport.php](../../faros-app/app/Models/ManagementReport.php) |
| new | [faros-app/app/Services/Reporting/ManagementReports.php](../../faros-app/app/Services/Reporting/ManagementReports.php) |
| new | [faros-app/app/Http/Controllers/ManagementReportController.php](../../faros-app/app/Http/Controllers/ManagementReportController.php) |
| new | [faros-app/database/migrations/2026_11_17_000012_create_management_reports_table.php](../../faros-app/database/migrations/2026_11_17_000012_create_management_reports_table.php) |

## Reporting Blade/CSS/shared layout

| Status | File |
|---|---|
| changed | [faros-app/resources/views/layouts/dashboard-v3.blade.php](../../faros-app/resources/views/layouts/dashboard-v3.blade.php) |
| new | [faros-app/resources/views/workspace/operations/reports.blade.php](../../faros-app/resources/views/workspace/operations/reports.blade.php) |
| new | [faros-app/public/css/management-reports.css](../../faros-app/public/css/management-reports.css) |

## Tests and guarded tooling

| Status | File |
|---|---|
| changed | [faros-app/tests/Feature/DashboardV3Test.php](../../faros-app/tests/Feature/DashboardV3Test.php) |
| changed | [faros-app/tests/Feature/PremiumUiTest.php](../../faros-app/tests/Feature/PremiumUiTest.php) |
| changed | [scripts/final-local-audit.php](../../scripts/final-local-audit.php) |
| changed | [scripts/migrate-faros-authorized.php](../../scripts/migrate-faros-authorized.php) |
| changed | [scripts/source-evidence.py](../../scripts/source-evidence.py) |
| new | [faros-app/tests/Feature/ManagementReportsPhase10Test.php](../../faros-app/tests/Feature/ManagementReportsPhase10Test.php) |
| new | [scripts/extend-phase10-catalog.php](../../scripts/extend-phase10-catalog.php) |
| new | [scripts/phase10-reports-browser-check.py](../../scripts/phase10-reports-browser-check.py) |

## Phase10 documentation and shared indexes

| Status | File |
|---|---|
| changed | [docs/CODEX_READ_FIRST.md](../../docs/CODEX_READ_FIRST.md) |
| changed | [docs/CURRENT_PHASE.md](../../docs/CURRENT_PHASE.md) |
| changed | [docs/DECISION_LOG.md](../../docs/DECISION_LOG.md) |
| changed | [docs/HANDOVER_LOG.md](../../docs/HANDOVER_LOG.md) |
| changed | [docs/UI_REDESIGN_GUIDE.md](../../docs/UI_REDESIGN_GUIDE.md) |
| changed | [docs/architecture/ERD_AND_DATA_DICTIONARY.md](../../docs/architecture/ERD_AND_DATA_DICTIONARY.md) |
| changed | [docs/architecture/MODULE_SYSTEM_FLOWS.md](../../docs/architecture/MODULE_SYSTEM_FLOWS.md) |
| changed | [docs/architecture/PERFORMANCE_AND_WORKFLOW.md](../../docs/architecture/PERFORMANCE_AND_WORKFLOW.md) |
| changed | [docs/architecture/ROLE_PERMISSION_MATRIX.md](../../docs/architecture/ROLE_PERMISSION_MATRIX.md) |
| changed | [docs/architecture/SECURITY_AUTH_AUDIT.md](../../docs/architecture/SECURITY_AUTH_AUDIT.md) |
| changed | [docs/architecture/SYSTEM_ARCHITECTURE.md](../../docs/architecture/SYSTEM_ARCHITECTURE.md) |
| changed | [00_START_HERE/README.md](../../00_START_HERE/README.md) |
| changed | [README_CODEX.md](../../README_CODEX.md) |
| new | [docs/guides/USER_MANUAL_REPORTS.md](../../docs/guides/USER_MANUAL_REPORTS.md) |
| new | [docs/reviews/PHASE_10_ARCHITECTURE.md](../../docs/reviews/PHASE_10_ARCHITECTURE.md) |
| new | [docs/reviews/PHASE_10_CHANGED_FILES.md](../../docs/reviews/PHASE_10_CHANGED_FILES.md) |
| new | [docs/reviews/PHASE_10_DELIVERY.md](../../docs/reviews/PHASE_10_DELIVERY.md) |
| new | [docs/reviews/PHASE_10_PLAN.md](../../docs/reviews/PHASE_10_PLAN.md) |

## Separately authorized SAP amendments — observed and preserved

| Status | File |
|---|---|
| changed | [faros-app/app/Support/OperationMessage.php](../../faros-app/app/Support/OperationMessage.php) |
| changed | [faros-app/app/Services/Sap/SapClient.php](../../faros-app/app/Services/Sap/SapClient.php) |
| changed | [faros-app/app/Services/Sap/SapPolicy.php](../../faros-app/app/Services/Sap/SapPolicy.php) |
| changed | [faros-app/app/Services/Sap/SapRegistry.php](../../faros-app/app/Services/Sap/SapRegistry.php) |
| changed | [faros-app/config/sap.php](../../faros-app/config/sap.php) |
| changed | [faros-app/resources/views/workspace/premium/sap.blade.php](../../faros-app/resources/views/workspace/premium/sap.blade.php) |
| changed | [faros-app/tests/Feature/SapFrontendCredentialsTest.php](../../faros-app/tests/Feature/SapFrontendCredentialsTest.php) |
| changed | [faros-app/tests/Feature/SapPhase03Test.php](../../faros-app/tests/Feature/SapPhase03Test.php) |
| changed | [docs/architecture/SAP_CONNECTION_SETUP.md](../../docs/architecture/SAP_CONNECTION_SETUP.md) |
| changed | [docs/guides/USER_MANUAL_SAP_SETUP.md](../../docs/guides/USER_MANUAL_SAP_SETUP.md) |
| changed | [docs/ui/UI_07_SAP.md](../../docs/ui/UI_07_SAP.md) |
| new | [faros-app/app/Services/Sap/SapHostResolver.php](../../faros-app/app/Services/Sap/SapHostResolver.php) |
| new | [faros-app/tests/Unit/SapEndpointPolicyTest.php](../../faros-app/tests/Unit/SapEndpointPolicyTest.php) |
| new | [docs/reviews/SAP_SAVE_500_FIX_PLAN.md](../../docs/reviews/SAP_SAVE_500_FIX_PLAN.md) |
| new | [docs/reviews/SAP_URL_SETUP_DELIVERY.md](../../docs/reviews/SAP_URL_SETUP_DELIVERY.md) |
| new | [docs/reviews/SAP_URL_SETUP_PLAN.md](../../docs/reviews/SAP_URL_SETUP_PLAN.md) |

## Preservation and rollback

- [Before inventory](../evidence/phase-10/2026-11-17/session.json), [source-before archive](../evidence/phase-10/2026-11-17/source-before.zip), [after inventory](../evidence/phase-10/2026-11-17/inventory-after.json), [machine diff](../evidence/phase-10/2026-11-17/inventory-diff.json), [preservation verification](../evidence/phase-10/2026-11-17/source-preservation.json). Collector includes bootstrap source; excludes bootstrap cache, actual env/vendor/storage/evidence. Source archives are local review originals, not deployment packages.
- Original14 migration files,7reconciliation services,3WorkingCapital services, shared signed-audit current-read fix, accepted preview/fixture sources and composer.lock unchanged. Six accepted PNG hashes separately equal. Both schemas15migrations/runtimeCRUD; populated rollback refused, empty Testing down/up only before capture.
- [Separate SAP URL delivery](SAP_URL_SETUP_DELIVERY.md) and save500/URL plans describe concurrent ownership/tests, optional DNS override and current user instruction superseding mandatory allowlist. Preserve its messages/registry/client/policy/resolver/config/form/tests/docs. Shared layout directive boundary was corrected by Phase10; do not restore whole files over either task.
- Restore only reviewed owned source deltas after checking intervening work; no destructive financial/audit/report history rollback, reset, credential/key change or local dummy seed. Keep audit current-read fix; approved/report snapshots require forward repair. Own QA scopes deactivated/revoked with history retained. Existing user/server/DB preserved.
- Integrated final306tests/3554assertions PASS with unchanged executable code hashes during verification;19Phase10 test cases. Browser45/0/21screens, code-backed capture/export/CSRF/permissions and six preview preservation. Exact earlier failing XML/results retained with sanitized diagnostics; see delivery for calendar and concurrent-SAP findings.

Evidence directory files/screenshots/comparison/failed runs are excluded from source inventory to avoid recursive/self-referential hashes. Referenced core delivery links were validated; no hosted image or Git commit fabricated.
