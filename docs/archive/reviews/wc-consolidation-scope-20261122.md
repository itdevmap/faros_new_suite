> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Ringkasan konsolidasi — approved implementation scope, 22 November 2026

Authority: the user's implementation prompt authorizes audit, implementation, focused regression and visual verification. This is the sole active task; existing broad phase approvals persist. No Production deployment.

## Audit and impact

Laravel/Blade, local CSS/ES modules and MySQL. `workspace.show` delegates operational Working Capital to `WorkingCapitalController::page`; canonical `workspace/pages/working-capital.blade.php` currently renders a weekly budget/forecast summary. Eight other tabs and preview remain unchanged. Existing `CashReportService`, `CashEvidence`, approved statement snapshots, encrypted signed budget snapshots, `AccessControl`, `Decimal`, Green Premium shell/icons are reusable. No new schema is needed.

Bank position comes from approved, signed, scan/parse-validated bank statements. SAP GL historical reconciliation is a different measure: do not require or fabricate a GL balance to display a verified bank-document balance. An earlier statement is provisional, excluded from current verified totals. Multiple equivalent statements contribute once; conflicting evidence requires review. Minimum cash is the existing approved budget's explicit nullable `minimum_cash`; current bank free cash = bank position minus this reserve, distinct from projected ending free cash. AP coverage requires an approved valid next-week plan, not SAP due amounts treated as guaranteed cash flows.

Company count = active authorized configuration, including companies without accounts/balances. Active account count = mapped active accounts in the chosen environment/currency/scope, separate from balance coverage. Invalid source mapping stays visible as an issue. One currency per view, no FX assumptions. Internal transfers do not create cash because only one ending position per account is summed.

Existing global source middleware injects a single company/source and rejects other company filters. A narrowly bounded **GET Working Capital / Ringkasan only** read context will use all permitted sources within the same environment. It will not persist a new session selection, affect mutation authorization, or broaden any other tab. Every selected company is authorized again in the aggregation service. Explicit company/account filters remain enforced server-side. Navigation to another tab returns to the stored global context.

## Ownership before coding

Modify only the Ringkasan branch in `app/Http/Controllers/WorkingCapitalController.php`, the narrow read context in `app/Http/Middleware/ApplyGlobalSource.php`, and conditional Ringkasan include in `resources/views/workspace/pages/working-capital.blade.php`. Add a read-only `app/Services/WorkingCapital/CashConsolidation.php`, `resources/views/workspace/pages/cash-consolidation*.blade.php`, scoped `public/css/cash-consolidation.css`, tests, task-specific scripts and documentation/evidence. Add JS only if existing native GET/details interactions are insufficient. Never restore entire shared files over another task.

## Acceptance and tests

Implement four KPIs, nine retained tabs, horizontal filters, per-company balance totals/contribution/completeness, account drill-down, incomplete account queue, same-aggregation donut/legend, evidence-based insights/top three. Null remains null; partial known totals are labeled. No demo values or hardcoded company/account counts. Batch master/statement/budget selection; no page-open sync or SAP HTTP. Validate all twenty requested business scenarios plus scoped-context/negative/mutation regression and responsive real browser/reference comparison (1672×941 reference; retain existing shell). Screenshot `docs/ui-reference/verification/faros_ringkasan_konsolidasi_actual.png`. Data sparsity is reported, not filled from the mockup.

## Rollback and audit

Capture preimages/SHA before changes. Rollback only task-owned deltas and new read components; retain all finance/source/audit history, all existing migrations and other agents' edits. No migration, financial mutation, plan creation, approval, SAP call or configuration change is authorized by page reads. Keep sanitized view audit (company IDs, cutoff, currency, counts), no raw account numbers or customer data. Record tests actually executed, visual limits, manual guide, relationships and delivery in handover.
