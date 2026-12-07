# File ownership Working Capital weekly workspace

Daftar ini dibatasi pada scope WC dan adapter shared yang diperlukan. Tidak ada migration/authentication/SAP/reconciliation engine yang diganti. Baseline shared disimpan sebagai preimages; SHA terkini dan contextual diff ada pada evidence manifest.

| File | Ownership |
|---|---|
| [docs/CURRENT_PHASE.md](../../docs/CURRENT_PHASE.md) | Modified, preimage tersedia |
| [docs/DECISION_LOG.md](../../docs/DECISION_LOG.md) | Modified, preimage tersedia |
| [docs/HANDOVER_LOG.md](../../docs/HANDOVER_LOG.md) | Modified, preimage tersedia |
| [docs/UI_REDESIGN_GUIDE.md](../../docs/UI_REDESIGN_GUIDE.md) | Modified, preimage tersedia |
| [docs/guides/WORKING_CAPITAL_WEEKLY_WORKSPACE.md](../../docs/guides/WORKING_CAPITAL_WEEKLY_WORKSPACE.md) | Task-owned addition |
| [docs/reviews/WC_WEEKLY_WORKSPACE_DELIVERY_20261123.md](../../docs/reviews/WC_WEEKLY_WORKSPACE_DELIVERY_20261123.md) | Task-owned addition |
| [docs/working-capital/changed-files.md](../../docs/working-capital/changed-files.md) | Task-owned addition |
| [docs/working-capital/data-contract.md](../../docs/working-capital/data-contract.md) | Task-owned addition |
| [docs/working-capital/implementation-map.md](../../docs/working-capital/implementation-map.md) | Task-owned addition |
| [docs/working-capital/visual-verification.md](../../docs/working-capital/visual-verification.md) | Task-owned addition |
| [faros-app/app/Http/Controllers/WeeklyWorkspaceController.php](../../faros-app/app/Http/Controllers/WeeklyWorkspaceController.php) | Task-owned addition |
| [faros-app/app/Http/Controllers/WorkingCapitalController.php](../../faros-app/app/Http/Controllers/WorkingCapitalController.php) | Modified, preimage tersedia |
| [faros-app/app/Http/Middleware/ApplyGlobalSource.php](../../faros-app/app/Http/Middleware/ApplyGlobalSource.php) | Modified, preimage tersedia |
| [faros-app/app/Services/ApprovalPolicy.php](../../faros-app/app/Services/ApprovalPolicy.php) | Modified, preimage tersedia |
| [faros-app/app/Services/WorkingCapital/ArReceiptPlanning.php](../../faros-app/app/Services/WorkingCapital/ArReceiptPlanning.php) | Modified, preimage tersedia |
| [faros-app/app/Services/WorkingCapital/CashConsolidation.php](../../faros-app/app/Services/WorkingCapital/CashConsolidation.php) | Modified, preimage tersedia |
| [faros-app/app/Services/WorkingCapital/CashWorkflowService.php](../../faros-app/app/Services/WorkingCapital/CashWorkflowService.php) | Modified, preimage tersedia |
| [faros-app/app/Services/WorkingCapital/WeeklyActual.php](../../faros-app/app/Services/WorkingCapital/WeeklyActual.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyActualLink.php](../../faros-app/app/Services/WorkingCapital/WeeklyActualLink.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyFunding.php](../../faros-app/app/Services/WorkingCapital/WeeklyFunding.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyInvoiceCatalog.php](../../faros-app/app/Services/WorkingCapital/WeeklyInvoiceCatalog.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyOverview.php](../../faros-app/app/Services/WorkingCapital/WeeklyOverview.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyPlanning.php](../../faros-app/app/Services/WorkingCapital/WeeklyPlanning.php) | Task-owned addition |
| [faros-app/app/Services/WorkingCapital/WeeklyScopeReport.php](../../faros-app/app/Services/WorkingCapital/WeeklyScopeReport.php) | Task-owned addition |
| [faros-app/config/weekly_workspace.php](../../faros-app/config/weekly_workspace.php) | Task-owned addition |
| [faros-app/public/css/weekly-workspace.css](../../faros-app/public/css/weekly-workspace.css) | Task-owned addition |
| [faros-app/public/js/operations-v3.js](../../faros-app/public/js/operations-v3.js) | Modified, preimage tersedia |
| [faros-app/public/js/weekly-workspace.js](../../faros-app/public/js/weekly-workspace.js) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly-workspace.blade.php](../../faros-app/resources/views/workspace/pages/weekly-workspace.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/actual.blade.php](../../faros-app/resources/views/workspace/pages/weekly/actual.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/comments.blade.php](../../faros-app/resources/views/workspace/pages/weekly/comments.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/cutoff.blade.php](../../faros-app/resources/views/workspace/pages/weekly/cutoff.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/editor.blade.php](../../faros-app/resources/views/workspace/pages/weekly/editor.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/forecast.blade.php](../../faros-app/resources/views/workspace/pages/weekly/forecast.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/funding-positions.blade.php](../../faros-app/resources/views/workspace/pages/weekly/funding-positions.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/funding.blade.php](../../faros-app/resources/views/workspace/pages/weekly/funding.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/invoices.blade.php](../../faros-app/resources/views/workspace/pages/weekly/invoices.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/overview.blade.php](../../faros-app/resources/views/workspace/pages/weekly/overview.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/print.blade.php](../../faros-app/resources/views/workspace/pages/weekly/print.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/query-fields.blade.php](../../faros-app/resources/views/workspace/pages/weekly/query-fields.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/reports.blade.php](../../faros-app/resources/views/workspace/pages/weekly/reports.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/waterfall.blade.php](../../faros-app/resources/views/workspace/pages/weekly/waterfall.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/weekly/workflow.blade.php](../../faros-app/resources/views/workspace/pages/weekly/workflow.blade.php) | Task-owned addition |
| [faros-app/resources/views/workspace/pages/working-capital.blade.php](../../faros-app/resources/views/workspace/pages/working-capital.blade.php) | Modified, preimage tersedia |
| [faros-app/routes/web.php](../../faros-app/routes/web.php) | Modified, preimage tersedia |
| [faros-app/tests/Feature/ArReceiptPlanningTest.php](../../faros-app/tests/Feature/ArReceiptPlanningTest.php) | Modified, preimage tersedia |
| [faros-app/tests/Feature/CashConsolidationTest.php](../../faros-app/tests/Feature/CashConsolidationTest.php) | Modified, preimage tersedia |
| [faros-app/tests/Feature/WeeklyWorkspaceTest.php](../../faros-app/tests/Feature/WeeklyWorkspaceTest.php) | Task-owned addition |
| [faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php](../../faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php) | Modified, preimage tersedia |
| [scripts/compare-weekly-ui.ps1](../../scripts/compare-weekly-ui.ps1) | Task-owned addition |
| [scripts/qa-weekly-workspace.php](../../scripts/qa-weekly-workspace.php) | Task-owned addition |
| [scripts/wc-weekly-audit.py](../../scripts/wc-weekly-audit.py) | Task-owned addition |
| [scripts/wc-weekly-runtime.php](../../scripts/wc-weekly-runtime.php) | Task-owned addition |
| [scripts/weekly-workspace-browser.py](../../scripts/weekly-workspace-browser.py) | Task-owned addition |

Screenshot/paired comparison berada di `docs/ui-reference/verification/`; 11actual PNG dan8pasangan reference. Reference asli tidak diubah. Evidence run, preimages dan runtime fingerprints berada di `docs/evidence/wc-weekly-workspace/2026-11-22/`.

Rollback hanya hunks yang dimiliki setelah mengecek SHA. Jangan restore seluruh shared file atau menghapus signed native histories. Untuk fallback setelah data native ada, pertahankan read/export compatibility dan gunakan halaman histori `legacy_workflow=1`; jangan mengaktifkan kembali proposal funding langsung lama secara diam-diam.
