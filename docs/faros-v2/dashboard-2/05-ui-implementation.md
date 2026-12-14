# UI and operation guide

Open **Dashboard → Dashboard 2 · Konsolidasi Saldo Bank**, route `/dashboard/konsolidasi-saldo-bank`. Dashboard 1 remains the original default. After the local code update use Ctrl+F5 once to refresh imported frontend modules.

Use the existing header company/source selector and **Tampilan Global**. Choose Bank/FAROS all sources in the desired environment for consolidation, or one permitted SAP source/company for drill-down. Testing and Production are never combined. Applying source returns to Dashboard 2 and resets old scope-specific filters. Choose cut-off in the header (or filter drawer on mobile).

Four KPI cards show verified bank, provisional bank, permitted companies and active accounts. Counts are actual, not the illustrative 13/60 on the reference. Expand **Filter rekening, mata uang, pencarian & urutan** to search account suffix/bank/COA/company, change currency/status and sort. Company name/search button expands bank/COA details; **Saldo per Rekening** expands all. Account links open existing Bank-to-GL; source links open the exact statement import. Read target page date labels when its latest available statement is older than requested cut-off.

Donut/category links filter the account list. Priority items filter review/provisional/missing accounts; finalization opens the in-page list with links to existing reconciliation. No link triggers sync, parsing, matching, approval or SAP posting. Export CSV is private, uses the same selected scope/native currency/detail filters and requires reports.export for every company. It includes proof IDs/evidence date/source/last sync, and neutralizes spreadsheet formula text. Unavailable values are blank, not zero.

Cold state shows unavailable money and preparation status, keeping the shell usable. Existing reconciliation worker prepares the encrypted display. GL pending results expire after 15 seconds and GET polling waits for a completed replacement; no financial POST is replayed. Other ready displays expire in 900 seconds and evidence/version changes invalidate them earlier. Failed/worker-required states explain retry rather than presenting stale numbers.

New UI files: `resources/views/workspace/pages/bank-consolidation.blade.php`, `public/css/bank-consolidation.css`, `public/js/bank-consolidation.js`. Existing Green Premium Blade shell, SVG icons/logo/lighthouse/skyline and local SVG/CSS chart approach are reused. Theme and sidebar geometry overrides are scoped to the new page. Mobile/tablet preserve amounts in horizontally scrollable detail tables.
