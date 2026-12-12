> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- SOURCE_SELECTION_CORRECTED_20261123 -->
23 November: Working Capital now honors the applied global source and company on reads as well as writes. Historical automatic all-source WC GET notes below are superseded. For consolidation explicitly select FAROS Testing/all permitted companies. Read docs/reviews/SOURCE_SELECTION_FIX_20261123.md; Phase09 unchanged.
<!-- /SOURCE_SELECTION_CORRECTED_20261123 -->

# Working Capital operational weekly cycle — implementation map

22 November 2026. User explicitly authorizes sequential implementation phases0–6 in the existing application. One implementation stage active at a time; no unrelated phase or Production activation. Scope is nine Working Capital tabs and directly required source/permission adapters only. Bank Difference Dashboard is outside this request.

## Existing inventory and reuse

| Existing path | Reuse / gap |
|---|---|
| `faros-app/routes/web.php` | Existing capital routes and authenticated global source middleware; additive weekly workspace endpoints only |
| `app/Http/Controllers/WorkingCapitalController.php` | Existing module dispatch and report UI; route operational bodies through a dedicated weekly workspace controller |
| `app/Services/WorkingCapital/CashConsolidation.php` and `resources/views/workspace/pages/cash-consolidation.blade.php` | Retain accepted multi-company Ringkasan and add actual weekly-plan aggregate context |
| `CashEvidence.php` | Original statement/scan/parse/correction proof, account namespace, signed cash workflow/snapshot authentication and matched/transfer evidence |
| `CashWorkflowService.php`, `CashReportService.php` | Preserve legacy budget/classification/funding history, approval, actual, reports. Legacy requires Sunday cutoff and approved reconciliation AR/AP reviews; new planning contract must support chosen actual cut-off and native open-invoice selection without calling these settlement evidence substitutes |
| `WorkingCapital/ArReceiptPlanning.php` | Existing native AR checklist source-selection contract; currently full amounts/next-week only, AP counterpart missing |
| `Reconciliation/ArAnalysis.php`, `ApAnalysis.php`, `ArPortfolioView.php` | Authenticate latest completed source-bound analyses, native open balances, filtered server-side invoice lists; do not modify reconciliation logic |
| `Models/CashWorkflow.php`, `CashSnapshot.php`, `CashReport.php` | Encrypted signed namespace/payload, immutable snapshots/inputs, revision and idempotency storage; evaluate reuse before any schema addition |
| `database/migrations/2026_11_17_000011_create_working_capital_tables.php` | Five existing tables/triggers;33existing migrations ran, no reset/drop/reseed. New payload contracts reuse tables where sufficient |
| `Services/AccessControl.php`, `ApprovalPolicy.php`, `TestingWorkflowAccess.php`, global source middleware | Fresh server authorization, existing distinct review/approve, configured Testing exception, policy binding, cross-source/form revision guards |
| `public/css/wc-operations.css`, `wc-v3.css`, `canonical-pages.css`; Blade/local JS | Reuse mint shell/assets and component primitives; add scoped premium weekly panels only |
| `tests/Feature/WorkingCapital*Test.php`, `CashConsolidationTest.php`, `ArReceiptPlanningTest.php` | Focused baseline and regressions, plus new operational workflow/security cases; no unrelated full sweep |

Paths in table without prefix are under `faros-app/` (services under `app/Services/WorkingCapital/` unless qualified).

## References and provenance

All nine exact manifest filenames are present and visually inspected: faros_existing_shell.png, faros_ringkasan_konsolidasi_reference.png, faros_saldo_cutoff_operasional.png, faros_budget_mingguan_operasional.png, faros_rencana_ar_operasional.png, faros_rencana_ap_operasional.png, faros_forecast_operasional.png, faros_funding_holding_operasional.png, faros_budget_vs_actual_reference.png. Full reference inventory/checksums/dimensions and contact sheet belong to this task's evidence directory. Ringkasan final visual and Laporan final visual were not supplied; no pixel-perfect claim for them. Existing assets08/09 and fixture reviewed as synthetic visual guidance only.

Actual data sources: private validated bank statement snapshots; immutable read-only SAP source snapshots and signed latest AR/AP analysis portfolios; FAROS draft/approved weekly plan versions; separately verified canonical actual transactions and transfer/document references. Missing amounts remain null; planned AR confidence never reduces the nominal forecast silently. Existing actual source availability (SMA only, two accounts, one approved statement) does not constitute13-company/60-bank live completeness. Tests may synthesize that scale only in isolated Testing.

## Ownership, acceptance and rollback

Own new weekly workspace services/controller/Blade/JS/scoped CSS/tests/docs and minimal existing dispatch/policy/global source integration. Preserve accepted Ringkasan, all old engines/workflows, preview pages, migrations and signed histories. Capture preimages before editing shared files. Git unavailable in this environment; owned SHA inventories and contextual diffs replace git diff.

Acceptance: arbitrary valid historical cut-off with ISO future week; durable account/company/source-scoped AR/AP partial selections across paging; expenses with category/date/PIC/notes and explicit non-AP contract; exact pre/post funding account and group forecasts; two separate authorized holding legs and currency/timing/capacity/dependency constraints; independent maker/reviewer/approver policy, comments/conflict/frozen versions; approved-only baseline with verified actual linkage/unmatched visibility; scoped export/print; functional UI controls and reference-sized screenshots with honest discrepancy report. No mock operational money, SAP writes, approval bypass, automatic accounting classification or unrelated module refactor.

Rollback owned hunks/new paths only after current hash check. Preserve populated workflow/snapshot/audit history; do not restore whole shared files over concurrent work. No database reset. Additive schema only if a documented reuse gap makes it necessary, then update dictionary/relationship diagram and use the existing exact-schema migrator.

## Tahapan internal yang diselesaikan (23 November 2026)

| Tahap | Implementasi / ownership | Bukti verifikasi dan batas |
|---|---|---|
| 0 Audit + kontrak | Peta ini, inventaris reference, preimages shared files, baseline terarah | Seluruh 9 nama exact tersedia; baseline awal berjalan saat source berkembang, bukan baseline frozen. Tiga kegagalan preview nullable diperbaiki dan suite existing diuji ulang. |
| 1 Cut-off + read model | WeeklyWorkspaceController, WeeklyPlanning, CashConsolidation bankPosition, cutoff Blade, routes | Bukti statement valid/prefix, candidate lama terpisah, draft/submit idempotent, review/approval dan namespace; missing bukan nol. |
| 2 AR/AP + biaya | WeeklyInvoiceCatalog, editor/invoices Blade, weekly-workspace.js | Native mirror terverifikasi, pagination/filter SQL, partial checkbox persisten, 500 pilihan/versi, expense UUID/non-AP/payee/PIC/notes CRUD; guard outstanding, duplicate dan AP-reference. |
| 3 Agregasi + workflow | WeeklyPlanning, WeeklyOverview, ApprovalPolicy adapter, forecast/workflow/comments Blade | Nominal DECIMAL, weighted AR terpisah, reserve, independent actors/Testing exception existing, optimistic locks, rejection comments encrypted/authenticated/escaped, frozen approval, revision baru. |
| 4 Holding dua leg | WeeklyFunding, weekly_workspace config, funding views | Source→holding→recipient, pool/timing/company/account/currency/capacity, confirmed approved plans, actual overrun, dependency-safe revisions. ID holding nyata belum disediakan; konfigurasi lokal tidak ditebak. |
| 5 Actual + laporan | WeeklyActualLink, WeeklyActual, WeeklyScopeReport, actual/reports/print Blade + controller exports | Approved-only baseline, native invoice/payment/paired-transfer proof, partial and complete actual, timing hari, unfulfilled/overrun/unmatched, CSV/print per versi dan CSV scope. Tidak menggabungkan laporan legacy sebagai baseline native. |
| 6 QA visual + keamanan | Scoped CSS/JS, WeeklyWorkspaceTest, focused existing suites, browser scripts, guide/dictionary/handover | 96 kasus unik backend final, 30 cek browser, 13 perusahaan/61 rekening/6 bank synthetic dengan valid/partial/missing; PNG desktop1672×941, mobile390×844, tablet1024×768. Bukan UAT/live SAP certification. |

Implementasi bertahap menggunakan kind `weekly_plan`, `cutoff_plan`, `holding_leg`, `weekly_actual` pada tabel existing. Tidak ada migration/DDL baru. Lihat `data-contract.md`, `changed-files.md`, `visual-verification.md` dan delivery report untuk hasil, batas, serta fingerprint runtime.

Integrasi yang wajib diketahui: GET WC dapat membaca lintas sumber dalam environment tersimpan, tanpa mengubah session; POST tetap memakai source revision/model scope existing. URL `legacy_workflow=1` mempertahankan halaman histori lama. Endpoint pembuatan/transition funding langsung lama ditutup dengan arahan dua leg; service/histori/report legacy tidak dihapus. Dua guard kapasitas pada budget/AR legacy mencegah bypass komitmen native baru. Matching/reconciliation engines, scanner, sync, schema, authentication, role grants dan source credentials tidak diubah.

Rollback aman: verifikasi hash terkini pada manifest, revert hanya hunks owned, jangan overwrite perubahan delivery lain. Histori signed tidak boleh dihapus atau direseed. Setelah ada transaksi native, pertahankan adapter read/export atau gunakan fallback histori `legacy_workflow=1`; jangan mengaktifkan kembali transfer langsung lama secara diam-diam. Tidak ada database rollback yang diperlukan.
