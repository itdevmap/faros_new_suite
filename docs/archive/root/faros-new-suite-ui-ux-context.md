> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS New Suite — UI/UX Context dan Panduan Pengembangan

> **Cakupan.** Analisis statis aplikasi utama pada faros-app dan file desain yang relevan. Branch main, commit d72d9cdf805c769b8ebcb15568c91a6b531eb039. Tidak menjalankan aplikasi, browser, test, migration, seeder, SAP, Gmail atau operasi yang mengubah data. CSS declaration ditelusuri secara statis; computed style dan tampilan runtime tidak diverifikasi. Semua path source relatif terhadap root faros_new_suite. File FAROS_NEW_SUITE_CONTEXT.md dari analisis sebelumnya dipertahankan dan menjadi konteks domain tambahan.

## 01. Executive Summary

**Pembaruan 9 Desember 2026.** Sidebar V3 kini menempatkan satu entri Master Data dengan ikon database setelah Otorisasi & Audit dan sebelum Gambar Referensi. Tab pada header workspace adalah Bank, Rekening Bank, dan Kartu Kredit. Dokumen Bank mempertahankan enam tab rekening koran dan menampilkan Dokumen Kartu Kredit kepada pengguna yang berhak. Gambar desktop dan perubahan UI terdaftar di [dokumen implementasi](faros-master-data-credit-card-implementation.md). Inventaris statis di bawah menggambarkan baseline sebelumnya.

FAROS menggunakan Blade server-rendered dengan tiga generasi shell UI: shell awal layouts/app, shell simulasi layouts/premium, dan shell dashboard V3 layouts/dashboard-v3. Yang terakhir membentuk shell bersama untuk banyak layar V3/operasional: sidebar, global source selector, disclosure sumber/data, main content dan toolbar. WorkspaceController memilih preview atau alur operasional bergantung mode, environment, module dan feature flags. Maka satu file atau screenshot desain tidak cukup untuk mengidentifikasi perilaku aktif.

Bahasa visualnya hijau/mint untuk finance: sidebar hijau gelap, permukaan terang, border hijau lembut, panel/card radius sekitar 10–16px, tabel padat, badge status, KPI, SVG lokal dan angka keuangan tabular. Sistem token belum terpusat penuh. Terdapat 31 CSS custom properties lintas root/core, premium, V3 dan module-specific; literal warna dan spacing tetap tersebar.

Inventaris: 141 Blade views, 29 CSS, 29 JavaScript, 10 Blade components eksplisit, 31 custom properties, 112 web route actions (31 GET dan 81 POST), tujuh module route targets. Ada tujuh keluarga halaman HTML langsung dan banyak tab/query/detail states; jumlah halaman unik tidak identik dengan route count. Tidak ada screenshot runtime aktual diambil.

Pola yang perlu dipertahankan: layouts/dashboard-v3 pada layar V3, global source picker, toolbar, x-ui components, permission di server, disclosure preview/operasional, dan null/unknown yang berbeda dari nol. UI fixture AR/AP dapat menyimpan skenario hanya pada sessionStorage dan secara eksplisit bukan settlement/persisted finance record.

## 02. Repository & Frontend State

| Item | Temuan |
|---|---|
| App utama | faros-app; PHP Laravel, Blade, CSS dan vanilla JS. composer.json mensyaratkan PHP ^8.3 dan Laravel ^13.0. Tidak ditemukan package.json/Vite pada app utama. |
| Git | main, commit d72d9cdf805c769b8ebcb15568c91a6b531eb039. |
| Existing working tree | Sebelum tugas ini terdapat deliverable untracked FAROS_NEW_SUITE_CONTEXT.md. File tersebut tidak boleh dihapus/ditimpa. |
| UI inventory | 141 Blade files, 29 CSS, 29 JS. |
| Docs | docs/ui, docs/ui-reference, docs/UI_* berisi design briefs, mockups, screenshots/comparisons dan historis delivery. Mockup bukan bukti runtime. |
| Status discrepancy | config/faros.php phase=1 dan layouts/app memiliki label Tahap 1/SAP belum terhubung. WorkspaceController dan fase dokumen menunjukkan source lebih maju; teks shell awal bukan indikator status sistem saat ini. |

## 03. Frontend Architecture

Alur render aktual:

    web.php -> WorkspaceController -> validasi module/tab/mode
       -> preview/page builder (fixture) ATAU module controller (operational)
       -> Blade content + layout + partial/components
       -> base CSS dan CSS modul bersyarat
       -> deferred global JS + page/module JS
       -> browser DOM enhancement

WorkspaceController::dashboard membedakan preview, operational dan production. show memvalidasi module/tab dan mode, mengganti tab/alias AR/AP berdasar feature flags, lalu memilih controller operasional atau presentation fixture. Referensi: faros-app/app/Http/Controllers/WorkspaceController.php:18-112. Module list dan tabs ada pada faros-app/config/faros.php:3-15. Route dinamis ada di faros-app/routes/web.php:21-154.

Shell awal layouts/app digunakan login dan memiliki shell statis ringkas. layouts/premium berfokus pada fixture/simulasi. layouts/dashboard-v3 menjadi shell yang membedakan finance/operations/control/SAP, memuat global source picker dan disclosure, dan menyusun CSS berdasar flags. Referensi: resources/views/layouts/app.blade.php:1-40, layouts/premium.blade.php:1-36, layouts/dashboard-v3.blade.php:1-70.

CSS loading:

- app layout: faros.css.
- premium layout: faros.css, premium.css.
- dashboard-v3: faros.css, premium.css, dashboard-v3.css, lalu CSS modul kondisional (statements-v3, bank-v3, ar-v3, ap-v3, wc-v3, control-v3, sap-v3, wc-operations, operations-v3, management-reports, workspace-parity, premium-dashboard, canonical-pages, reconciliation-v2).
- Sejumlah view/partial menambahkan CSS spesifik pada markup sendiri. Efektifnya cascade dan urutan bergantung pada layout+partial yang benar-benar dirender.
- Cache busting filemtime hanya pada beberapa asset, tidak konsisten universal.

JS umum memakai defer: faros.js dan premium.js. Modul tertentu diload lewat penanda data/layout atau markup view. Progressive enhancement: HTML form/link tetap dari Blade, JS bind pada data-* selectors; tidak ditemukan SPA/state framework. SVG icon lokal, bukan icon font/external library. Browser compatibility belum memiliki matrix; source memakai dialog.showModal, inert, matchMedia, :has(), 100dvh, AbortController, fetch dan queueMicrotask.

## 04. Global Design System

Tampilan menggunakan tiga kelompok token dan banyak literal warna. Tidak ada utility framework atau satu token manifest yang mengatur seluruh halaman. Root token ditemukan pada public/css/faros.css:1, premium pada public/css/premium.css:2, V3/local token pada CSS modul seperti dashboard-v3.css, ar-v3.css, ap-v3.css dan cash-consolidation.css.

## 05. Color Tokens

| Token | Nilai source | Usage | Evidence |
|---|---|---|---|
| --color-bg | #f1faf4 | Background core | public/css/faros.css:1 |
| --color-surface | #ffffff | Surface core | faros.css:1 |
| --color-sidebar | #164b3b | Sidebar awal | faros.css:1 |
| --color-primary | #158454 | Primary action/focus | faros.css:1 |
| --color-primary-soft | #e8f7ef | Surface lembut | faros.css:1 |
| --color-border | #d5e9df | Border utama | faros.css:1 |
| --color-text / --color-muted | #17372d / #5d776c | Teks utama/sekunder | faros.css:1 |
| --color-success / warning / error | #12814e / #a36a17 / #c54652 | Status | faros.css:1 |
| --v3-bg / surface | #eef9f2 / #fff | Background/panel V3 | dashboard-v3.css:1 |
| --v3-sidebar / primary / primary-hover | #064b37 / #078647 / #056b39 | Shell/action V3 | dashboard-v3.css:1 |
| --v3-border / soft | #cde8d8 / #ddf5e7 | Divider/soft fill | dashboard-v3.css:1 |
| --v3-text / muted | #153a2a / #638276 | Copy V3 | dashboard-v3.css:1 |
| --v3-success / warning / danger | #16834b / #a86c0c / #c43842 | Status V3 | dashboard-v3.css:1 |
| --premium-radius / shadow | 15px / 0 3px 12px #134b3020 | Preview shell | premium.css:2 |
| --radius / --v3-radius | 14px / 16px | Core/V3 shape | faros.css:1, dashboard-v3.css:1 |
| --ar-green / --ar-line | #008438 / #c8e9d9 | AR/AP enhanced style | ar-v3.css:1, ap-v3.css:1 |

Selain token, warna literal muncul di hampir semua stylesheet: variasi hijau, mint, amber, merah, biru link dan neutral. Tabel ini adalah declaration inventory, bukan computed style hasil browser.

## 06. Typography System

| Peran | Source value |
|---|---|
| Core base | Segoe UI, Arial, sans-serif; 14px/1.6, faros.css:1 |
| Premium base | Segoe UI, Arial, sans-serif; 13px, premium.css:2 |
| Core H1 | 32px, weight 650, line height 1.2, letter spacing -1px |
| Core H2 | 20px, letter spacing -0.35px |
| V3 heading | Umumnya sekitar 24–27px; mobile sekitar 24px |
| Table/body dense | Bervariasi; beberapa modul memakai 9–13px |
| Financial value | Umumnya bold/semibold, kanan, font-variant-numeric: tabular-nums |

Tidak ditemukan webfont. Ukuran/weight berubah per module, viewport dan komponen; tidak ada typography scale resmi. Beberapa label/tabel sangat kecil. Source: faros.css:1, premium.css:2, dashboard-v3.css:17-20, ap-v3.css:1-13.

## 07. Spacing & Sizing System

Tidak ada spacing token universal. Nilai yang terverifikasi: core radius 14px; premium radius 15px; V3 radius 16px; sidebar core 244px, premium 230px; V3 sidebar berbeda menurut breakpoint (desktop, 218px pada max 1000px, off-canvas 268px pada max 760px). Topbar V3 mobile min-height sekitar 56px; V3 page header mobile 106px. Card/panel gap dan padding sering 8–16px, tetapi modul-specific overrides banyak.

CSS mengandung 33 nilai width breakpoint unik (430–1750px), dengan breakpoint yang umum 760, 1000, 1100/1150/1200/1250/1259, 1430/1450/1599/1680/1700/1750px. Artinya responsive behavior dituning per screen family; tidak ada satu grid scale tunggal. Dialog sizing, button/input height dan max content width tidak seragam global.

## 08. Global Application Layout

Wireframe V3:

    [sidebar: FAROS + nav] | [topbar: company/source/environment/user]
                           | [source/data disclosure]
                           | [module heading + actions]
                           | [module tabs]
                           | [filters / KPIs / table / evidence panels]
                           | [global toolbar/status/toast]

layouts/dashboard-v3 menyediakan sidebar fixed/collapsible, mobile scrim, global source picker, disclosure tentang sumber data, main id=main-content, toolbar partial, toast/status dan info panel. Nav visibility tergantung report registry dan allowed tabs administration. Menu aktif berdasar route module; tab aktif memakai query tab dan aria-current.

Komponen global tidak perlu dibangun ulang saat membuat module page. Gunakan layout yang sesuai mode; jangan menyisipkan shell kedua dalam partial. layouts.app memiliki label lingkup statis/Tahap 1 dan bukan otomatis shell terbaru. layouts.premium hardcodes simulasi PMO/sumber sintetis/snapshot contoh; jangan gunakan sebagai shell operasional tanpa mengubah mode/perilaku yang diizinkan.

## 09. Navigation Architecture

    FAROS
    ├─ Dashboard                         /dashboard
    ├─ Rekening Koran                    /workspace/statements?tab=...
    │  └─ Email Inbox, Upload Manual, PDF OCR Review, Spreadsheet Mapping,
    │     Review & Approval, Riwayat
    ├─ Rekonsiliasi Bank                 /workspace/bank?tab=...
    │  └─ Matching, Command Center, Transfer, Selisih & Issue,
    │     Bank-to-GL, Laporan
    ├─ Rekonsiliasi AR                   /workspace/ar?tab=...
    ├─ Rekonsiliasi AP                   /workspace/ap?tab=...
    ├─ Working Capital                   /workspace/working-capital?tab=...
    ├─ Laporan                           /reports
    ├─ Koneksi SAP & Sync                /workspace/sap?tab=...
    └─ Otorisasi & Audit                 /workspace/administration?tab=...

Module/tabs dideklarasikan pada config/faros.php:5-14. V3 nav dirender di layouts/dashboard-v3.blade.php:46-53. Laporan muncul jika report registry mengizinkan; Administration conditional. layouts.premium punya subnav khusus Bank saja. Active state module route; submodule tab query string. Global source/company/environment berada di picker partial dan disimpan/diterapkan melalui backend context session/revision; bukan browser storage. Beberapa filter/query state persisten, beberapa filter POST atau lokal; periksa tiap module.

## 10. Complete UI Component Inventory

| Component | Source | Fungsi/klasifikasi |
|---|---|---|
| x-ui.card | components/ui/card.blade.php | Panel dengan title/icon/action slots; global reusable |
| x-ui.kpi-card | components/ui/kpi-card.blade.php | KPI value/note/badge; global reusable |
| x-ui.operational-kpis | components/ui/operational-kpis.blade.php | Summary operational; reusable |
| x-ui.status-badge | components/ui/status-badge.blade.php | Badge tone/status; reusable |
| x-ui.progress-ring | components/ui/progress-ring.blade.php | Ring progress; reusable |
| x-ui.icon | components/ui/icon.blade.php | SVG icon registry; global |
| x-ui.workspace-tab-icon | components/ui/workspace-tab-icon.blade.php | Icon tab/module |
| x-ui.budget-chart | components/ui/budget-chart.blade.php | Chart budget; data meaning varies |
| x-premium-icon | components/premium-icon.blade.php | Icon legacy/premium shell |
| x-statements-icon | components/statements-icon.blade.php | Icon statement |

Total explicit Blade components: 10. Repeated non-component patterns: page header/symbol, tabs, KPI row, table scroll, status/feedback, filter groups, native dialog, page actions. Mereka memakai CSS families berbeda dan masuk kategori module/page reusable atau duplicated pattern; belum otomatis interchangeable. Periksa atribut/slot component sebelum menambah varian. Contoh: <x-ui.card title="..." icon="..."> dengan x-slot:action di workspace/premium/dashboard.blade.php.

## 11. Complete View Inventory

Statistik: 141 Blade views terdiri dari 10 components, 3 layouts, 8 errors dan 120 auth/workspace/template files. Inventaris berikut mencakup nama seluruh file; berkas pages sering merupakan partial, bukan route sendiri.

| Directory | File names | Status awal |
|---|---|---|
| auth | login | Active GET /login |
| layouts | app, premium, dashboard-v3 | Active/conditional by controller/mode; tidak disamakan |
| components | premium-icon, statements-icon; ui/budget-chart, card, icon, kpi-card, operational-kpis, progress-ring, status-badge, workspace-tab-icon | Component/partial |
| errors | 403, 404, 419, 429, 500, 503, busy, premium | Conditional error states |
| workspace root | context-denied, dashboard, global-source, global-source-picker, module | Root view atau partial; perlu caller check |
| workspace/operations | bank, bank-account-form, dashboard, documents, holding, import-scan-history, parse-progress, report-center, report-closing, report-funding, report-print, reports, statement-review, statements, working-capital | Controller/mode-selected; sebagian detail/progress/print |
| workspace/premium | access-readiness, administration, ap, ap-insights, approval-policy, ar, ar-insights, bank, company-access-form, control-audit-table, control-workflow, dashboard, permission-matrix, role-metadata, sap, sap-credential-fields, statements, statements-workspace, wc-insights, working-capital | Synthetic/preview and component mix; verify mode before using |
| workspace/pages — AR | ar-activity, ar-detail, ar-detail-actions, ar-detail-facts, ar-exceptions, ar-invoice-table, ar-pagination, ar-portfolio-basis, ar-portfolio-summary, ar-receipt-checklist, ar-source-coverage, ar-source-links, ar-workspace | Operational controller views/partials, feature conditional |
| workspace/pages — AP | ap-activity, ap-detail, ap-detail-actions, ap-detail-facts, ap-exceptions, ap-invoice-table, ap-pagination, ap-portfolio-basis, ap-portfolio-summary, ap-source-coverage, ap-source-links, ap-workspace | Operational controller views/partials |
| workspace/pages — Bank | bank, bank-balance-overview, bank-command-center, bank-filters, bank-gl-analysis, bank-gl-opening, bank-gl-pagination, bank-master, bank-matching-v2, bank-monitoring-kpis, bank-score-breakdown, bank-summary, bank-workbench, bank-workbench-allocation | Page/partial mix; V2 conditional |
| workspace/pages — other | cash-consolidation, dashboard, dashboard-document-portfolio, document-filters, document-payment, documents, import-inventory, management-report, report-center, sap, sap-source-picker, statement-inbox, statements, toolbar, working-capital, weekly-workspace | Page/partial mix |
| workspace/pages/weekly | actual, comments, cutoff, editor, forecast, funding, funding-positions, invoices, overview, print, query-fields, reports, waterfall, workflow | WC subview/print/workflow partials |
| workspace/pages/v2 | batch, batch-form, blocked, case-review, header, rules, runs, source-fields, trend | Conditional V2 screens/partials |

Jumlah routable pages tidak dapat dihitung sebagai jumlah view: /workspace/{module} dan tab query yang sama memilih beberapa view berdasarkan mode, production, feature flags dan controller. Tujuh keluarga module target, ditambah dashboard/login/context/report/management/detail/export. Jumlah unique HTML route states tidak diverifikasi. Exact active/legacy/fallback/orphan candidate counts tidak ditetapkan tanpa tracing runtime; file di atas dibedakan dari komponen dan partial sejauh source static menunjukkan.

## 12. Page Pattern Classification

| Pattern (10) | Struktur | Reference |
|---|---|---|
| Dashboard | Header/scope, KPI, chart/progress, alert/activity/drilldown | workspace/premium/dashboard, operations/dashboard |
| Workspace/list | Header/tab, filter, summary, list, pagination, details | pages/ar-workspace, pages/bank-workbench |
| Reconciliation | Candidate/list + evidence/detail + allocation/insight | pages/bank-workbench-allocation, AR/AP workspace |
| Intake/upload | Inbox/import list, upload, scan/parse status | operations/statements |
| Document review | Header/rows/validation/correction/review | operations/statement-review |
| Admin/config | Users/roles/company/access/policy | premium/administration/control partials |
| SAP connection | Source config, credentials/TLS/status/sync | premium/sap, pages/sap |
| Report center | Report type, scope filters, result, export | operations/report-center, pages/report-center |
| Weekly planning | Period/cutoff, planning tabs, tables, approvals | pages/weekly-workspace and pages/weekly |
| Detail/exception | Facts/activity/evidence/actions | pages/ar-detail*, pages/ap-detail*, exceptions |

Template conceptual, bukan klaim satu Blade template generik. Pilih reference sesuai mode (fixture vs operational).

## 13. Table & Financial Data Presentation

UI memakai semantic HTML table untuk reports/documents dan CSS grid/flex rows untuk compact matching workspaces. Pattern umum: header hijau pucat, border tipis, wrapper overflow, angka rata kanan, key/reference di kiri, date/status sebagai secondary line, badge warna. Density sangat beragam; beberapa AP cells 9–11px.

- Banyak angka memakai font-variant-numeric: tabular-nums dan align kanan.
- Null/unknown ditampilkan sebagai “Belum tersedia”, “Belum diverifikasi”, “—” atau reason. Zero adalah angka valid; jangan ubah unknown menjadi Rp 0.
- Negatif/debit/credit bergantung makna modul; jangan menambah warna merah generik tanpa aturan.
- Long IDs/description memakai wrapping, small text, truncation atau horizontal scroll; tidak universal.
- Pagination server side ada pada sebagian layar; preview filter/pagination bisa berada di browser.
- Status badge berbeda antar .v3-badge, x-ui.status-badge, .ap-age dan legacy classes.

AR/AP memiliki pola parallel namun tidak identik; Bank menambahkan score/reason/economic candidate; SAP source view dan Report punya detail scoping tersendiri. Tidak ada table component atau formatter yang dipakai universal. Referensi: public/css/ap-v3.css:1-13, ar-v3.css, bank-v3.css, canonical-pages.css; components/ui/status-badge.blade.php; pages/ar-invoice-table, ap-invoice-table, bank-workbench-allocation.

## 14. Interaction Patterns

1. Nav/tab: link route module + query tab; preview shell dapat intercept navigasi.
2. Global context: form apply company/source/environment, request lock dan refresh; backend session authoritative.
3. Preview search/filter: client-side, sering debounce; bukan selalu query server.
4. Dashboard chart/tables: mode/week toggle, expand details.
5. Allocation: checkbox/input recalculate; preview AR/AP save ke sessionStorage only.
6. Async lookup: fetch/AbortController/stale request guard, misalnya bank-gl.js.
7. Job polling: JSON status endpoint, interval bounded (bank-gl-opening.js; AR/bank summary).
8. Upload/scan/parse: POST, redirected/status/progress page; retry route.
9. Review/approve: server POST, permission/version checks; redirect/status.
10. Modal: native dialog on bank allocation; other bespoke detail/expander patterns.
11. Export: GET/download stream, report/working capital.
12. Busy/session recovery: inline status and safe GET recovery; no automatic write replay shown.

Files: public/js/premium.js, v3-shell.js, global-source.js, statements-v3.js, bank-multiple-allocation.js, bank-gl.js, bank-gl-opening.js, ar-v3.js, ap-v3.js, session-recovery.js. Browser/runtime behavior not tested in this analysis.

## 15. Forms, Modals & CRUD Patterns

Forms use native controls, Blade labels, CSRF and controller/service validation. No universal CRUD modal/form field library. Required indication, error placement, submit/cancel, confirmation, unsaved-change warning and focus handling vary. Most master/config actions are route-backed; account setup uses operations/bank-account-form; SAP credentials use premium/sap-credential-fields; company/role/user screens use administration partials. Statement review has correction and maker/reviewer/approval controls. Bank allocation has the strongest native dialog pattern with fetch/loading/abort/focus restore in bank-multiple-allocation.js.

Reference patterns:

1. Simple account master: operations/bank-account-form.
2. SAP configuration: premium/sap-credential-fields + SapController.
3. User/role/company: premium/company-access-form, role-metadata, permission-matrix.
4. Document review: operations/statement-review.
5. Async allocation modal: pages/bank-workbench-allocation + bank-multiple-allocation.js.
6. Confirmation: page-specific; no global dialog component found.

Backend authorization is authoritative; conditional form/button rendering is only presentation. Accessibility and focus behavior need per-page verification.

## 16. Dashboard & KPI Design

V3 dashboard hierarchy: title/scope -> KPI row -> cash chart + Bank/AR/AP progress -> budget/closing -> alerts/activity. Dashboard cards and progress links drill into module routes. Chart can reveal underlying table. Operational dashboard is separate from preview dashboard; source/cutoff completeness is operational. Sample dashboard includes explicit fixture/incomplete labels and a visual closing checklist whose disabled controls do not constitute a close workflow.

KPI presentation uses x-ui.kpi-card, .v3-kpi and module-specific styles. Source/formulas belong to Support/dashboard services and are not redefined here. Unknown/actual freshness must remain explicit. Source: WorkspaceController.php:18-41; Support/DashboardPage.php; OperationalDashboard.php; views/workspace/premium/dashboard.blade.php; operations/dashboard.blade.php; public/js/dashboard-v3.js, dashboard-page.js, operational-dashboard.js.

## 17. Document Intake & Review UI

Module tabs: Email Inbox, Upload Manual, PDF OCR Review, Spreadsheet Mapping, Review & Approval, Riwayat (config/faros.php). Operational statement view includes mailbox/inbox, upload, imports, scan status, parsing/PDF preview, row inventory, correction and review actions. Separate progress/history views exist under operations. JS includes statements-v3.js and operations-v3.js. Intake/scan/parse/financial approval are distinct states.

Reusable for future docs: private upload/import card, provenance/status, scan and parse progress, extracted header/rows, validation reason, review actions/history. Not found: credit-card statement, issuer/card master, card account selector or card reconciliation module. Existing bank account/GL setup is not a generic bank/card master. Reuse is visual/process-pattern only; new document type needs its own source identity, permission and backend contract.

## 18. Responsive Design

Dashboard V3 collapses sidebar under 760px with off-canvas + scrim; reduces sidebar at 1000px; dashboard/module columns reorganize around 1250/1000/760px. AP uses 1250px and 1599px tuning; other modules have unique 430–900px breakpoints. Tables generally scroll horizontally; cards stack, filters wrap, and some badges hide at narrower widths. This is based on source CSS, not actual viewport rendering.

Requested viewport sizes 1920x1080, 1440x900, 1366x768, 768x1024, 390x844 were not tested. Some source uses :has(), 100dvh and modern DOM APIs; supported browser versions are not documented. Evidence: public/css/dashboard-v3.css:17-33 and module CSS families.

## 19. Accessibility

Positive source evidence: lang=id, viewport, skip link, main tabindex=-1, focus-visible outline 3px, visually-hidden helper, aria-current/label/expanded/controls/pressed/busy/live, role=status/alert, table captions, alt/aria-hidden on decorative art; layouts/dashboard-v3.blade.php:22-30,46-67 and faros.css:1. Some rings include accessible labels and JS sets aria attributes.

NOT VERIFIED: contrast ratios/computed colors, full keyboard navigation, focus trapping/restoration on every modal, button names for every icon-only control, screen reader updates, mobile touch layout. No WCAG/browser test occurred. Color alone should not encode status; inspect each component.

## 20. JavaScript & Dynamic UI

29 JavaScript files were inventoried. Initialization is mostly immediate IIFE/DOMContentLoaded with selectors, event delegation and data-* attributes; there is no global state framework.

| JS file | UI responsibility |
|---|---|
| faros.js | Base shell/navigation/pending forms |
| premium.js | Preview navigation, client search/filter, toast, chart and allocation fixture interactions |
| v3-shell.js | V3 mobile/sidebar, nav/search/period helpers |
| dashboard-v3.js, dashboard-page.js | Dashboard chart/filter/detail behaviors |
| operational-dashboard.js | Operational monitoring controls |
| global-source.js | Global context selector |
| statements-v3.js | Statement intake/review |
| operations-v3.js | Operations screen behaviors |
| ar-v3.js, ap-v3.js | Preview lists, local scenario allocation/recalculate and sessionStorage; not final payment |
| ar-workspace.js | AR analysis/status polling |
| ar-receipt-checklist.js | Receipt checklist selection/validation |
| bank-v3.js | Bank preview interactions |
| bank-workbench.js | Operational Bank workbench |
| bank-multiple-allocation.js | Native dialogs, async picker, allocation UI, abort/stale guard |
| allocation-editor.js | Allocation input/calculation helper |
| bank-gl.js | GL lookup fetch, source/currency changes, abort/stale request guard |
| bank-gl-opening.js | Poll GL opening progress |
| bank-summary-refresh.js | Bank summary refresh/polling |
| cash-consolidation.js | Consolidation chart/filter |
| wc-v3.js, wc-operations.js, weekly-workspace.js | Working Capital/weekly controls |
| control-v3.js | Admin/control enhancements |
| sap-v3.js | SAP configuration/source UI |
| report-center.js | Report catalog/filter/export interactions |
| reconciliation-v2.js | Conditional V2 rules/batches/reconciliation UI |
| session-recovery.js | Session-busy recovery/status |

AR/AP contain parallel scripts/styles with duplicated list/detail state. Preview localStorage/sessionStorage behavior is not backend persistence. Some fetch calls submit to operational endpoints; inspect exact data-* URL, auth and mode before reuse. No JS console/network runtime inspection.

## 21. Visual Verification & Screenshot Manifest

No browser/server was started in this static pass. **Screenshot aktual: 0**. Existing docs/ui-reference and verification screenshots are historical design/evidence assets, not captures made or inspected in this turn. No docs/ui-context/screenshots directory/assets were created.

| ID | File | View/viewport/state | Note |
|---|---|---|---|
| — | — | — | Tidak ada screenshot runtime pada analisis ini. |

Computed style, clipping, responsive and modal visuals are NOT VERIFIED.

## 22. UI Consistency Findings

| ID | Finding | Evidence | Priority |
|---|---|---|---|
| UI-01 | Three shell generations coexist; old shell has stale phase/SAP copy, current V3 shows context-aware disclosure. | layouts/app, layouts/premium, layouts/dashboard-v3; config/faros.php | High |
| UI-02 | 31 custom properties are split among core/premium/V3/module scopes; many literal colors remain. | public/css/faros.css, premium.css, dashboard-v3.css, module CSS | Medium |
| UI-03 | Base typography and dense table sizing vary (core 14px, premium 13px, module labels often 9–12px). | faros.css:1, premium.css:2, ap-v3.css | Medium |
| UI-04 | CSS links load from both layout and page/partial; module cascade depends on composition. | layouts/dashboard-v3.blade.php:26-45 and page-level links | Medium |
| UI-05 | One dynamic workspace route changes by module/tab/mode/production/flags. | WorkspaceController.php:18-112 | High |
| UI-06 | Premium and parts of dashboard are explicit fixture; preview draft not DB state. | layouts/premium.blade.php:20-31, ar-v3.js, ap-v3.js | High |
| UI-07 | AR/AP similar UI paths use parallel implementations; Bank has separate table/picker. | public/js/ar-v3.js, ap-v3.js, bank-multiple-allocation.js | Medium |
| UI-08 | Inputs, modal, feedback and empty states are only partly componentized. | 10 components vs page markup and module CSS | Medium |
| UI-09 | Responsive breakpoints are numerous and vary by module; visual alignment untested. | 29 CSS files, dashboard-v3.css and module sheets | Medium |
| UI-10 | Semantics/ARIA exist, but contrast/focus/dialog behaviors cannot be proven statically. | layouts/dashboard-v3, page JS | Low; runtime verify |

## 23. Debloating Assessment

Enam arah audit yang layak, bukan enam penghapusan yang sudah terbukti aman:

1. Trace all Blade files through controller constants, includes, dynamic view names and feature flags; pages/v2, premium and old app shell contain alternate/conditional candidates.
2. Map CSS/JS references by shell and mode, then verify whether any are never requested before marking orphan.
3. Reconcile 31 tokens and literal colors after computing final cascade.
4. Compare AR/AP parallel presentation logic while preserving domain differences.
5. Distinguish fixture UI from operational screens before removing duplicated-looking views.
6. Review dense explanatory copy without removing data provenance/disclosure required to avoid misleading finance users.

Unused CSS/JS, orphan views and safe removals: NOT VERIFIED. Count opportunities: 6 audit directions.

## 24. UI Reference Implementation Registry

| Need | Reference implementation |
|---|---|
| New module shell | layouts/dashboard-v3 + global-source-picker + toolbar |
| Dashboard | operations/dashboard for real FAROS; premium/dashboard for clearly labeled fixture |
| New submodule | config/faros.php + WorkspaceController tab validation + module page tabs |
| Master/list | operations/bank + pages/bank-master (bank-account-specific, not generic) |
| CRUD/config form | operations/bank-account-form; premium/company-access-form |
| SAP config | premium/sap + sap-credential-fields and SapController |
| Transaction table | pages/ar-invoice-table / ap-invoice-table; bank-workbench |
| Upload/document list | operations/statements + pages/statement-inbox |
| Document review | operations/statement-review |
| Parsing progress | operations/parse-progress + statements-v3.js |
| Modal/picker | pages/bank-workbench-allocation + bank-multiple-allocation.js |
| Approval workflow | premium/control-workflow / approval-policy; actual module controller actions |
| Report | operations/report-center + pages/report-center |
| Background job monitor | operations/parse-progress, pages/bank-gl-opening |
| Filter | pages/document-filters, bank-filters (persistence differs) |
| KPI/status | x-ui.kpi-card, x-ui.status-badge, x-ui.operational-kpis |

## 25. New Feature UI Reuse Readiness

Master Bank: existing bank-account/GL mapping helps with visual context, scope and form layout, but is an account intake/configuration workflow, not a generic bank master.

Credit Card statement: intake patterns for private upload, provenance, scan, parse, extracted rows, review and status can be reused conceptually. No issuer/card master, card statement module or card reconciliation was found. Need distinct card/issuer identity, permissions, parser/schema and lifecycle before implementing.

Document selector: no general-purpose document-kind chooser is established as a reusable component. Reuse native form/layout patterns; domain catalog and authorization remain to be specified.

## 26. FAROS UI Development Contract

### Existing-source rules

- Operational V3 screens extend layouts/dashboard-v3 and reuse global navigation, context selector, disclosure and toolbar.
- Keep module/tab registration consistent with config/faros.php and validate on server in controller.
- Preserve preview/operational separation and all source/cutoff/fixture disclosures.
- Reuse x-ui components before creating another copy; do not assume legacy/premium/V3 classes are interchangeable.
- Use current module action placement and hide unavailable action only as presentation; backend permission remains authoritative.
- Use semantic form/table labels, accessible names, aria-live for async state, status text beyond color, and distinguish null/unknown from zero.
- Financial numbers should follow current module formatting, with right alignment/tabular numerals where existing.
- Use query/server filtering for operational data where module uses it; browser-only preview filters must stay explicitly synthetic.
- Load page CSS/JS through current conditional asset strategy; avoid new framework/token system.

### Future standardization suggestions (not adopted requirements)

- Build include/cascade map before consolidating CSS or removing an asset.
- Normalize tokens only after confirming computed values and intentional variants.
- Select a consistent responsive table/filter/empty/error/modal pattern per module family.
- Verify actual route, permissions, mobile, keyboard/focus and null states before declaring UI done.

## 27. Source Code Reference Index

| Area | Files |
|---|---|
| Module/nav config | faros-app/config/faros.php:3-15 |
| Routes | faros-app/routes/web.php:21-154 |
| Mode/view selection | faros-app/app/Http/Controllers/WorkspaceController.php:18-112 |
| Shells | faros-app/resources/views/layouts/app.blade.php; layouts/premium.blade.php; layouts/dashboard-v3.blade.php:22-70 |
| Global source | faros-app/resources/views/workspace/global-source-picker.blade.php; public/js/global-source.js |
| Core tokens | faros-app/public/css/faros.css:1 |
| Premium/V3 styles | faros-app/public/css/premium.css:1-2; dashboard-v3.css:1-36 |
| Components | faros-app/resources/views/components/ui/*.blade.php; components/premium-icon.blade.php; components/statements-icon.blade.php |
| Bank UI | faros-app/resources/views/workspace/pages/bank*.blade.php; public/css/bank*.css; public/js/bank*.js |
| Statement UI | faros-app/resources/views/workspace/operations/{statements,statement-review,parse-progress}.blade.php; public/js/statements-v3.js |
| AR/AP UI | faros-app/resources/views/workspace/pages/{ar*,ap*}.blade.php; public/css/{ar,ap}*.css; public/js/{ar,ap}*.js |
| WC UI | faros-app/resources/views/workspace/pages/weekly/*; public/css/wc*,weekly-workspace.css; public/js/wc*,weekly-workspace.js |
| Admin/SAP/report | workspace/premium and operations views; public/css/control-v3.css, sap-v3.css, report-center.css; corresponding JS |
| Historical UI docs | docs/ui/, docs/ui-reference/, docs/UI_* (documentation/reference, date-sensitive) |

## 28. Known Limitations

- Tidak ada browser render/computed style/screenshot, route:list, JS console/network, responsive viewport atau accessibility test.
- Seluruh 141 views dihitung dan diklasifikasikan per direktori/nama, tetapi tidak semua kombinasi module/tab/environment/feature flag dieksekusi. Active/legacy/fallback/partial exact totals NOT VERIFIED.
- Satu dynamic route menghasilkan banyak page states; exact unique routable page count tidak dapat disimpulkan dari route declaration saja.
- Banyak CSS berada pada baris minified panjang. Nilai didokumentasikan dari declarations, bukan cascade-computed output.
- Screenshot historis bukan bukti saat ini; screenshots taken=0.
- Compatibility matrix tidak ditemukan; modern CSS/DOM API dapat mengesampingkan browser lama.
- Visual findings bersifat source-based; clipping, contrast dan interaction feel memerlukan browser verification.

## 29. AI Context Handoff

FAROS adalah finance workspace Indonesia berbasis Laravel Blade, CSS lokal dan vanilla JS. Shell V3 adalah layouts/dashboard-v3. UI content dipilih oleh route module, query tab/mode, environment dan feature flags; screens bisa synthetic preview atau operational FAROS. Selalu cek WorkspaceController dan controller/module sebelum mengubah UI.

Pertahankan palette hijau/mint, shell/navigation/context, global disclosure, aksesibilitas dasar, permission server-side dan perbedaan unknown vs zero. Token core, premium, V3 dan lokal tidak sepenuhnya satu sistem. Gunakan x-ui components dan reference screen yang sesuai mode. Jangan presentasikan browser scenario/draft preview sebagai record database, approval atau SAP posting.

Sebelum implementasi baru: baca AGENTS.md, FAROS_NEW_SUITE_CONTEXT.md, config/faros.php, route/controller, layout/partial, CSS loading, JS hooks dan docs UI bertanggal. Untuk Bank/Card Master tidak ada domain screen generik; reuse layout/intake convention tanpa mengasumsikan kontrak domain. Screenshot/visual/accessibility harus diverifikasi nyata sebelum mengklaim lulus; dokumen ini tidak melakukan browser verification.

## Stabilisasi 10 Desember 2026

Di Working Capital, Rencana AR dan Rencana AP menampilkan “Rekening belum terhubung ke sumber SAP.” untuk rekening yang sah tanpa mapping. Tautan Master Rekening Bank mengikuti izin lihat rekening atau izin administrasi perusahaan. Sumber tanpa snapshot atau analysis run yang sah tetap menampilkan kondisi analisis belum tersedia. Perubahan memakai komponen dan spacing V3 yang ada.

Upload Manual tetap satu panel dengan selector bersyarat dan tujuh tab Dokumen Bank. Bukti Chrome terbaru dan screenshot asli QA tersimpan di [laporan stabilisasi](faros-new-suite-stabilization-report.md#19-browser-test-results).
