# UI and operation guide

Open **Utama → Konsolidasi Saldo Bank**, route `/dashboard/konsolidasi-saldo-bank`. Dashboard 1 remains the default.

Use the existing header company/source selector and **Tampilan Global**. Choose **FAROS · Semua sumber** and all permitted companies for a group view. One permitted SAP source or company gives a narrower view. Applying the source refreshes Dashboard 2 with filters for the new scope. Set the closing date using **Cut-off** in **Filter rekening**.

Four KPI cards show verified bank balance, provisional balance, permitted companies and active accounts. Use **Filter rekening** to search by account suffix, bank, COA or company and to choose currency, status, follow-up and sort order. Search, status and follow-up results open the matching account details. Company buttons toggle one company's details, while **Buka semua rekening** and **Tutup semua rekening** control the whole list. On a narrow screen, scroll the table horizontally to read the balance and evidence columns. Account links open Bank-to-GL, and source links open the statement import.

Chart and priority links open the matching accounts for the selected cut-off and currency. **Perlu finalisasi rekonsiliasi** opens the in-page list with links to reconciliation. **Unduh CSV** uses the displayed account filters, currency and company order. It requires `reports.export` for every company in scope and includes evidence date, statement snapshot, source and last sync. Unavailable amounts have blank CSV cells. KPI cards and subtotals cover the selected company scope and currency even when a detail filter is active.

The reconciliation worker prepares the encrypted display. Balances stay unavailable until there is evidence to display. Initial company and account metadata loads while the worker checks balances. Partial results can appear during preparation. If an update fails, the page labels the last authorized result and shows when it was prepared in WIB. **Muat ulang** checks the existing scope again.

New UI files: `resources/views/workspace/pages/bank-consolidation.blade.php`, `public/css/bank-consolidation.css`, `public/js/bank-consolidation.js`. Existing Green Premium Blade shell, SVG icons/logo/lighthouse/skyline and local SVG/CSS chart approach are reused. Theme and sidebar geometry overrides are scoped to the new page. Mobile/tablet preserve amounts in horizontally scrollable detail tables.

## Verification, 15 December 2026

The focused PHPUnit suite passed 14 tests and 171 assertions against the isolated MySQL QA schema. It covered filtered CSV, retained data after a refresh failure, permission and scope checks, evidence and related navigation. The first test run on the separate E2E schema found an existing pending Holding migration. The focused suite was rerun on the up-to-date QA schema.

Chrome passed 10 checks at desktop and mobile widths using the Laravel-rendered QA fixture and assets served by the local application. The checks covered horizontal scrolling, filters, account expansion, priority links, finalization details and the CSV URL. Screenshots use synthetic QA data. [Desktop](../../evidence/dashboard-2/2026-12-15/desktop.png) · [Mobile](../../evidence/dashboard-2/2026-12-15/mobile.png)

The change uses the existing balance evidence and permissions. It requires no database migration. For rollback, revert only the filter, CSV, refresh-state and responsive changes in the controller, Blade view, stylesheet, browser module and corresponding tests. Preserve other changes in the same files.

## Worker waiting for memory

The dashboard supervisor starts its read worker when the host has at least 512 MiB of available RAM. Below that threshold the job stays queued and the page reports **Worker menunggu memori server**. The page checks less frequently while the worker waits. In this state a bounded check can show closing balances from existing bank evidence for the exact requested scope. It uses the same verification rules, keeps earlier closing dates provisional, and leaves GL, comparative balances and finalization pending. The fallback omits the historical trend and keeps CSV unavailable until a worker-prepared result exists.

Operational check on 15 December 2026 used the existing authorized Production scope of 11 companies and 62 accounts with the cut-off unchanged at 10 December. The controller rendered all 11 company rows and an exact-date verified balance for one account while the supervisor reported `waiting_memory`. Unavailable GL remained unknown. Host memory limits, financial records and worker queue history were preserved.

The audit also showed that the dashboard worker was discarding jobs because the HTTP and worker processes computed different versions. Consolidation now binds the version to the explicit company and partition inputs in both runtimes. After the fix, both versions matched and the worker published the 11-company result. Individual GL projections continued on the existing read queue.

The consolidation and dashboard-performance suites passed 38 tests and 344 assertions. A controlled JavaScript check covered the slower polling during memory pressure, staying on the same page when opening an anchor, and reloading on a new result or worker recovery.

The bounded bank check is in `BankBalanceConsolidation`, with the encrypted, scope-bound display cache in `DashboardDisplayProjection`. `DashboardDisplayVersion` defines the runtime-independent consolidation version. Rollback consists of reverting those targeted changes and the associated controller, view, polling and focused tests. Existing queue entries remain managed by the original supervisor.
