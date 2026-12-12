> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-01 — visual comparison and verification

## Baseline and comparison method

Primary reference [01-dashboard-premium.png](../../ui-reference/01-dashboard-premium.png) is1672×941. Browser screenshots use Chrome at the same CSS viewport/deviceScaleFactor1. Reduced-motion emulation removes transition timing from final captures. Additional1600×900,1440×900,1024×900 and390×844 screenshots capture full page height; a small vertical scroll on900px desktop is intentional. Tests verify requested width equals actual innerWidth, not just absence of reported overflow.

Use the [side-by-side and adjustable overlay](../../evidence/ui-01-v3/2026-11-16/comparison.html) locally. It includes reference/final and before/final; no dependencies/network calls. The PNG remains a reference, never an application background. Reference rectangles below were manually estimated from the image, then compared with actual DOM bounds in geometry.json. This is **not an automated pixel similarity score** or proof of 100% identical appearance.

## Observed differences and corrections

| Observation | Before / first capture | Correction / final state |
|---|---|---|
| Overall composition | Previous Dashboard five KPI, three middle columns, large budget table | Four KPI; chart + vertical progress; three lower columns with stacked budget/closing |
| Sidebar / topbar | Previous230/66px plus disclosure row |268/56px; disclosure integrated into header/source, original Bank shell preserved |
| Vertical fold | First middle314px, bottom424px; lower panels clipped |Middle288px; bottom358px at y571; budget156px/closing192px; all panels within941px |
| Header/entity text | First Alert showed literal `&amp;` | Correct Blade expression escaping, actual ampersand |
| Mobile capture | First resize transient widened viewport to563px | Reduced motion, no mobile margin transition, strict viewport checks; final390px exactly |
| Chart | Fixed680-wide SVG made labels shrink on narrow screens, unused horizontal space | ViewBox follows CSS container width; ResizeObserver adapts after resize/collapse; text retains CSS scale |
| Lower grid alignment | First equal left/middle weights differed from reference | Adjusted column ratio and17px content inset; region edges within a few pixels of manually estimated reference |
| Interaction/focus | Existing Dashboard had no collapsing sidebar | Desktop collapse, mobile drawer/inert hidden links, scrim/Escape and profile focus return; GET async states retained |

### Final geometry at1672×941

| Region | Reference estimate | Measured implementation |
|---|---|---|
| Sidebar / topbar |268 wide /56 high |268 /56 |
| KPI start / height |y151 /105 |y150 /106 |
| Chart |x285 y270, about939×288 |x285 y270,939.125×288 |
| Progress |x1236 y270, about428×288 |x1236.125 y270,426.875×288 |
| Weekly budget |x285 y571, about468×156 |x285 y571,467.625×156 |
| Closing |x285 y737, about468×192 |x285 y737,467.625×192 |
| Alerts |about x766 y571,462×358 |x764.625 y571,461.25×358 |
| Activity |about x1240 y571,426×358 |x1237.875 y571,425.125×358 |

Small subpixel/edge differences remain; no pixel-perfect claim. Compare actual screenshots rather than assuming this geometry also means identical illustration/font/content rendering.

## Intentional differences from the mockup

- The reference uses PMO/Z_PMI2, SAP read-only status, portrait and source selectors. Actual context uses fixture.company, local SIMULASI source, fixture.as_of, SAP **belum terhubung** and the authenticated user's initial/profile/logout. Selects are disabled because backend source/company/period state is absent; no permissions are simulated.
- KPI amounts come from the unchanged existing fixture, not reference243.75m/24.68b/17.35b/36.42b. No invented prior-period growth, tolerance or business-health badge. Projected cash8.05b is W47; draft funding remains excluded.
- Chart has five actual-source weeks W46–W50 rather than12 invented Aug–Oct points. Its available projection slopes downward. W47+ actual stays null, so there is only one historical actual point. Historical cash8.45b is synthetic and unverified; weekly average−380m is explicitly budget, not actual.
- Progress is3/8 Bank,1/5 AR and1/5 AP, not92/86/89%; fixture status is not approval or settlement evidence across modules.
- Budget is2.8b planned/2.4b actual with85.7% total AR+AP absorption and400m remainder. The screenshot's8.5b/7.92b/93.2% values are not substituted into source data. Future actual and absorption say unavailable.
- Closing is “Belum diverifikasi”; six checkboxes disabled and no invented80% ready/approved state. Alerts use actual fixture unmatched/review/null/funding conditions, not invented tolerance/overdue counts. Activity is visibly illustrative, not a fake completed sync or audit trail.
- Lighthouse/logo/city/icon details are lightweight code-native SVG interpretations. Segoe UI/system font replaces the unavailable exact font/photo/illustration package; these aesthetic differences remain for user review. No remote stock assets or dependencies added.

## Tests and evidence

- Existing and new PHPUnit: **46 tests /363 assertions PASS**, no errors/failures/skips. [JUnit](../../evidence/ui-01-v3/2026-11-16/phpunit.xml), [execution record](../../evidence/ui-01-v3/2026-11-16/phpunit.txt). Auth/database/source/null/production negative coverage retained. Tests do not claim a missing matching/approval engine works.
- Baseline browser:6 PASS/0 FAIL, two same-viewport screenshots. First V3 browser:36 PASS/0 FAIL, but visual review caught geometry/encoding/resize defects beyond those initial assertions. Review run40 PASS/0 FAIL; **final47 PASS/0 FAIL with8 screenshots** adds fold geometry, exact viewport and chart scale checks. Read final [browser-results.json](../../evidence/ui-01-v3/2026-11-16/after/browser-results.json). Preserve first/review evidence as history.
- Browser exercises source identity, four KPI/composition, chart modes/window, budget actual/null/variance/remaining, details, disabled closing, profile/logout/Escape, sidebar collapse and mobile focusability, real pending+single-flight, failure+retry, Bank↔Dashboard partial navigation, preserved Bank shell and Statements empty shell, no remote/business requests or JS runtime errors.
- Source-hash audit in inventory-diff.json checks protected backend/auth/routes/migrations/config/fixture/Bank/other-module views and all previous evidence. Secret checks do not print secret values. Owned QA processes and synthetic test identity are cleaned after each run; user8871 and MySQL left untouched.

Bank before/after screenshots at1672×941 are byte-identical (SHA-256), in addition to source preservation. Initial delivery-audit migration counter matched the separate laravel-starter reference migration as well as the five actual app migrations, producing one audit FAIL despite unchanged hashes. The counter was corrected to the actual app directory and checks the reference separately; initial audit evidence is preserved. This did not change or rerun migrations, tests or negative business controls.

No SAP, real company-policy/approval, production browser, full WCAG, performance/load, financial-engine or automated raster-diff pass is claimed. Human visual review remains required. UI-02 has not been implemented.

## Screenshots

| State | Evidence |
|---|---|
| Before Dashboard | [1672×941](../../evidence/ui-01-v3/2026-11-16/before/01-dashboard-1672x941.png) |
| Final Dashboard | [1672×941](../../evidence/ui-01-v3/2026-11-16/after/01-dashboard-1672x941.png) |
| Future actual unavailable | [W47](../../evidence/ui-01-v3/2026-11-16/after/02-future-actual.png) |
| Request error/retry | [Error](../../evidence/ui-01-v3/2026-11-16/after/03-network-error.png) |
| Bank preserved | [1672×941](../../evidence/ui-01-v3/2026-11-16/after/04-bank-preserved-1672x941.png) |
| Other desktop sizes | [1600](../../evidence/ui-01-v3/2026-11-16/after/05-dashboard-1600.png), [1440](../../evidence/ui-01-v3/2026-11-16/after/05-dashboard-1440.png) |
| Tablet/mobile | [1024](../../evidence/ui-01-v3/2026-11-16/after/05-dashboard-1024.png), [390](../../evidence/ui-01-v3/2026-11-16/after/05-dashboard-390.png) |
