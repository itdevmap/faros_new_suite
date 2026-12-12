> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Global Premium V3 — changed source files

Baseline SHA/archive: evidence/global-premium-v3/2026-11-17/source-before.*. No Git available. Generated bootstrap/cache files excluded. Source manifest contains no .env/secrets.

| Status | File |
|---|---|
| modified | `faros-app/app/Http/Controllers/AdministrationController.php` |
| modified | `faros-app/app/Http/Controllers/BankReconciliationController.php` |
| modified | `faros-app/app/Http/Controllers/DocumentReconciliationController.php` |
| modified | `faros-app/app/Http/Controllers/GlobalSourceController.php` |
| modified | `faros-app/app/Http/Controllers/IntakeController.php` |
| modified | `faros-app/app/Http/Controllers/ManagementReportController.php` |
| modified | `faros-app/app/Http/Controllers/ReportCenterController.php` |
| modified | `faros-app/app/Http/Controllers/SapController.php` |
| modified | `faros-app/app/Http/Controllers/WorkingCapitalController.php` |
| modified | `faros-app/app/Http/Controllers/WorkspaceController.php` |
| modified | `faros-app/app/Http/Middleware/ApplyGlobalSource.php` |
| modified | `faros-app/resources/views/layouts/dashboard-v3.blade.php` |
| modified | `faros-app/resources/views/workspace/global-source-picker.blade.php` |
| modified | `faros-app/resources/views/workspace/operations/holding.blade.php` |
| modified | `faros-app/public/js/control-v3.js` |
| modified | `faros-app/public/js/global-source.js` |
| modified | `faros-app/public/js/premium.js` |
| modified | `faros-app/public/js/v3-shell.js` |
| modified | `faros-app/tests/Feature/AdministrationPhase02Test.php` |
| modified | `faros-app/tests/Feature/ApV3Test.php` |
| modified | `faros-app/tests/Feature/ArV3Test.php` |
| modified | `faros-app/tests/Feature/BankV3Test.php` |
| modified | `faros-app/tests/Feature/DashboardV3Test.php` |
| modified | `faros-app/tests/Feature/GlobalSourceTest.php` |
| modified | `faros-app/tests/Feature/IntakePhase04Test.php` |
| modified | `faros-app/tests/Feature/PremiumUiTest.php` |
| modified | `faros-app/tests/Feature/StatementV3Test.php` |
| modified | `faros-app/tests/Feature/WorkingCapitalHttpPhase09Test.php` |
| modified | `faros-app/tests/Feature/WorkingCapitalV3Test.php` |
| modified | `faros-app/bootstrap/app.php` |
| new | `faros-app/app/Support/DashboardPage.php` |
| new | `faros-app/app/Support/FinancialPage.php` |
| new | `faros-app/app/Support/ReportPage.php` |
| new | `faros-app/app/Support/StatementPage.php` |
| new | `faros-app/resources/views/errors/403.blade.php` |
| new | `faros-app/resources/views/errors/404.blade.php` |
| new | `faros-app/resources/views/errors/419.blade.php` |
| new | `faros-app/resources/views/errors/429.blade.php` |
| new | `faros-app/resources/views/errors/500.blade.php` |
| new | `faros-app/resources/views/errors/503.blade.php` |
| new | `faros-app/resources/views/errors/premium.blade.php` |
| new | `faros-app/resources/views/workspace/pages/administration.blade.php` |
| new | `faros-app/resources/views/workspace/pages/bank-master.blade.php` |
| new | `faros-app/resources/views/workspace/pages/bank.blade.php` |
| new | `faros-app/resources/views/workspace/pages/dashboard.blade.php` |
| new | `faros-app/resources/views/workspace/pages/documents.blade.php` |
| new | `faros-app/resources/views/workspace/pages/report-center.blade.php` |
| new | `faros-app/resources/views/workspace/pages/sap.blade.php` |
| new | `faros-app/resources/views/workspace/pages/statement-inbox.blade.php` |
| new | `faros-app/resources/views/workspace/pages/statements.blade.php` |
| new | `faros-app/resources/views/workspace/pages/toolbar.blade.php` |
| new | `faros-app/resources/views/workspace/pages/working-capital.blade.php` |
| new | `faros-app/resources/views/components/ui/budget-chart.blade.php` |
| new | `faros-app/public/css/canonical-pages.css` |
| new | `faros-app/public/css/premium-dashboard.css` |
| new | `faros-app/public/js/dashboard-page.js` |
| new | `faros-app/tests/Feature/CanonicalConfigurationTest.php` |
| new | `faros-app/tests/Feature/CanonicalDashboardTest.php` |
| new | `faros-app/tests/Feature/CanonicalFinancialPageTest.php` |
| new | `faros-app/tests/Feature/CanonicalStatementTest.php` |

Additional owned deliverables: scripts/global-premium-*-browser.py (Dashboard, Statements, Bank, Documents, WC, final, states, delta); reviews/GLOBAL_PREMIUM_V3_PLAN.md; UI_GLOBAL_STANDARD.md; UI_SOURCE_INDEPENDENCE_AUDIT.md; UI_SCREENSHOT_COMPARISON.md; guides/GLOBAL_PREMIUM_V3_USER_GUIDE.md; this inventory/delivery; CURRENT_PHASE.md, DECISION_LOG.md, HANDOVER_LOG.md; evidence JSON/XML/logs/screenshots/gallery.

No service/job/model/route/config/migration source changed. No financial relationship/schema change. User UAT JSON/Markdown/guide preserved. Existing OperationalDashboard and earlier delivery source preserved at baseline.
