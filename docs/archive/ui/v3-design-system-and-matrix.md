> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# V3 — layout audit, design system and implementation matrix

## Evidence and phase gate

The user's attached Master Prompt V3 authorizes audit and UI-01 on the existing Dashboard, with no UI-02 before approval. All eight numbered PNGs in docs/ui-reference exist, were opened visually and are 1672×941. Dimensions/hashes are recorded in evidence/session.json. They supersede the two previous premium images **for this authorized UI iteration**. Architectural 08/09 weekly-budget images and JSON were also reviewed; financial null/cutoff/funding rules override illustrative amounts/statuses in mockups.

No .git metadata at root and no git executable on PATH; no git diff/commit claim. Pre-change source inventory and scoped backups provide session-level audit only. Five actual foundation migrations inspected; no migration/reset/seed command executed. All source ownership was declared before application edits.

## Existing system audit

| Area | Actual state | Decision |
|---|---|---|
| Framework | Laravel 13.42.0, Blade, plain CSS/JS, no Tailwind/SPA/node build | Retain stack and dependency lock |
| Routes/controller | auth+active; GET /dashboard and /workspace/{module}; allowlisted module/tab; existing WorkspaceController dispatch | No route/controller/backend changes |
| Authentication | Existing login/logout, CSRF, active-user guard, hidden CLI account provisioning, auth-event subset | Preserve; profile menu uses existing logout form |
| Granular roles/company/source | Not implemented; companies foundation table is not an authorized data API | No production company/source selection or financial rights; disabled fixture context |
| Foundation layout | layouts/app.blade.php, faros.css/js; login and Statements/AR/AP/WC/SAP/Admin shells | Byte-identical; do not apply V3 global changes to unauthorized screens |
| Previous premium | layouts/premium.blade.php, premium.css/js; Bank allocation simulation and Dashboard | Preserve Bank markup/CSS; add only Dashboard-gated module lifecycle in premium.js |
| Dashboard | Existing premium/dashboard view, five KPI and three-column middle | Rework same view; new dashboard-only layout and CSS/module |
| Data | Existing PremiumPreview adapter, local/testing gate, versioned synthetic JSON from demo and weekly fixture | No source/fixture edits; production fallback still original empty view |
| Assets | Inline SVG icons, no provided production logo package/font assets | Code-native icons, lighthouse and city SVG; no screenshot pasted as UI, no remote assets/fonts |
| Business | No financial tables, matching, verified cutoffs, approval or immutable financial audit services | Do not fabricate support or advance backend phases |

Documentation audited: mandatory start/current/logs, all architecture files, master prompt, weekly manual, prior UI redesign guide, actual routes/config/controller/adapter, three layout variants, all module views/login, CSS/JS and existing tests/helpers. This is not a claim that proposed phase documents or scenario catalogs are implemented services.

## Shared design system contract

V3 tokens live on `.v3-dashboard`, preserving canonical mint/forest direction while matching the latest PNG. They are a reusable contract, not a global rollout to other modules.

| Token | Value | Meaning |
|---|---|---|
| --v3-primary / hover | #078647 / #056b39 | Actions and focus |
| --v3-sidebar | #064b37 | Forest sidebar family; actual gradient #003d2e → #00513b |
| --v3-bg / soft / surface | #eef9f2 / #ddf5e7 / #ffffff | Mint workspace / selected fill / cards |
| --v3-text / muted / border | #153a2a / #638276 / #cde8d8 | Text hierarchy / supporting copy / lines |
| --v3-success | #16834b | Semantics, never proof of verified state |
| --v3-warning / danger | #a86c0c / #c43842 | Darker readable amber/red than prompt baseline |
| Radius / shadow | 16px / 0 3px 7px #125c3220 | Soft cards; pills and icon tiles use related radii |

System font Segoe UI/Arial; h1 28px, card heading18px, KPI values23px, body13–15px, secondary11px, disclosure9–10px. Smaller viewports adjust composition; SVG chart viewBox follows actual CSS width so labels do not shrink as a bitmap. Desktop reference grid: sidebar268, topbar56, header94, KPI106, gap12–14, middle288, bottom358. Below1251px, KPI becomes two columns, progress/chart stack; below1001px lower panels stack; mobile sidebar is offcanvas with inert hidden links, scrim/Escape and focus return. At1600/1440×900 a small vertical scroll is allowed rather than shrinking text to fit.

Implemented reusable pieces: `x-ui.card`, `x-ui.kpi-card`, `x-ui.status-badge`, `x-ui.progress-ring`, `x-ui.icon`; dashboard layout handles Sidebar/Topbar/PageHeader; existing helpers handle real pending/error/retry. Filter/DataTable/Pagination/Allocation/Confirmation components for future screens are **planned only**, not unused scaffolding added in UI-01. Extract further shared pieces when the next screen is authorized; do not duplicate financial business logic in components.

## Eight-page implementation matrix

| UI order | Primary image | Existing route / view | Backend dependencies and safe approach | V3 status |
|---|---|---|---|---|
| UI-01 Dashboard | 01-dashboard-premium.png | /dashboard → workspace/premium/dashboard; production fallback workspace/dashboard | Existing local fixture; future authorized KPI/source/period DTO | Accepted by user; appearance preserved |
| UI-02 Rekening Koran | 03-bank-statement-ocr-premium.png | /workspace/statements → workspace/premium/statements; original module production fallback | Intake/email/OCR Phases04–05 absent; private local fixture with disabled business actions | Accepted by latest user; appearance preserved |
| UI-03 Bank | 02-bank-reconciliation-premium.png | /workspace/bank → workspace/premium/bank | Matching/evidence/SoD Phase06 absent; browser-only local scenario, no business actions | Accepted by latest user; appearance preserved |
| UI-04 AR | 04-ar-reconciliation-premium.png | /workspace/ar → workspace/premium/ar | AR as-of settlement Phase07 absent; isolated fixture/date metadata and browser-only scenario | Accepted by latest user continuation |
| UI-05 AP | 05-ap-reconciliation-premium.png | /workspace/ap → workspace/premium/ap | AP settlement/intercompany Phase08 absent; isolated synthetic metadata/browser scenario | Accepted by latest user continuation |
| UI-06 Working Capital | 06-working-capital-premium.png | /workspace/working-capital → workspace/premium/working-capital | Phase09 budget/evidence/approval absent; isolated source fixture and browser budget scenario | V3 implemented; visual approval pending |
| UI-07 SAP | 07-sap-sync-premium.png | /workspace/sap → workspace/module | Phase03 registry/allowlist/read-only adapter absent; never simulate Connected/live sync | Gated; no changes |
| UI-08 Otorisasi & Audit | 08-authorization-premium.png | /workspace/administration → workspace/module | Phase02 backend permissions/company scope/SoD/full audit absent; visual matrix is not enforcement | Gated; no changes |

Image numbering differs from UI execution order: **UI-02 is Statements, not Bank.** UI implementation does not authorize matching/intake/RBAC services or financial migrations. Phase2 backend work must remain separate and explicitly assigned; source/query permissions precede any production data exposure.

## File impact and safe sequence

Actual impact: existing Dashboard view plus Dashboard-only mount hook in premium.js; new Dashboard layout/components/scoped CSS/JS/SVG/tests/helper; docs/ui and three current/decision/handover docs. No controller/adapter/route/config/source fixture, old shared layout/CSS/auth/model/migration, Bank view or business service changes. Exact hash diff is in evidence/inventory-diff.json.

Sequence: audit/reference inventory → scoped backups/plan → before screenshot → UI-01 implementation → same-viewport first comparison → observed geometry/ampersand/mobile/chart fixes → regression/browser verification → comparison/manual/handover → stop for UI-01 approval. Later agents should read this matrix and UI-01 report, inspect actual hashes/state and continue only the newly authorized item; do not rebuild Phase1 or reinterpret screenshot placeholders as completed backend.

## Latest authorized continuation — UI-02

User accepted UI-01 and authorized the next UI item. Shared V3 layout now parameterizes Statements nav/context/module/assets; Dashboard view/CSS/JS remain unchanged and screenshot-preserved. New StatementPreview is isolated presentation input, not a mail/OCR/approval service. Private synthetic resources in local/testing HTML, no public dummy files/security exception/business route. Six existing tab keys retained. Detailed current impact/manual and source provenance in UI_02_STATEMENTS.md; current reference comparison in UI_02_VISUAL_COMPARISON.md. UI-02 delivered with52/492 PHPUnit and63 browser passes; stop before UI-03 for user review. Earlier audit statements above describe the UI-01 baseline and should not be interpreted as rollback instructions for accepted UI-02 work.


## Latest authorized continuation — UI-03

User accepted UI-02 and authorized Bank only. Existing Bank view now uses the shared V3 shell with its own CSS/module and original local/testing PremiumPreview input. No new route, controller wiring, adapter, source fixture, authentication or business backend. Canonical Transfer contains two subtypes; Laporan retained. Local draft/save remains browser scenario only, review/issue/evidence/import disabled. Approved Dashboard/Statements fresh desktop PNG hashes equal. Current manual/impact/data contracts: UI_03_BANK.md; visual comparison: UI_03_VISUAL_COMPARISON.md.57 tests/612 assertions and62 browser checks PASS. Stop for UI-03 visual approval before UI-04 AR. Earlier impact/sequence sections describe historical delivery baselines.


## Latest authorized continuation — UI-04

User accepted UI-03 and authorized AR/image04 only. Existing AR route uses new isolated ArPreview/private date metadata, minimal controller dispatch, shared V3 shell AR branch and own CSS/module. Five canonical tabs retained. Original source invoice/payment amounts/statuses unchanged; Settled32m is explicit conflict, actual unapplied/GL/credit/evidence unavailable. Synthetic aging/cutoff and integer allocation are browser scenarios, not business Phase7 or authorization services. Approved Dashboard/Statements/Bank source assets unchanged and fresh desktop PNG SHA-256 equal. Current manual/data/permission/mapping/impact: UI_04_AR.md; screenshots/reference comparison: UI_04_VISUAL_COMPARISON.md.64 tests/816 assertions,75 browser checks PASS. Stop for UI-04 visual review before UI-05 AP. Earlier continuation/impact sections describe historical baselines.


## Latest authorized continuation — UI-05

User accepts UI-04 and authorizes AP/image05 only. Minimal existing AP route presentation dispatch to ApPreview/private synthetic dates and AP-only view/insight/CSS/module. Four KPI/five canonical tabs/three columns, outgoing120m multi-allocation, due-soon2 bills85m, explicit unknown discounts/duplicates/holding clearing. Original source163m/conflict25m preserved, scenario never Paid. Shell derives module from route to avoid Dashboard loop-variable collision; accepted four-page sources and fresh desktop PNG hashes preserved. No business/schema/workflow/auth/SAP changes. Manual/mapping/permissions: UI_05_AP.md; visual report: UI_05_VISUAL_COMPARISON.md.71 tests/1043 assertions and80 browser checks PASS. Stop before UI-06 and business Phase2/8. Earlier continuation paragraphs are historical.


## Latest authorized continuation — UI-06

User accepts UI-05 and authorizes WC/image06 only. Existing authenticated/nine-tab GET uses WorkingCapitalPreview/private copy of original demo accounts/plans, unchanged PremiumPreview weeks/funding, minimal presentation dispatch/shared shell/mount and isolated WC assets. Image06 composition plus08/09 mint/budget hierarchy; source amounts/nulls/statuses preserved. Browser budget scenario separate from baseline/plans/actual/forecast; Approved/Review locked. W47+ actual null, coverage1/5=20%, provisional opt-in/missing/group unknown, Draft500m excluded; no invented13-company/FX/reserve/evidence. Three existing presentation tests adapted only for newly authorized asset/content expectations, including extra production fallback assertions; business/auth/schema negatives retained. Five accepted page assets and fresh desktop PNG hashes preserved.79 tests/1406 assertions and98 browser checks PASS,25 screenshots. Manual/contracts: UI_06_WORKING_CAPITAL.md; comparison: UI_06_VISUAL_COMPARISON.md. Stop for review before UI-07 and business Phase2/9. Earlier baseline/continuation sections are historical.
