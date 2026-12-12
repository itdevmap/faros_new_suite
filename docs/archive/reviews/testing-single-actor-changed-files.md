> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Changed files ? Testing single actor

No migrations or new tables. Existing role_permissions holds one explicit Testing opt-in; existing audit_events holds signed setting/usage proof. Historical migration hashes unchanged.

## Modified sources

- `faros-app/app/Services/ApprovalGuard.php`
- `faros-app/app/Services/ApprovalPolicy.php`
- `faros-app/app/Services/Parsing/StatementWorkflow.php`
- `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php`
- `faros-app/app/Services/Reporting/ManagementReports.php`
- `faros-app/app/Services/WorkingCapital/CashWorkflowService.php`
- `faros-app/app/Http/Controllers/AdministrationController.php`
- `faros-app/app/Http/Controllers/IntakeController.php`
- `faros-app/resources/views/workspace/operations/statement-review.blade.php`
- `faros-app/resources/views/workspace/premium/role-metadata.blade.php`
- `faros-app/config/security.php`
- `faros-app/routes/web.php`

- `faros-app/tests/Support/WorkingCapitalFixture.php` (explicit canonical empty CSV mapping; outside initial archive)

## New sources

- `faros-app/app/Services/TestingWorkflowAccess.php`
- `faros-app/tests/Feature/TestingSingleActorTest.php`
- `faros-app/tests/Feature/TestingSingleActorRelatedTest.php`
- `faros-app/tests/Feature/TestingSingleActorBankTest.php`
- `scripts/testing-single-actor-local.php`
- `scripts/testing-single-actor-browser.py`

## Documentation/evidence

- docs/reviews/TESTING_SINGLE_ACTOR_PLAN.md
- docs/reviews/TESTING_SINGLE_ACTOR_DELIVERY.md
- docs/reviews/TESTING_SINGLE_ACTOR_CHANGED_FILES.md
- docs/guides/TESTING_SINGLE_ACTOR_USER_GUIDE.md
- docs/CURRENT_PHASE.md, docs/DECISION_LOG.md, docs/HANDOVER_LOG.md
- docs/architecture/ROLE_PERMISSION_MATRIX.md, SECURITY_AUTH_AUDIT.md
- docs/evidence/testing-single-actor/2026-11-17/

- 00_START_HERE/README.md, docs/CODEX_READ_FIRST.md: current scope pointer.
- docs/guides/PARSE_PROGRESS_AUTO_SUBMIT_USER_GUIDE.md: latest Testing exception pointer.
