> Continuation completed, 17 December 2026: the user chose **total remaining contract schedule**. The formerly blocked installment register is delivered; see [current implementation report](19-installment-implementation-report.md). Historical scope/results below remain evidence of the prior delivery.

# Working Capital & Budget Mingguan - implementation report, 17 December 2026

**CORE VERIFIED; CENTRAL INSTALLMENT REGISTER BLOCKED.** Existing FAROS extended locally. No production deployment, migration, SAP write-back, real financial approval, role grant, phase advance or business UAT update. Concurrent Closing edits preserved and excluded from ownership.

## A. Audit / source paths

[Exact source audit](01-existing-system-audit.md), [dependency impact](02-dependency-impact.md), [SAP mapping](10-sap-source-mapping.md). Reused WeeklyPlanning, WeeklyInvoiceCatalog, CashEvidence/CashConsolidation, WeeklyFunding/HoldingConfiguration, WeeklyActual/Link and WeeklyScopeReport. Existing cash_workflows/cash_snapshots, approved bank sources and authenticated SAP mirror remain canonical. Original route names/bookmarks/permissions/workflow retained; no duplicate planning table/source.

## B. Delivered architecture and behavior

Six main tabs retained. Budget combines Penerimaan/Pengeluaran, six clickable KPIs, all scoped companies/accounts, right drawer, original paged invoice picker/partial planning, non-AR receipt draft, non-AP costs, exact daily projection and earliest/peak shortfall. Explicit focus selects editor without hiding other companies. Gross minimum cash optionally discloses restricted portion without double deduction. Existing Holding two-leg forms/pool, independent approvals, frozen snapshots, verified actual, CSV/print remain integrated.

Selected-line edit opens AR or AP correctly; Actual link follows its bank. Daily tab context persists. Cached display is encrypted and bound to actor/source/permissions/current versions. HTTP uses existing background worker; command paths still revalidate evidence, allocations, source and optimistic version. Funding reserves later-week obligations, excluding unreceived future receipts. No click declares actual received/paid without proof.

## C. Exact runtime, test and helper files

- `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyPlanning.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyFunding.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyActual.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyActualLink.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyOverview.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyScopeReport.php` (EXTEND).
- `faros-app/app/Services/WorkingCapital/WeeklyBudgetDisplay.php` (ADD).
- `faros-app/app/Services/WorkingCapital/WeeklyCashProjection.php` (ADD).
- `faros-app/app/Services/WorkingCapital/WeeklyManualReceipts.php` (ADD).
- `faros-app/app/Services/WorkingCapital/WeeklyBankDetails.php` (ADD).
- `faros-app/app/Jobs/WarmWeeklyBudget.php` (ADD).
- `faros-app/config/weekly_workspace.php` (EXTEND).
- `faros-app/public/css/weekly-workspace.css` (EXTEND).
- `faros-app/public/js/weekly-workspace.js` (EXTEND).
- `faros-app/public/js/weekly-invoice-search.js` (EXTEND).
- `faros-app/public/js/weekly-budget-detail.js` (ADD).
- `faros-app/public/js/weekly-manual-receipts.js` (ADD).
- `faros-app/resources/views/workspace/pages/weekly-workspace.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/editor.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/actual.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/cutoff.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/funding.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/funding-positions.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/overview.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/print.blade.php` (EXTEND).
- `faros-app/resources/views/workspace/pages/weekly/budget-kpis.blade.php` (ADD).
- `faros-app/resources/views/workspace/pages/weekly/budget-overview.blade.php` (ADD).
- `faros-app/resources/views/workspace/pages/weekly/budget-drawer.blade.php` (ADD).
- `faros-app/resources/views/workspace/pages/weekly/manual-receipts.blade.php` (ADD).
- `faros-app/resources/views/workspace/pages/weekly/pending.blade.php` (ADD).
- `faros-app/tests/Feature/WeeklySingleTabTest.php` (EXTEND).
- `faros-app/tests/Feature/WeeklyWorkspaceTest.php` (EXTEND).
- `faros-app/tests/Unit/WeeklyCashProjectionTest.php` (ADD).
- `scripts/weekly-budget-master-before.py` (ADD).
- `scripts/weekly-budget-master-browser.py` (ADD).
- `scripts/weekly-budget-master-runtime.php` (ADD).
- `scripts/weekly-budget-master-evidence.py` (ADD).
- `scripts/weekly-budget-master-audit.php` (ADD).

Reasons: controller/display/job/config prepare authorized views; planning/manual-receipts add canonical signed receipt/reserve fields; daily projection/funding use dated needs and conservative capacity; actual/link/overview/scope report preserve consistent totals and approved evidence; Blade/CSS/JS provide the required interactions; tests/scripts provide reproducible evidence.

Docs: all 01-16 files here, generated verification PNGs and docs/evidence/weekly-budget-master/2026-12-17. Shared startup/decision/handover/phase and weekly architecture receive marked notes only. Supplied master PNG is user input. Unrelated Closing/global source/layout/routes/permissions changes are excluded.

Migrations: **zero**; baseline 38 Ran. [ERD / optional signed JSON data dictionary](09-consolidation-calculation.md). No table/column drop/rename or approved-history rewrite.

## D. Tested cases

[Regression report](13-regression-test-results.md): **59 unique latest cases PASS, 718 assertions; 136 native browser checks PASS** (69 actual read-only Blade, 67 synthetic interactions). Latest-per-method JSON is authoritative; repeated runs are not summed. Earlier failures and corrections remain recorded. Owned PHP lint, whitespace and reverse-patch checks passed; JavaScript loaded/exercised in Chrome (Node absent).

Coverage: original invoice search/filter/pages, partial selections/expense CRUD/manual receipts, outstanding and duplicate guards, missing/provisional cutoff, reserve/negative/missing daily projection, 13-company/61-account fixture, two-leg neutrality/date/capacity, independent review/approval/freeze/revision, source/RBAC/currency/stale/concurrent-edit negatives, actual evidence/variance/timing, scoped reports and SAP read-only/snapshot policy. No negative removed; no unrelated full sweep or canonical UAT revision.

## E. Visual comparison

[Six-tab screenshots and unresolved differences](12-visual-comparison.md), [master/before/actual/fixture/drawer comparison](../../evidence/weekly-budget-master/2026-12-17/visual-comparison.html). Master PNG opened at 1672x941; requested WebP absent. Captures at 1672/768/390. Existing global fonts/branding, six-tab requirement versus illustration, complete-value scrolling, wider edit drawer and actual missing-data states remain disclosed differences. No pixel-perfect claim.

## F. Completeness, security and performance

Actual inspected scope: 4 permitted companies / 13 active IDR accounts, all 13 account openings valid; one company has no active account and no weekly plan exists for this period. Official group totals remain incomplete; known subtotal -8,636,272,205.5700 is shown, including negative MAP evidence. No fixture amount substituted. Actual HTML private and CSRF-redacted; financial table fingerprints/counts unchanged.

[Performance](14-performance-test-results.md): latest initial prepared response 0.279s, real managed queue READY by 3.736s; warm read 0.081-0.100s plus render 0.071-0.138s. These local diagnostics are not browser SLA. Existing 512MiB display worker reused; no added concurrency/DB buffer increase. No per-row SAP/full sync. Ringkasan/legacy report body and authoritative financial checks retain original paths. Expired-cache disk incident and controller recovery disclosed; this feature does not claim historical SAP storage compaction/retention.

## G. Audit / SAP read-only

SAP strictly read-only; no bank execution or posting. Existing cash create/transition/review/snapshot/export audit plus scoped display-preparation events retained. completion.json authenticates a technical manifest event, not financial approval. Source, planning, approval and actual states remain separate; cached display is never evidence authority.

## H. Blocked item

[Contract 16](16-installment-master-contract.md): central recurring installment/leasing register **not implemented**. Approval amount basis (total remaining schedule versus weekly installment) and schedule-data authority require the user's explicit answer. Existing manual installment/leasing weekly costs work, but are not claimed as a central master. No proposed migration or shared authority-policy change applied. Only this high-risk extension is held under the user's explicit BLOCKED rule and AGENTS written gate; core implementation needs no repeated permission.

## Guide / rollback

[Operational guide](04-budget-mingguan-workflow.md). Apply permitted source/company/cutoff/week; click a company amount, edit/select in right drawer, Save Draft, independent review/approval, inspect daily needs, then Holding/approved Budget vs Actual.

Rollback only owned hunks/new paths from syntax-scope-check.json and reverse-checked owned-existing.patch/preimages. Never restore whole shared files, delete financial sources/plans/snapshots/audit, flush cache or purge queues. Preserve any real finance records created after delivery. No automatic rollback/deployment.
