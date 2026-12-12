> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Command Center/Dashboard dan Matching V2 aktif lokal; AR/AP tetap menu terpisah. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 10 — Navigation and existing-to-target mapping

Reuse `config/faros.php`, authenticated `/workspace/{module}`, canonical page providers and `layouts/dashboard-v3.blade.php`. [71 current runtime routes](../../faros-v2/evidence/routes.json). Target items below are tabs/panels within existing menus; do not add a separate menu for each item.

| Target group | Existing route/menu/tab | Controlled enhancement |
|---|---|---|
| Dashboard Keuangan / overview | `/dashboard`, details=1 for reports | Preserve financial overview/details; targeted V2 monitoring composition and links |
| My Tasks / Daily Monitoring | Existing Dashboard panels/alerts, reports SLA | Add persisted authorized task panel + Bank Command Center link |
| CSV/Excel intake | statements / Upload Manual, Spreadsheet Mapping | Reuse upload, scan, auto/manual mapping; row inventory/status/count drill-down |
| PDF/OCR | statements / PDF OCR Review | Reuse native parse/preview/corrections and evidence gates |
| Email monitoring | statements / Email Inbox | Reuse Gmail readonly; label unsupported email-body/pre-import picker, do not claim existing |
| Statement history/validation/missing | statements / Riwayat, Review & Approval | Inventory/attempt history and coverage panel; effective daily/monthly expectations |
| Bank Dashboard / Matching | bank / Matching | Add Command Center/Ringkasan tab; existing Matching becomes three-pane workspace with stored candidates |
| Bank exceptions/review | bank / Selisih & Issue | Add assignee/priority/aging/candidate actions, preserving scoped evidence |
| Bank approval | Existing case detail transitions | Add contextual Approval tab/in-place panel; same guarded workflow, individual/batch |
| Bank reports | bank / Bank-to-GL, Laporan; Report Center bank kind | Reuse historical comparison/private reports; coverage/cutoff remains explicit |
| AR overview/invoices/payments/credits | ar / Invoice, Incoming Payment, Credit Memo | Reuse canonical documents view; summary is a panel, not duplicated truth |
| AR matching/outstanding/aging | ar / Alokasi, Aging & AR-to-GL | Evidence-linked recommendations/exceptions; unknown != outstanding zero |
| AR approval/reports | Existing documents/ar case transition, reports AR | Contextual panel/batch extension after contract; preserve separate rights |
| AP overview/bills/payments/credits | ap / Tagihan, Outgoing Payment, Credit Memo | Same shared engine, AP-specific policy/DP/credit gate |
| AP matching/outstanding/aging/approval/reports | ap / Alokasi, Aging & AP-to-GL; reports AP | Extend existing tabs/panels, no second allocation engine |
| WC & Budget Mingguan | working-capital / nine existing tabs | Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR/AP, Forecast, Funding Holding, Budget vs Actual, Laporan remain distinct |
| CompanyDB/config/source mapping | sap / Data Source; Bank GL registration form | Reuse global picker and source registry; inspect missing typed source contracts |
| Sync monitor/period/history/health | sap / Test Koneksi, Sync Periode, Riwayat | Existing queued runs; future incremental schedule/resume only after evidence contract |
| Permissions/approval/audit | administration / Roles, Pengguna, Menu Permissions, Action Permissions, Company Access, Approval Matrix, Audit Trail | Reuse catalog/rights; add matching/task policy entries only after independent governance |
| Snapshot/exception history | Existing immutable reports/case/statement history | Contextual history under owning module + audit links, not a second global editable snapshot store |
| Laporan & Analitik | `/reports` via ReportCenter/ReportRegistry | Reuse financial group/company/account/aging/cutoff scope/export; V2 metric extensions are derived read models |

New route **proposals**, not registered: scoped matching-run request/status, candidate/result reads, task actions, coverage reads and batch envelopes. Prefer `/bank/...` owning controller pattern with auth/active/CSRF/revision/throttle plus service/query rights; exact names reviewed in each B slice. Do not expose public evidence URLs or a direct SAP mutation route.

## Command Center contract

One permitted company→bank→account expandable matrix with source/period/statement quality, reconciliation counts, exceptions and approval/finalization. Stable account-level pagination, server-side filters and drill-down; do not load all transactions into the DOM. Unified exception queue covers only selected global environment/source and allowed companies. Filters: company/bank/account/date/amount/status/type/priority/assignee/aging. Scope badges remain visible after action/return.

KPIs required: active accounts, expected/received/missing/invalid statements, total unique canonical transactions, auto/manual/partial matched, unmatched/needs-review, pending approval and finalized. Auto/manual metrics require stored provenance (new engine origin), not score-based inference from legacy data. Unknown legacy origin is LEGACY_UNKNOWN. Display provisional auto-match and finalized allocation counts separately; partial is not also a full match. Missing obligation configuration/coverage yields unknown counts and explicit not-configured account count, never invented 60/60 success.

Daily/monthly files are two supported intake frequencies for every account. Deduplicate statement completeness by covered obligations/period, not number of files, and cash by canonical transactions. Overlapping monthly+daily input does not increase coverage above100% or actual totals. Deadlines/calendar/no-movement evidence remain configurable; do not guess them while the user sleeps.
