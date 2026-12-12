> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Final Premium changed files - 18 November 2026

Source-only owned changes. Preserve parallel SAP memory work and persistent UAT history.

| File | Kind |
|---|---|
| [faros-app/resources/views/layouts/dashboard-v3.blade.php](../../../faros-app/resources/views/layouts/dashboard-v3.blade.php) | modified |
| [faros-app/resources/views/workspace/pages/dashboard.blade.php](../../../faros-app/resources/views/workspace/pages/dashboard.blade.php) | modified |
| [faros-app/public/css/premium-dashboard.css](../../../faros-app/public/css/premium-dashboard.css) | modified |
| [faros-app/public/css/canonical-pages.css](../../../faros-app/public/css/canonical-pages.css) | modified |
| [faros-app/public/js/dashboard-page.js](../../../faros-app/public/js/dashboard-page.js) | modified |
| [faros-app/app/Http/Controllers/IntakeController.php](../../../faros-app/app/Http/Controllers/IntakeController.php) | modified |
| [faros-app/app/Support/StatementPage.php](../../../faros-app/app/Support/StatementPage.php) | modified |
| [faros-app/resources/views/workspace/pages/statements.blade.php](../../../faros-app/resources/views/workspace/pages/statements.blade.php) | modified |
| [faros-app/resources/views/workspace/pages/statement-inbox.blade.php](../../../faros-app/resources/views/workspace/pages/statement-inbox.blade.php) | modified |
| [faros-app/public/js/v3-shell.js](../../../faros-app/public/js/v3-shell.js) | modified |
| [faros-app/resources/views/components/ui/icon.blade.php](../../../faros-app/resources/views/components/ui/icon.blade.php) | modified |
| [faros-app/resources/views/workspace/pages/bank.blade.php](../../../faros-app/resources/views/workspace/pages/bank.blade.php) | modified |
| [faros-app/public/js/operations-v3.js](../../../faros-app/public/js/operations-v3.js) | modified |
| [faros-app/tests/Feature/BankHttpPhase06Test.php](../../../faros-app/tests/Feature/BankHttpPhase06Test.php) | modified |
| [faros-app/resources/views/workspace/pages/documents.blade.php](../../../faros-app/resources/views/workspace/pages/documents.blade.php) | modified |
| [faros-app/resources/views/components/ui/workspace-tab-icon.blade.php](../../../faros-app/resources/views/components/ui/workspace-tab-icon.blade.php) | modified |
| [faros-app/resources/views/workspace/pages/working-capital.blade.php](../../../faros-app/resources/views/workspace/pages/working-capital.blade.php) | modified |
| [faros-app/resources/views/components/ui/budget-chart.blade.php](../../../faros-app/resources/views/components/ui/budget-chart.blade.php) | modified |
| [faros-app/app/Support/FinancialPage.php](../../../faros-app/app/Support/FinancialPage.php) | modified |
| [faros-app/resources/views/workspace/pages/sap.blade.php](../../../faros-app/resources/views/workspace/pages/sap.blade.php) | modified |
| [faros-app/resources/views/workspace/pages/administration.blade.php](../../../faros-app/resources/views/workspace/pages/administration.blade.php) | modified |
| [faros-app/app/Services/Intake/StatementIntake.php](../../../faros-app/app/Services/Intake/StatementIntake.php) | modified |
| [faros-app/routes/web.php](../../../faros-app/routes/web.php) | modified |
| [faros-app/resources/views/workspace/pages/bank-master.blade.php](../../../faros-app/resources/views/workspace/pages/bank-master.blade.php) | modified |
| [faros-app/app/Support/OperationMessage.php](../../../faros-app/app/Support/OperationMessage.php) | modified |
| [faros-app/app/Services/Reconciliation/SnapshotEvidence.php](../../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php) | modified |
| [faros-app/tests/Feature/FoundationTest.php](../../../faros-app/tests/Feature/FoundationTest.php) | modified |
| [faros-app/public/js/allocation-editor.js](../../../faros-app/public/js/allocation-editor.js) | new |
| [faros-app/resources/views/workspace/pages/bank-filters.blade.php](../../../faros-app/resources/views/workspace/pages/bank-filters.blade.php) | new |
| [faros-app/resources/views/workspace/pages/document-filters.blade.php](../../../faros-app/resources/views/workspace/pages/document-filters.blade.php) | new |
| [faros-app/resources/views/workspace/pages/document-payment.blade.php](../../../faros-app/resources/views/workspace/pages/document-payment.blade.php) | new |
| [faros-app/resources/views/workspace/pages/sap-source-picker.blade.php](../../../faros-app/resources/views/workspace/pages/sap-source-picker.blade.php) | new |
| [faros-app/tests/Feature/FinalPremiumInboxTest.php](../../../faros-app/tests/Feature/FinalPremiumInboxTest.php) | new |
| [faros-app/tests/Feature/FinalPremiumChartTest.php](../../../faros-app/tests/Feature/FinalPremiumChartTest.php) | new |
| [faros-app/tests/Feature/BankAccountStatusTest.php](../../../faros-app/tests/Feature/BankAccountStatusTest.php) | new |
| [faros-app/tests/Feature/SnapshotReadBudgetTest.php](../../../faros-app/tests/Feature/SnapshotReadBudgetTest.php) | new |

Full owned hunks and before/after SHA256: [diff](../../evidence/final-premium/2026-11-18/owned-source.diff), [manifest](../../evidence/final-premium/2026-11-18/changed-source.json).

New supporting audit scripts: scripts/final-premium-*.py and scripts/final_premium_transport.py. They drive the existing app/guarded Testing schema; they are not replacement application pages.

Documentation: UI_IMPLEMENTATION_MATRIX, UI_FUNCTIONAL_TEST_REPORT, UI_VISUAL_COMPARISON_REPORT, FINAL_PREMIUM_DELIVERY/PLAN, this list, user guide, preserved-history additions to CURRENT_PHASE/DECISION_LOG/HANDOVER_LOG/UI_GLOBAL_STANDARD and architecture relationship notes. Evidence includes references/before/after/source/state captures, routes, dependency/control graphs, JUnit logs and gallery.

No new migration or schema. Rollback only owned hunks after checking current hashes; never reset databases/roles/source history or overwrite shared files wholesale. operational-dashboard.js and DashboardPage.php match their captured baseline and are excluded.
