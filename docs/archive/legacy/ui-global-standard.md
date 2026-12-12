> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS — One Premium UI V3

17 November 2026. Frontend correction under existing phase gate; no new business phase. Authority: GLOBAL PREMIUM UI V3 ENFORCEMENT attachment. See reviews/GLOBAL_PREMIUM_V3_PLAN.md for ownership/rollback and UI_SOURCE_INDEPENDENCE_AUDIT.md for baseline roots.

## Canonical page mapping

| URL / function | One root for every provider | Data contract |
|---|---|---|
| /dashboard overview | workspace.pages.dashboard | DashboardPage, faros.dashboard.v3.1 |
| /workspace/statements | workspace.pages.statements | StatementPage, faros.statements.v3.1 |
| /workspace/bank | workspace.pages.bank | FinancialPage, faros.financial.v3.1 |
| /workspace/ar and /ap | workspace.pages.documents, module selects labels | FinancialPage, faros.financial.v3.1 |
| /workspace/working-capital | workspace.pages.working-capital | FinancialPage, faros.financial.v3.1 |
| /workspace/sap | workspace.pages.sap | Existing authorized controller data; configuration.v3.1 |
| /workspace/administration | workspace.pages.administration | Existing authorized controller data; configuration.v3.1 |
| /dashboard details/non-summary and management snapshots | workspace.pages.management-report | ManagementPage, faros.management.v3.1 |
| /reports and saved report | workspace.pages.report-center | ReportPage, faros.reports.v3.1 |
| Bank master, Upload Manual tab | workspace.pages.bank-master | Existing authorized accounts and registration form |
| /context | workspace.global-source | Existing authorized metadata, common shell |
| Restricted / missing / request error | errors.premium | Safe status only, no financial fixture payload |

Management dashboard details and immutable report detail/export retain their existing authorized content under the same shell. Their page type is independent of source.

## Shared presentation

`layouts.dashboard-v3` is the only authenticated module shell. Shell classes and CSS selection depend on page/module, never CompanyDB/source/environment. `control-v3.js` mounts capabilities by actual component markers. Mint background, forest sidebar, white cards, green primary/focus/borders and soft shadows follow the accepted V3 family and UI_DESIGN_TOKENS. Existing module CSS is retained to preserve geometry; canonical-pages.css supplies shared grids and responsive states.

The toolbar provides breadcrumb, menu search and a period shortcut to the page's real filter; it does not invent a global accounting period. Global company/source, source state, profile, notification explanation, tabs and refresh are shared. Actual data, text length, permitted controls and row counts may differ. Sources cannot choose an older design.

## Provider contract and evidence

Providers normalize presentation data only. Operational controllers retain AccessControl, authorized queries, source namespace and existing services. Dashboard reuses OperationalDashboard. Fixture adapters construct unsaved display rows, never persist models/evidence. Missing data stays null/unknown; future actual is not zero. Fixture mutations are disabled and the server still rejects operational POSTs with409. Report fixture never calls calculate/open/capture or reads saved financial reports.

WC distinguishes baseline budget, AR/AP invoice plans, actual, forecast, verified/provisional cut-off and funding. Chart geometry uses floats solely for relative bars; exact financial values stay in existing Decimal services and tables. No financial arithmetic/engine/schema changes. Testing single-actor button eligibility now reflects the already configured TestingWorkflowAccess service; backend approval rules were not changed.

```mermaid
flowchart LR
  Scope[Authenticated role + company/source/environment] --> Service[Existing authorized services]
  Service --> VM[Normalized page provider]
  Fixture[Explicit local simulation] --> VM
  VM --> Page[One canonical Blade page per module]
  Page --> Shell[Shared Premium V3 shell]
  Page --> Forms[Existing protected actions]
```

## Navigation, async and performance

Source POST uses the existing CSRF-protected context endpoint and the same serialized fetch navigation path as tabs. The server chooses a named destination with validated page/module/tab. Old account/import/case/filter identifiers are dropped. No arbitrary return URL, automatic sync or ERP posting. Source revision/session mutex and service scope remain authoritative; old-tab forms still fail closed.

Only one navigation/source change may run at once. Source loading makes the old main content inert; busy/error/retry states remain premium. Retry never automatically repeats a source mutation. Download/upload/parse/sync and finance forms retain their existing pending/progress and server protections. No framework rebuild, no new polling loop/cache, no new unbounded query. Bank consumed lookups are the same existing bounded per-page calls, now outside Blade; this correction does not claim to remove that pre-existing query pattern. No load/stress benchmark claim.

## Maintenance rules

Add provider fields and shared component states, not source-specific root views. Maintain backend authorization even when hiding buttons. Retained premium.* and operations.* legacy roots are not route fallbacks. Reusable operations partials and SAP/approval partials remain active dependencies; do not delete them by folder name. Source switching must not change filters or period silently beyond documented source-bound reset.

No migrations: existing18 unchanged. No database relationship change; ERD remains valid. All test identities/source registries are isolated QA metadata, retired after use. Original uploads, pending jobs, financial records, user roles and parallel UAT checklist results remain intact.


18 November reverification: legacy Management details no longer use operations.reports. Actual SMA UI and full source matrix are verified in reviews/UI_REVERIFICATION_RESULT.md; legacy roots retained for rollback are unreachable.


## Final Premium acceptance checkpoint - 18 November 2026

The page mapping above remains source-independent. Shared desktop topbar56px; breadcrumb/menu-search/period toolbar now follows main content so it does not displace the reference fold. Canonical Inbox uses list/attachment/extraction panels; Bank uses a paginated mutation table, matching/detail/insight and exact local allocation preview; AR/AP use shared list/payment/source-application/aging frame. WC displays approved baseline separately from planned invoices, actual and forecast, with unknown future values retained. SAP source/credential/TLS controls use native disclosures and real endpoints, no action=#. Admin search lives in its role card. Master table is paginated with real guarded status actions.

Loading/error/403/404 never select legacy roots. Snapshot memory refusal must retain canonical tables/panels and explicit unknowns; it is not data success. Source-dependent quantities, completeness, warnings and authorized/disabled actions may differ while roots/contracts/structure stay the same. Final Bank-specific table-layout/wrapping keeps long-reference descriptions from displacing the amount column; inspect inner-table bounds in addition to global page overflow.

Broader visual/full-functional acceptance remains PARTIAL for reasons in UI_IMPLEMENTATION_MATRIX/UI_FUNCTIONAL_TEST_REPORT/UI_VISUAL_COMPARISON_REPORT. Actual224source screenshots precede the last scoped Bank wrapping correction; the final focused synthetic check is separate. No pixel-score or live financial acceptance inferred. Gallery and code/route/control proof: evidence/final-premium/2026-11-18/index.html.
