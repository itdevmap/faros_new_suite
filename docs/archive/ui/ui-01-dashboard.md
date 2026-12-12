> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-01 — Dashboard Keuangan V3

## UI reference and route mapping

Primary image: `docs/ui-reference/01-dashboard-premium.png`, 1672×941, opened and measured visually. Same existing authenticated GET `/dashboard` → `WorkspaceController::dashboard` → `PremiumPreview::data` → `workspace/premium/dashboard.blade.php`. New view layout `layouts/dashboard-v3.blade.php`; controller/route/adapter untouched. Outside local/testing, adapter returns null and original `workspace/dashboard.blade.php` remains the fallback with no dummy payload. No new module.

## UI component mapping

| Reference region | Implementation | Functional behavior |
|---|---|---|
| Sidebar / logo / lighthouse | dashboard-v3 layout + v3-lighthouse.svg, existing destinations | Active Dashboard, collapse/expand; mobile offcanvas, scrim/Escape/focus, hidden nav inert |
| Top selectors / SAP / profile | Layout using preview.company/as_of and existing auth user | Fixture identity only; company/source/snapshot selectors disabled with explanation; profile uses real logout |
| Header / city | Existing Dashboard view + v3-skyline.svg | Title, compact SIMULASI disclosure, refresh actual GET |
| Four KPI | x-ui.kpi-card / icon / status-badge | Source Bank/AR/AP values; W47 cash projection; no invented historic deltas/tolerance |
| Chart + cash summary | x-ui.card + dashboard-v3.js SVG | Cash/AR/AP modes, five or first three weeks; actual gaps stay null; accessible numbers table |
| Vertical progress | x-ui.progress-ring, source status counts | Bank3/8, AR1/5, AP1/5; links to existing destinations; not workflow approval |
| Weekly Budget | Compact card + details table | Week selection; total AR+AP budget/actual/absorption/remainder; future values unavailable |
| Closing Readiness | Disabled checklist, unknown progress | Six verification categories; no fake ready80% or approved checks |
| Alerts | Four source-backed examples | Unmatched/review links filter existing Bank; null actual and draft funding remain information |
| Recent Activity | Illustrative timeline | Explicitly not live activity/auth or financial audit; explanation expands |

## User flow / manual

Start from project root with `powershell.exe -NoProfile -ExecutionPolicy Bypass -File ".\START_FAROS_APP.ps1"`; open http://127.0.0.1:8871 and login with an existing account. No default password. To provision the first account in another terminal, `cd faros-app` then `php artisan faros:user:create` (hidden password, minimum12 mixed case/numbers); see foundation manual. MySQL existing auth still required; no migration/setup/seed is needed for this UI change.

1. Check SIMULASI and source/snapshot before reading numbers. Company is fixture context, not an authorization grant. The only available source is local JSON; a disabled select is intentional until backend source state exists.
2. Read four KPI. Bank/AR/AP are illustrative October aggregates; cash is W47 forecast. No comparison percentages are shown because prior-period data is unavailable.
3. Switch chart modes or chart-window selector. Those affect only the chart, not top context/KPIs. Hover/focus points for values; “Lihat angka” opens an accessible table. Null future actual is not plotted as zero or connected as a continuous actual line.
4. Choose budget week. W46 budget2.8b, actual2.4b, absorption85.7%, remainder400m; W47+ actual/absorption/remainder say “Belum tersedia”. Total means AR+AP, not net cash or AP-only spending. Lihat Rinci shows variances: AR actual−budget; AP budget−actual. Low AP may be unpaid obligations, not performance success.
5. Closing is unknown, with disabled checks; fixture matched/settled statuses do not verify cutoff, approvals, journals or closing. Draft Holding500m is excluded from forecast.
6. Click linked Bank alerts/progress to inspect the preserved Bank preview. Return Dashboard without full reload. Statements and other modules remain foundation shells; UI-02 has not begun.
7. The header chart button collapses desktop navigation or opens mobile navigation. Escape/scrim closes mobile drawer. Bell explains simulation, profile shows actual account and existing logout, reference link opens provenance information. Refresh reloads fixture only, never SAP.

## Permission and data requirements

Existing auth+active middleware is unchanged and enforced server-side. The Dashboard presents only isolated synthetic data; there is no company/source permission claim. Production exposure requires later backend permission/query scope and source contracts. No hidden enabled financial actions, no financial POST or new route.

Source remains `resources/data/premium-preview.json`, copied previously from demo/public/app.js and weekly-budget JSON. The adapter and source JSON were not edited. Data contract for future authorized integration: display-ready company/source/environment/period/as_of identity; nullable financial amounts; approved planning baseline versus planned flows; actual completeness/coverage; cutoff verification; source-backed status counts and audit events. Connect only through an authorized backend DTO/service later, retaining the view/component interface. Do not read arbitrary company query parameters or mount all13 companies as dummy live data.

Chart planned ending = existing projected_ending_balance; historical actual ending = beginning_balance + actual_ar − actual_ap + included funding. Rata-rata is mean **budget_net_cash_flow** across W46–W50 = −380m/week, explicitly not average actual. Saldo Kas Actual W46 =8.45b, historical synthetic only, not verified bank cutoff or current live balance. KPI W47 projected8.05b excludes draft funding. Static source counts are not an engine confidence score.

## Loading / empty / error / success

Existing premium GET navigator is retained. A small guarded dynamic import mounts dashboard-v3.js on initial load, refresh and return from Bank. V3 stylesheet sits inside the replaceable shell so old Bank entry also loads the correct Dashboard CSS; every selector is scoped to V3 classes/tokens. New module listeners belong to its root; ResizeObserver disconnects for removed shells and adapts SVG to real chart width.

Pending uses actual GET, aria-busy, skeleton/spinner, disabled refresh and single-flight. Failure keeps prior Dashboard and shows safe retry; success appears after successful response and says no SAP sync. Module-load failure shows retry too. Missing fixture/env gate keeps original empty fallback; future actual uses unavailable text. Hidden detail panels, null budget progress and disabled closing are intentional states. Original login/logout pending prevention remains unchanged.

## Data relations / audit / migration

```mermaid
flowchart LR
    F[Unchanged synthetic JSON] --> A[Existing local or testing adapter]
    A --> D[Existing dashboard route and view]
    D --> C[V3 Blade components and scoped assets]
    C --> B[Browser chart and display controls]
    U[Existing auth and active guard] --> D
    P[Production or missing fixture] --> E[Original empty dashboard fallback]
```

No table/column/index/FK/schema/ERD change; no DB migration, no finance persistence or sessionStorage introduced by UI-01. Browser display controls are not business audit events. Existing auth audit remains; work audit uses scoped plan, decision/handover, source hashes, screenshot comparison and actual test results. QA user/events are isolated to guarded MySQL test schema and cleaned; no user's local account/server is reset.

## Tests, change log and handover

See [visual comparison and results](ui-01-visual-comparison.md), [impact matrix](v3-design-system-and-matrix.md), and [exact inventory diff](../../evidence/ui-01-v3/2026-11-16/inventory-diff.json). No backend feature completion is claimed. Implementation remains pending user visual approval. **Do not implement UI-02, V3 Bank, backend Phase2 or other modules until explicitly authorized.**

Existing files changed:

- `faros-app/resources/views/workspace/premium/dashboard.blade.php`
- `faros-app/public/js/premium.js` (only Dashboard lifecycle hook)
- `docs/CURRENT_PHASE.md`
- `docs/DECISION_LOG.md`
- `docs/HANDOVER_LOG.md`

New application/QA files:

- `faros-app/resources/views/layouts/dashboard-v3.blade.php`
- `faros-app/resources/views/components/ui/card.blade.php`
- `faros-app/resources/views/components/ui/kpi-card.blade.php`
- `faros-app/resources/views/components/ui/status-badge.blade.php`
- `faros-app/resources/views/components/ui/progress-ring.blade.php`
- `faros-app/resources/views/components/ui/icon.blade.php`
- `faros-app/public/css/dashboard-v3.css`
- `faros-app/public/js/dashboard-v3.js`
- `faros-app/public/images/v3-lighthouse.svg`
- `faros-app/public/images/v3-skyline.svg`
- `faros-app/tests/Feature/DashboardV3Test.php`
- `scripts/ui01-v3-browser-check.py`

New documentation: six files under docs/ui (README, preserved MASTER_PROMPT_V3, pre-code PLAN, design-system/matrix, this manual/mapping, visual comparison), and scoped evidence under docs/evidence/ui-01-v3/2026-11-16. Existing PremiumUiTest/FoundationTest and all old evidence remain untouched. Five existing source/docs files changed, eighteen added, none removed (evidence tracked separately).

Rollback: restore Dashboard view, premium.js and three existing docs from scoped backups in evidence/session.json; PremiumUiTest backup is precautionary and file remains unchanged. Remove only new V3-owned files after verifying absolute paths. Keep all original views/Bank/assets/fixtures and past evidence. No database/SAP rollback. For resumption, read docs/ui/README.md, latest CURRENT_PHASE and handover, then inspect current source rather than rerunning prior phase setup.
