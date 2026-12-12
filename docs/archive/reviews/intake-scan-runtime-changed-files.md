> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# File ownership — intake scan runtime

File baseline yang berubah (12), ditambah source baru/runtime scripts dan dokumentasi berikut. Perubahan .env lokal/Testing hanya dua path privat dan tidak dimasukkan ke source/evidence. Portable binary/definitions berada di .runtime yang diabaikan git. Evidence merupakan artifact tambahan di docs/evidence/intake-scan-runtime/2026-11-17.

- [faros-app/app/Jobs/ScanStatement.php](../../../faros-app/app/Jobs/ScanStatement.php)
- [faros-app/app/Models/StatementImport.php](../../../faros-app/app/Models/StatementImport.php)
- [faros-app/app/Support/OperationMessage.php](../../../faros-app/app/Support/OperationMessage.php)
- [faros-app/app/Services/Intake/MalwareScanner.php](../../../faros-app/app/Services/Intake/MalwareScanner.php)
- [faros-app/app/Services/Intake/StatementIntake.php](../../../faros-app/app/Services/Intake/StatementIntake.php)
- [faros-app/app/Http/Controllers/IntakeController.php](../../../faros-app/app/Http/Controllers/IntakeController.php)
- [faros-app/config/intake.php](../../../faros-app/config/intake.php)
- [faros-app/routes/console.php](../../../faros-app/routes/console.php)
- [faros-app/resources/views/workspace/operations/statements.blade.php](../../../faros-app/resources/views/workspace/operations/statements.blade.php)
- [faros-app/public/js/operations-v3.js](../../../faros-app/public/js/operations-v3.js)
- [faros-app/tests/Feature/IntakePhase04Test.php](../../../faros-app/tests/Feature/IntakePhase04Test.php)
- [START_FAROS_APP.ps1](../../../START_FAROS_APP.ps1)
- [.gitignore](../../../.gitignore)
- [SETUP_FAROS_CLAMAV.ps1](../../../SETUP_FAROS_CLAMAV.ps1)
- [faros-app/app/Services/Intake/ScannerHealth.php](../../../faros-app/app/Services/Intake/ScannerHealth.php)
- [faros-app/app/Services/Intake/IntakeRuntime.php](../../../faros-app/app/Services/Intake/IntakeRuntime.php)
- [faros-app/routes/intake-runtime.php](../../../faros-app/routes/intake-runtime.php)
- [faros-app/database/migrations/2026_11_17_000015_add_import_scan_runtime_fields.php](../../../faros-app/database/migrations/2026_11_17_000015_add_import_scan_runtime_fields.php)
- [faros-app/resources/views/workspace/operations/import-scan-history.blade.php](../../../faros-app/resources/views/workspace/operations/import-scan-history.blade.php)
- [faros-app/tests/Feature/IntakeScanRuntimeTest.php](../../../faros-app/tests/Feature/IntakeScanRuntimeTest.php)
- [scripts/migrate-intake-runtime.php](../../../scripts/migrate-intake-runtime.php)
- [scripts/intake-scan-qa-queue.php](../../../scripts/intake-scan-qa-queue.php)
- [scripts/intake-scan-runtime-browser.py](../../../scripts/intake-scan-runtime-browser.py)
- [00_START_HERE/README.md](../onboarding/start-here.md)
- [docs/CODEX_READ_FIRST.md](../legacy/codex-read-first.md)
- [docs/CURRENT_PHASE.md](../legacy/current-phase.md)
- [docs/DECISION_LOG.md](../legacy/decision-log.md)
- [docs/HANDOVER_LOG.md](../legacy/handover-log.md)
- [docs/architecture/ERD_AND_DATA_DICTIONARY.md](../architecture/erd-and-data-dictionary.md)
- [docs/guides/WINDOWS_INTAKE_RUNTIME.md](../guides/windows-intake-runtime.md)
- [docs/guides/USER_MANUAL_INTAKE_GMAIL.md](../guides/user-manual-intake-gmail.md)
- [docs/guides/USER_MANUAL_BANK_STATEMENT.md](../guides/user-manual-bank-statement.md)
- [docs/reviews/INTAKE_SCAN_RUNTIME_PLAN.md](intake-scan-runtime-plan.md)
- [docs/reviews/INTAKE_SCAN_RUNTIME_ARCHITECTURE.md](intake-scan-runtime-architecture.md)
- [docs/reviews/INTAKE_SCAN_RUNTIME_DELIVERY.md](intake-scan-runtime-delivery.md)
- [docs/reviews/INTAKE_SCAN_RUNTIME_CHANGED_FILES.md](intake-scan-runtime-changed-files.md)

Skema:3kolom nullable statement_imports, relasi tetap. Tidak ada reset/deletion upload. Source backup/hash serta preservation.json membuktikan17migrationlama unchanged; file baseline lain di luar12ownership tidak berubah. Shared methods SAP/BankGL/RBAC dipertahankan. Restore hanya delta, bukan overwrite shared file keseluruhan.
