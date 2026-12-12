> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# UI-01 V3 — scope before implementation

Authorization: user requests Master Prompt FAROS Premium UI V3, audit then **UI-01 Dashboard only**, on the existing route/view. Phase 1 declared completed; no Phase 2/backend authorization. Stop for visual approval before UI-02 (Rekening Koran). Read all eight V3 PNGs; primary target `docs/ui-reference/01-dashboard-premium.png` (1672 × 941).

## Audit and scope

Existing stack: Laravel 13, Blade, plain local CSS/JS, authenticated active-user GET dashboard, PremiumPreview local/testing gate and synthetic JSON. No frontend framework replacement/build required. Existing Bank premium screen and six foundation module screens remain untouched. Granular RBAC/company/source backend and financial engines do not exist. No migration, seed, model, query, service, auth, route or SAP changes.

Existing dashboard has five KPI, a three-column middle row and large budget table; target has four KPI, two-column chart/progress, then three-column budget+closing/alerts/activity. Current shell has 230px sidebar and extra disclosure row; target sidebar 268px and 56px topbar. Reuse fixture, icon conventions, pending/navigation helper, routes and auth. Draw decorative SVG as code; do not use screenshot as page background.

## Ownership / file impact

Existing: `faros-app/resources/views/workspace/premium/dashboard.blade.php`; minimal dashboard-only lifecycle hook in `faros-app/public/js/premium.js`; update presentation assertions in `faros-app/tests/Feature/PremiumUiTest.php` only if needed; three status/decision/handover docs. New: `layouts/dashboard-v3.blade.php`, reusable Blade `components/ui/*` needed by this page, `public/css/dashboard-v3.css`, `public/js/dashboard-v3.js`, SVG decoration assets, `tests/Feature/DashboardV3Test.php`, `scripts/ui01-v3-browser-check.py`, `docs/ui/*` and new evidence folder. The dashboard remains the existing view and controller. The previous premium layout/CSS, Bank view, fixture, adapters, controller, existing negative tests, source refs and previous evidence remain byte-identical.

## Acceptance

1. Match reference geometry at 1672×941: sidebar268, topbar56, header94, KPI106, chart/progress288, lower row358, 12px gaps; inspect screenshots and correct observed differences. Also test 1440×900,1600×900,1024×900,390×844 without body overflow.
2. Four KPI; chart actual vs forecast/AR/AP modes; current cash and weekly average; three vertical progress rings; compact weekly budget, closing checklist, alerts and activity timeline. Preserve future null actual, existing fixture values, no invented historic deltas/tolerances/verified cutoff/approval or live SAP status.
3. Company/source/period reflect actual available state: fixture company from JSON, isolated local source, snapshot date; selectors with unavailable backend remain disabled with explanation. No real source selection or permission claim. Sidebar collapse/expand and keyboard-accessible notices/profile/details; only existing destinations.
4. Dashboard/Bank partial navigation, refresh pending/skeleton/error/retry/single-flight and logout keep working. V3 assets/behavior scoped to Dashboard; no Bank redesign. No optimistic approval or finance persistence.
5. Feature regression + targeted browser tests, before/first/final screenshots, same-viewport comparison and geometry evidence. Preserve failed checks, never claim 100% pixel match. Audit source hashes, secrets, protected files and cleanup.

## Rollback / data relations

Pre-change SHA-256 inventory and six scoped backups recorded in `docs/evidence/ui-01-v3/2026-11-16/session.json`. Restore only owned existing files from those copies and remove only owned new files after absolute-path verification. No reset, migration deletion or DB rollback. ERD/data dictionary unchanged: fixture → existing adapter → existing dashboard view/components → browser display. Synthetic QA user/events live only in guarded test schema and are cleaned after QA; user servers/services remain running.

## Handover deliverables

Write global design-system audit, eight-page implementation matrix and dependency-safe sequence, UI-01 reference/component/route mapping, user flow/manual, permissions/data/state contracts, before/after comparison, tests, changed-file list, audit and rollback. Update CURRENT_PHASE/DECISION_LOG/HANDOVER_LOG with UI-01 review gate, preserving historical results and business phase status. Other agents should resume from docs/ui/README.md and must not restart foundation or implement UI-02 without explicit approval.
