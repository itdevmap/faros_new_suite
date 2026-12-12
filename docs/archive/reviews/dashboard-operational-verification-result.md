> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard operational Premium UI V3 verification - 18 November 2026

**Canonical UI for all currently available sources: PASS. Overall acceptance: PARTIAL; do not advance to another module.** Fresh normal user login now succeeds. The current authenticated audit passes55checks with17screenshots across all four available source choices and both company-picker choices. Numeric actual KPI/cash-chart completeness is still unverified because financial evidence is unavailable; the known large-snapshot analysis limitation remains. No fixture values or fabricated live pass substitute for that gap.

Scope: Dashboard overview, global source/company selection, native period control, its management detail link, four KPI destinations, chart/budget controls and their permission/isolation/loading/error dependencies. No unrelated application sweep, deployment, phase advance, finance/SAP write or actual user permission/master changes. See [ownership/acceptance/rollback plan](dashboard-operational-verification-plan.md).

## 1. Executable route/controller/view trace

| Layer | File / behavior |
|---|---|
| Route | `faros-app/routes/web.php:36`: `GET|HEAD /dashboard`, `WorkspaceController@dashboard`, middleware `web`, `auth`, `active`; authenticated route group is session-blocked. [Runtime route output](../../evidence/dashboard-operational-verification/2026-11-18/route-mapping.json). |
| Global context | `bootstrap/app.php` appends `ApplyGlobalSource`; `app/Http/Middleware/ApplyGlobalSource.php` injects global company/environment/source, overrides old mode query, rejects conflicting scope409 and stale mutation revision409; preview cannot mutate real finance. |
| Entry controller | `app/Http/Controllers/WorkspaceController.php:18`: operational/production delegates to `ManagementReportController::page`; fixture overview returns `DashboardPage::VIEW` at36. |
| Operational controller | `app/Http/Controllers/ManagementReportController.php:20`: rights/company grants, `ManagementReports::parameters/calculate`, `OperationalDashboard::build`, `DashboardPage::operational`, same `DashboardPage::VIEW` at70. |
| Canonical definition | `app/Support/DashboardPage.php:8`: `VIEW = 'workspace.pages.dashboard'`; contract `faros.dashboard.v3.1`. CompanyDB/company/environment do not select another view. |
| View | `resources/views/workspace/pages/dashboard.blade.php`: same header, four KPI slots, cash chart/three modes/range/exact-value table, reconciliation progress, weekly budget selector, closing, alerts and activity for both providers. |
| Layout/assets | `resources/views/layouts/dashboard-v3.blade.php`; common `dashboard-v3.css`, `premium-dashboard.css`, `canonical-pages.css`. `control-v3.js:19` mounts `dashboard-page.js`. Operational report CSS overrides are excluded from the Dashboard. |
| Report details | `details=1` or non-Ringkasan report tab opens **separate canonical management-report page** (`ManagementPage::VIEW`), not a second Dashboard. It keeps existing report/history/export policies. |

The refreshed [source trace](../../evidence/dashboard-operational-verification/2026-11-18/canonical-code-trace.json) fingerprints29 related files and11 reachable Blade views/components. No reachable Dashboard branch selects the legacy Dashboard or `operations.reports`. Legacy source files may remain on disk; absence of a route to them, rather than deletion alone, is the relevant check.

```mermaid
flowchart LR
    R[GET /dashboard] --> G[Auth + active + global source scope]
    G --> W[WorkspaceController.dashboard]
    W --> F[Fixture data contract]
    W --> M[ManagementReportController.page]
    M --> A[Permission + company/environment/source queries]
    A --> O[OperationalDashboard + DashboardPage]
    F --> V[workspace.pages.dashboard]
    O --> V
    V --> L[Premium V3 layout + same panels + dashboard-page.js]
```

## 2. Source/company/environment matrix

| Scope | Latest code/backend | Latest isolated browser | Latest actual authenticated build |
|---|---|---|---|
| Fixture local | Same overview/contract; finance form disabled | Same panel rectangles and populated illustrative chart | Current authenticated screenshot captured; illustration clearly labeled |
| FAROS Testing | Same overview, native period, company/env input | Same panels, period redirect, loading/error/retry | Current screenshots for all-authorized/SMA; same canonical panel rectangles |
| FAROS Production data namespace | Same overview/native period, Production input checked | Backend period/Production input pass | Current all-authorized/SMA screenshots; this local namespace is not a deployed Production/SAP connection |
| SAP SMA Testing | Same operational branch and scope guards | Two synthetic Testing CompanyDB use same root/panels; not SMA live evidence | Current SMA screenshots + native October period, KPI/chart/table/budget/loading/error/retry interactions PASS |
| Two authorized companies, distinct CompanyDB | New test proves same view, correct company/source/CompanyDB and excludes other-company bank accounts | Browser has two CompanyDB in one synthetic company | Second actual company/CompanyDB unavailable; NOT TESTED |
| SAP Production / Staging | Existing production guards covered; no source activated | Not presented as live evidence | Unavailable; NOT TESTED |

The earlier full-source audit is [historical evidence](final-premium-delivery.md). The **new current-build actual audit** is [actual-browser-results.json](../../evidence/dashboard-operational-verification/2026-11-18/actual-browser-results.json):55PASS/0FAIL,17PNG,8picker combinations. Four sources are Fixture, FAROS Testing, FAROS Production and SAP SMA Testing; company choices are all-authorized/SMA. These are not eight independent companies: SAP automatically resolves SMA ownership and simulation ignores real company filters. First login-timeout attempt remains `actual-browser-attempt01.json`. [Available picker options](../../evidence/dashboard-operational-verification/2026-11-18/actual-available-scopes.json) record the actual authorized choices.

## 3. Screenshot and visual comparison

Reference [01-dashboard-premium.png](../../ui-reference/01-dashboard-premium.png) is **1672x941**; original PNG dimensions/hash are in [reference.json](../../evidence/dashboard-operational-verification/2026-11-18/reference.json).

Current actual screenshot [SAP SMA Testing - October2026](../../evidence/dashboard-operational-verification/2026-11-18/actual-sap-sma-october-final-1672.png) is **1672x941**, captured after applying the native October filter. It shows source SAP SMA Testing, company SMA, cut-off2026-10-31, real0/259bank transactions and honest unknown monetary KPIs. Profile/activity private text is masked. The earlier [before-fix screenshot](../../evidence/dashboard-operational-verification/2026-11-18/before-operational-dashboard-1672.png) is retained as history, not substituted for the new capture.

The [offline comparison gallery](../../evidence/dashboard-operational-verification/2026-11-18/index.html) now includes **current authenticated operational screenshots**, source-selectable reference/current overlay, all source/company captures, actual native-period/validation/loading/network-error/responsive captures and explicitly labeled supplementary synthetic evidence. It is an evidence viewer, not a new application preview. [Actual panel comparison](../../evidence/dashboard-operational-verification/2026-11-18/actual-panel-comparison.json) finds no rectangle difference above1px across all eight picker combinations, including KPI/chart/progress/budget/closing/alerts/activity; this is not a raster pixel-similarity score.

| Reference area | Observed implementation |
|---|---|
| Sidebar/topbar | Forest/mint, same layout; real global source controls and added native period shortcut replace illustrative CompanyDB/period controls. |
| KPI row | Same four slots/labels/order; current synthetic geometry y150, not legacy reporting filters. Unknown operational amounts stay `Belum tersedia`. |
| Main row | Cash graph left and progress right; same rectangles across fixture/operational synthetic providers. |
| Bottom row | Budget above Closing on left; Alert center; Recent Activity right. Current accepted normal-state bottom y939 at941 viewport. |
| Financial illustration | Reference numeric balances/trends, successful checks and chart lines are not copied into actual data. Operational chart has no fake points when evidence is absent. |
| Range and progress semantics | Existing real service supplies5weeks; UI offers5weeks/3initial weeks, not illustrated3months. AR/AP rings measure evidenced control coverage, not percentage of invoices settled. These are disclosed functional differences, not a pixel-perfect claim. |
| Error/loading | Same canonical page retained; busy/disabled refresh, visible alert/retry; validation message appears above KPI and naturally moves content down. |

No quantitative pixel-match percentage is claimed. The graph's data/provenance, real source controls, rights-driven navigation, explanatory text and new period shortcut differ from the illustration. Missing actual data prevents numeric-chart financial acceptance.

## 4. Controlled fix and meaningful tests

Found concrete gap: previous period shortcut only linked to the management report detail filter. Submitting did not return to the main Dashboard. Fixed using the **existing** validated calculation path:

- Topbar `Periode` opens a native overview date form; valid GET submits to `/dashboard` without `details=1`.
- Company/environment follow global context; conflicting query scope still409. Source revision/security/calculation formulas are unchanged.
- Invalid period displays server validation feedback with alert role and error colors; simulation form is disabled with a reason.
- No API/backend/schema/data model added. No new financial mutation or custom accounting formula.

Latest backend: **26 tests /409 assertions PASS**, no skips, [exact invocation/result](../../evidence/dashboard-operational-verification/2026-11-18/regression.txt). Families: `DashboardOperationalControlsTest`, `CanonicalDashboardTest`, `OperationalDashboardTest`, `DashboardV3Test`, `GlobalSourceTest`. New tests include native period for FAROS Testing/Production and SAP Testing, validation feedback, scope tampering, disabled fixture and two authorized company/CompanyDB isolation.

Negative coverage includes admin does not become finance operator, unauthorized company/source, revoked grants, stale source and POST revision, cross-source query, no simulation mutation, production preview rejection, missing evidence does not become zero, future actual unknown, separate bank/control progress and no unauthorized Working Capital calculation. `Http::preventStrayRequests` plus `assertNothingSent` ensures these view/filter tests do not contact SAP.

Latest **actual authenticated browser**:55checks/0FAIL,17PNG. All eight source/company picker combinations have the same canonical contract and panel rectangles. Native period changes cutoff and selected bank period (0/259October transactions), retains source/company, rejects reversed dates visibly; four KPI destinations retain SAP scope; chart modes/range, exact table and week selector work. Actual browser-local latency/offline tests show busy+disabled refresh, retained canonical content, alert+retry, then successful recovery.1366/390viewport overflow checks pass. Only same-origin GET/HEAD and normal POST `/context/source` were observed; no finance/SAP mutation/test/sync request. The browser stays open on SMA October for inspection.

Latest isolated browser: see [exact results](../../evidence/dashboard-operational-verification/2026-11-18/synthetic-browser/browser-results.json). Tests check all ten Dashboard geometry keys and matching rectangles, three chart modes, exact table, all four KPI destinations, second CompanyDB, native HTTP period/invalid redirect, responsive overflow, busy/refresh, browser-local network fault, alert/retry and source retention. New validation-color correction was recaptured. Synthetic identities/sources retired and own QA servers stopped; actual application8871 and visible audit browser remain open.

Earlier failed backend attempts are retained as diagnostic evidence. Their multi-request in-process flash assertion was corrected to test returned validation messages/rendering separately; **real HTTP browser redirect independently passes**, so no negative test or production error handling was bypassed. Earlier login-timeout attempt is retained too.

## 5. Control inventory and remaining limitations

| Control | Implementation / verification status |
|---|---|
| Company/source + Terapkan Global | Real POST `/context/source`, session scope and sanitized audit; backend positives/negatives PASS. Latest actual selection/retention across eight picker combinations PASS. |
| Periode + Terapkan Periode | Opens/focuses native date inputs, validated GET returns same overview; backend and real HTTP synthetic PASS. Latest actual October form/validation/main-overview return PASS. |
| Four KPI cards | Links to Bank/AR/AP/Working Capital; synthetic and latest actual four-destination navigation PASS. Source persists globally. **Period is module-specific and is not automatically forwarded** by these KPI links; do not claim otherwise. |
| Cash/AR/AP modes + chart range | Latest actual mode/pressed-state/range controls and honest empty graph PASS; populated illustration is supplementary only. Numeric actual-source chart remains NOT VERIFIED. |
| Lihat angka | Latest actual show/hide exact-value table PASS, including honest unknown values. |
| Week selector | Latest actual week selection to2026-W45 PASS; unavailable if no weeks. Actual numeric week changes remain NOT VERIFIED. |
| Progress/detail/budget links | Real module routes; rights/source rechecked by destination, not finance approval. |
| Alerts Lihat Semua | Real canonical report Exceptions tab, preserves report scope/input. |
| Activity Lihat Semua | Real canonical report SLA/history destination; no fabricated SAP activity. |
| Filter/laporan rinci link | Real management page, existing tabs/filter/history/capture/export policies retained; actual capture/export not performed. |
| Refresh / Retry | Real same-origin GET, disabled while loading; retains previous canonical content on network failure and retries. Latest actual browser-local fault/loading/retry/source-retention test PASS; no SAP sync. |
| Sidebar, source notice, profile, reference help, footer period | Existing real navigation/presentation controls, no hidden finance POST. This focused run does not claim every profile/footer action was re-exercised against actual SMA. Logout intentionally left unused so the user can inspect the audited SMA October page. |
| Six Closing Readiness checkboxes | **Disabled read-only indicators**, not functioning approvals: Bank, AR, AP, adjustment review, SAP adjustment finalization, closing authorization. They do not authorize or post anything; existing UI explicitly says unverified independently. |
| Average weekly cash summary | Unknown until complete actual history is available; not a simulated amount or an implemented substitute for missing history. |

No newly found active no-op button is concealed. Disabled simulation period/absent-week selector/closing indicators are disclosed. Overall acceptance remains PARTIAL because actual financial numeric evidence is incomplete; current authenticated source screenshots/control interactions now PASS; read-only indicators must not be presented as a completed closing workflow.

Actual large SAP snapshot analysis remains separately blocked by the documented memory budget, [SMA Bank diagnosis](sma-bank-diagnostic-2026-11-18.md). This UI task did not remove the guard, run sync, approve statements or change SAP data. No fabricated balances/candidates, no writes to SAP B1.

## 6. Files, audit, schema and rollback

Changed application files only:

1. `faros-app/resources/views/workspace/pages/dashboard.blade.php`
2. `faros-app/resources/views/layouts/dashboard-v3.blade.php` (Dashboard-only conditional shortcut)
3. `faros-app/public/css/premium-dashboard.css` (Dashboard-only period/error styles)
4. `faros-app/public/js/dashboard-page.js` (period opener)
5. New `faros-app/tests/Feature/DashboardOperationalControlsTest.php`.

Audit scripts: `dashboard-operational-actual.py`, `dashboard-operational-synthetic-browser.py`, `dashboard-operational-regression.py`, `dashboard-operational-evidence.py`, `dashboard-operational-health.py`; supporting temporary probe/sanitizer scripts are audit tooling, not application routes. Documentation: this result, plan, [user guide](../guides/dashboard-operational-verification-user-guide.md), current-phase/decision/handover entries and scoped evidence.

[Owned diff](../../evidence/dashboard-operational-verification/2026-11-18/owned-source.diff), [before hashes](../../evidence/dashboard-operational-verification/2026-11-18/source-before.json), [after hashes](../../evidence/dashboard-operational-verification/2026-11-18/source-after.json) and exact pre-change ZIP permit review/rollback of owned hunks only. Git metadata/executable unavailable; no commit claim. Preserve parallel SAP work and UAT checklist. Never restore shared files wholesale over later work.

No migration, table, column or relationship changes. Existing18 migrations in each local/guarded Testing schema remain. Existing source/company/environment relationships and ERD/data dictionary unchanged. Read-only [health check](../../evidence/dashboard-operational-verification/2026-11-18/after-health.json) verifies both audit chains. Period reads reuse `reports.viewed`; context selection reuses `source_context.changed`; no new financial audit action is necessary. Validation errors remain validation failures, not report success.

Current authenticated screenshot/control gate is now satisfied for all available sources. The visible audit browser remains open on SAP SMA Testing/October for user inspection, as requested. Next required acceptance gate is complete authorized financial evidence for numeric KPI/actual graphs and the disclosed reference/function differences (3months vs5weeks, independently unverified closing indicators). Do not advance to another module or claim full financial/pixel acceptance. No new application changes were needed in this continuation; existing26/409backend and89synthetic tests remain applicable. Refreshed audit chains/migration health remain in the evidence directory.
