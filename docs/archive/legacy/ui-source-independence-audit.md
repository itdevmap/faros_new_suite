> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Global UI source-independence audit

Root cause: WorkspaceController.dashboard/show choose premium.* fixture roots vs operations.* business roots via mode/environment. ManagementReportController now has a newer operations.dashboard overview correction; preserve its presenter/geometry and detail/report actions. ApplyGlobalSource sets mode from authenticated source context; keep all authorization/scoping/simulation mutation rejection/revision locks. Template decision is presentation responsibility, not removal of security guards.

| Route | Fixture view before | Operational view before | Canonical target |
|---|---|---|---|
| dashboard | workspace.premium.dashboard | workspace.operations.dashboard; details reports | workspace.pages.dashboard; details keep canonical report page |
| workspace/statements | workspace.premium.statements (+statements-workspace) | workspace.operations.statements (+statement-review/history) | workspace.pages.statements |
| workspace/bank | workspace.premium.bank | workspace.operations.bank | workspace.pages.bank |
| workspace/ar | workspace.premium.ar | workspace.operations.documents | workspace.pages.documents (module ar) |
| workspace/ap | workspace.premium.ap | workspace.operations.documents (+holding) | workspace.pages.documents (module ap) |
| workspace/working-capital | workspace.premium.working-capital | workspace.operations.working-capital | workspace.pages.working-capital |
| workspace/sap | workspace.premium.sap | same | canonical SAP page |
| workspace/administration | workspace.premium.administration | same | canonical Admin page |
| reports | preview redirected to dashboard by safety policy | workspace.operations.report-center | canonical Report Center; fixture read-only data contract required |
| bank master | intake Upload Manual form embedded | operations.bank-account-form | same bank identity/master components in canonical Statements, preserve multi-account |

Legacy roots: workspace.dashboard,workspace.module and layouts.app; fixture loader failure can fall back there. Audit error/context denial/source overview renderers too. Existing root layout dashboard-v3 is shared but currently shell class/asset/module mounts select source-specific UI (data-dashboard-v3 vs live; bk/st/ar/ap/wc vs ops/control). CSS equality alone does not satisfy same page.

All eight official references visually read (Dashboard chart/progress/budget/closing/alerts/activity; bank three-panel; statement inbox/detail/OCR; AR/AP list/allocation/insight; WC weekly table/chart/cutoff/funding; SAP config/sync/history; Admin roles/matrix/workflow/audit). Design language: forest sidebar, mint ground, white cards, thin green borders, consistent header/KPI/tabs and data workspace. No data completeness invented from illustrated amounts.

Concurrent baseline: OperationalDashboard.php and operations/dashboard.blade.php + ManagementReportController already changed by Dashboard layout delivery; captured as current baseline, not overwritten with older archive. No active role/company/source data reset. Exact baseline source-before.json/zip under evidence/global-premium-v3/2026-11-17.


## Implemented correction and remaining verification

All listed module roots now map to workspace.pages.* (see UI_GLOBAL_STANDARD.md). Controllers no longer return premium/operational/legacy alternatives for those pages. Layout root classes/assets/mounts are selected by module/page only. ApplyGlobalSource still resolves and validates the data namespace; its only presentation-policy adjustment permits GET /reports simulation through a read-only provider. Saved report/open/export and all POST protections remain.

GlobalSourceController now validates named return destinations and tab names, drops old entity/filter IDs, and preserves the current module/tab. global-source.js uses serialized partial navigation and keeps filter slots visible consistently, while authoritative source identity fields remain read-only. Empty AR/AP information lives in the same evidence panel rather than an extra layout-shifting card. Stable scrollbar gutter prevents source row counts changing panel width.

Legacy inventory retained for rollback: workspace/dashboard.blade.php, workspace/module.blade.php, layouts/app.blade.php; premium/dashboard,statements,bank,ar,ap,working-capital,sap,administration roots; operations/dashboard,statements,bank,documents,working-capital,report-center roots. None is selected by the affected page controllers. Their partials may still be used by canonical pages. Old preview JS files remain on disk but no canonical shell mounts them. File presence is not a runtime fallback.

Registry read-only audit: local runtime has one active company SMA and one active Testing source with historical metadata-test timestamp. No active PMO/Production source; Staging runtime is not configured. Historical test success does not prove SAP reachable now. Browser matrix uses isolated Testing QA sources, not that live registry/session. SMA real-session screenshot and actual Production/Staging visual verification remain NOT TESTED. Do not present synthetic CompanyDB A/B as actual SAP integration acceptance.


## Fresh reverification - 18 November 2026

Supersedes earlier SMA visual NOT TESTED and management detail exception. Read docs/reviews/UI_REVERIFICATION_RESULT.md. Actual authenticated registered SMA Testing plus all other available source choices captured; five legacy/empty-state gaps fixed; all final deep-structure checks PASS. No UI-source acceptance claim is inferred from older partial/merged runs. Current proof:46tests1759assertions, actual224pages/1458checks,34interactions and synthetic1865checks. Financial UAT and unavailable SAP Production/Staging remain separate.
