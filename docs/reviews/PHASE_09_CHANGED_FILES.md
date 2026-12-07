# Phase09 — changed-file index

Source-diff observation: **34 changed, 29 new, 0 removed** files compared with the secret-free precode inventory. This includes a separately documented SAP frontend credential amendment observed during the same session; those files are preserved and listed separately, not claimed as Phase09 work. Shared routes and handover retain both changes. No Git executable/repository available; no commit claimed.

Scope/ownership/acceptance/rollback recorded before coding in [plan](PHASE_09_PLAN.md). [Delivery](PHASE_09_DELIVERY.md), [ERD/data dictionary](PHASE_09_ARCHITECTURE.md), [manual](../guides/USER_MANUAL_WORKING_CAPITAL.md).

Implementation adds scoped evidence/calculation/three-actor workflows and the existing WC operational view; no replacement authentication/framework/SAP posting/reconciliation engine. AuditTrailService has a narrowly reproduced current-read consistency fix. Foundation/preview tests now expect403 for a configuration-only Admin in operational Production, retaining dummy suppression; no permission negative relaxed. SapPhase03 test scopes its own source row and strengthens keyed GET/no-business-POST assertions.

Migration impact: only additive `2026_11_17_000011_create_working_capital_tables.php`, five tables/ten guards, both schemas14 recorded migrations. Original13 migrations unchanged. All changed source is reviewed by its section below.

## Application services/models/controllers/routes/security

| Status | File |
|---|---|
| changed | [faros-app/app/Services/AuditTrailService.php](../../faros-app/app/Services/AuditTrailService.php) |
| changed | [faros-app/app/Http/Controllers/WorkspaceController.php](../../faros-app/app/Http/Controllers/WorkspaceController.php) |
| changed | [faros-app/config/security.php](../../faros-app/config/security.php) |
| changed | [faros-app/routes/web.php](../../faros-app/routes/web.php) |
| new | [faros-app/app/Models/CashReport.php](../../faros-app/app/Models/CashReport.php) |
| new | [faros-app/app/Models/CashSnapshot.php](../../faros-app/app/Models/CashSnapshot.php) |
| new | [faros-app/app/Models/CashWorkflow.php](../../faros-app/app/Models/CashWorkflow.php) |
| new | [faros-app/app/Services/WorkingCapital/CashEvidence.php](../../faros-app/app/Services/WorkingCapital/CashEvidence.php) |
| new | [faros-app/app/Services/WorkingCapital/CashReportService.php](../../faros-app/app/Services/WorkingCapital/CashReportService.php) |
| new | [faros-app/app/Services/WorkingCapital/CashWorkflowService.php](../../faros-app/app/Services/WorkingCapital/CashWorkflowService.php) |
| new | [faros-app/app/Http/Controllers/WorkingCapitalController.php](../../faros-app/app/Http/Controllers/WorkingCapitalController.php) |
| new | [faros-app/database/migrations/2026_11_17_000011_create_working_capital_tables.php](../../faros-app/database/migrations/2026_11_17_000011_create_working_capital_tables.php) |

## Blade/CSS/JavaScript

| Status | File |
|---|---|
| changed | [faros-app/resources/views/layouts/dashboard-v3.blade.php](../../faros-app/resources/views/layouts/dashboard-v3.blade.php) |
| changed | [faros-app/public/js/control-v3.js](../../faros-app/public/js/control-v3.js) |
| new | [faros-app/resources/views/workspace/operations/working-capital.blade.php](../../faros-app/resources/views/workspace/operations/working-capital.blade.php) |
| new | [faros-app/public/css/wc-operations.css](../../faros-app/public/css/wc-operations.css) |
| new | [faros-app/public/js/wc-operations.js](../../faros-app/public/js/wc-operations.js) |

## Tests and guarded tooling

| Status | File |
|---|---|
| changed | [faros-app/tests/Feature/FoundationTest.php](../../faros-app/tests/Feature/FoundationTest.php) |
| changed | [faros-app/tests/Feature/SapPhase03Test.php](../../faros-app/tests/Feature/SapPhase03Test.php) |
| changed | [faros-app/tests/Feature/WorkingCapitalV3Test.php](../../faros-app/tests/Feature/WorkingCapitalV3Test.php) |
| changed | [scripts/final-local-audit.php](../../scripts/final-local-audit.php) |
| changed | [scripts/migrate-faros-authorized.php](../../scripts/migrate-faros-authorized.php) |
| changed | [scripts/qa-finance-fixture.php](../../scripts/qa-finance-fixture.php) |
| changed | [scripts/source-evidence.py](../../scripts/source-evidence.py) |
| new | [faros-app/tests/Feature/AuditVisibilityPhase09Test.php](../../faros-app/tests/Feature/AuditVisibilityPhase09Test.php) |
| new | [faros-app/tests/Feature/WorkingCapitalFundingPhase09Test.php](../../faros-app/tests/Feature/WorkingCapitalFundingPhase09Test.php) |
| new | [faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php](../../faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php) |
| new | [faros-app/tests/Feature/WorkingCapitalIntegrityPhase09Test.php](../../faros-app/tests/Feature/WorkingCapitalIntegrityPhase09Test.php) |
| new | [faros-app/tests/Feature/WorkingCapitalPhase09Test.php](../../faros-app/tests/Feature/WorkingCapitalPhase09Test.php) |
| new | [faros-app/tests/Support/WorkingCapitalFixture.php](../../faros-app/tests/Support/WorkingCapitalFixture.php) |
| new | [scripts/extend-phase09-catalog.php](../../scripts/extend-phase09-catalog.php) |
| new | [scripts/phase09-browser-check.py](../../scripts/phase09-browser-check.py) |
| new | [scripts/qa-cash-concurrency.py](../../scripts/qa-cash-concurrency.py) |

## Documentation and handover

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
| changed | [docs/guides/USER_MANUAL_WORKING_CAPITAL.md](../../docs/guides/USER_MANUAL_WORKING_CAPITAL.md) |
| changed | [docs/ui/README.md](../../docs/ui/README.md) |
| changed | [00_START_HERE/README.md](../../00_START_HERE/README.md) |
| changed | [README_CODEX.md](../../README_CODEX.md) |
| new | [docs/reviews/PHASE_09_ARCHITECTURE.md](../../docs/reviews/PHASE_09_ARCHITECTURE.md) |
| new | [docs/reviews/PHASE_09_CHANGED_FILES.md](../../docs/reviews/PHASE_09_CHANGED_FILES.md) |
| new | [docs/reviews/PHASE_09_DELIVERY.md](../../docs/reviews/PHASE_09_DELIVERY.md) |
| new | [docs/reviews/PHASE_09_PLAN.md](../../docs/reviews/PHASE_09_PLAN.md) |

## Separately observed SAP frontend amendment — preserved

| Status | File |
|---|---|
| changed | [faros-app/app/Services/Sap/SapRegistry.php](../../faros-app/app/Services/Sap/SapRegistry.php) |
| changed | [faros-app/app/Http/Controllers/SapController.php](../../faros-app/app/Http/Controllers/SapController.php) |
| changed | [faros-app/resources/views/workspace/premium/sap.blade.php](../../faros-app/resources/views/workspace/premium/sap.blade.php) |
| changed | [docs/architecture/SAP_CONNECTION_SETUP.md](../../docs/architecture/SAP_CONNECTION_SETUP.md) |
| changed | [docs/guides/USER_MANUAL_SAP_SETUP.md](../../docs/guides/USER_MANUAL_SAP_SETUP.md) |
| changed | [docs/ui/UI_07_SAP.md](../../docs/ui/UI_07_SAP.md) |
| new | [faros-app/resources/views/workspace/premium/sap-credential-fields.blade.php](../../faros-app/resources/views/workspace/premium/sap-credential-fields.blade.php) |
| new | [faros-app/tests/Feature/SapFrontendCredentialsTest.php](../../faros-app/tests/Feature/SapFrontendCredentialsTest.php) |
| new | [scripts/sap-frontend-credentials-browser-check.py](../../scripts/sap-frontend-credentials-browser-check.py) |
| new | [docs/reviews/SAP_FRONTEND_CREDENTIALS_DELIVERY.md](../../docs/reviews/SAP_FRONTEND_CREDENTIALS_DELIVERY.md) |
| new | [docs/reviews/SAP_FRONTEND_CREDENTIALS_PLAN.md](../../docs/reviews/SAP_FRONTEND_CREDENTIALS_PLAN.md) |

## Ownership, provenance and rollback limits

- [Original source archive](../evidence/phase-09/2026-11-17/source-before.zip), [before inventory](../evidence/phase-09/2026-11-17/session.json), [after inventory](../evidence/phase-09/2026-11-17/inventory-after.json), [machine diff](../evidence/phase-09/2026-11-17/inventory-diff.json), [preservation verification](../evidence/phase-09/2026-11-17/source-preservation.json). Actual env/keys/vendor/storage/evidence excluded; archives are local review artifacts, not deployment packages.
- Collector coverage includes app/config/database/resources/public/routes/tests, scripts/docs and named entrypoints. Bootstrap was outside the precode collector; the separate SAP amendment documents its `faros-app/bootstrap/app.php` change and scoped backup. Do not infer a Phase09 bootstrap original or ownership. Source/asset preview equivalence is established by the separate PNG hash evidence, not a claim every uncollected file was compared.
- [Separate SAP amendment delivery](SAP_FRONTEND_CREDENTIALS_DELIVERY.md) records frontend username/password entry, atomic encrypted save/rotation and independent tests. Preserve its route/template/controller/service/test/docs changes when rolling back WC. Integrated277-test evidence covers the current combined workspace;55-check WC browser evidence covers Phase09, not an invented rerun of separate SAP browser tests.
- Restore only reviewed owned file deltas after checking intervening changes. Keep shared audit consistency fix. Never drop populated immutable WC records, delete financial/audit history, reset schema, restore actual env or overwrite other work. No local synthetic financial data seeded. Phase10+/Production not authorized.

Runtime evidence/screenshots/failed-run redaction manifest live under [phase evidence](../evidence/phase-09/2026-11-17/). They are intentionally excluded from source inventory to avoid self-referential hashes. No failure or assertion counts changed during diagnostic redaction.
