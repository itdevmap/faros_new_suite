> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Working Capital Ringkasan konsolidasi — local delivery

Authorized enhancement of **Ringkasan only**. Audit/design: [scope](wc-consolidation-scope-20261122.md), [architecture/data dictionary](wc-consolidation-architecture-20261122.md), [manual](../guides/working-capital-konsolidasi.md), [visual report](wc-consolidation-visual-20261122.md). No further implementation approval gate; no Production deployment performed.

## A. Initial audit

Existing route `workspace.show` → `WorkspaceController` → `WorkingCapitalController::page` → canonical `workspace/pages/working-capital.blade.php`. Laravel/Blade/local CSS/ES modules; no new frontend framework. Old Ringkasan showed weekly opening/budget/forecast rather than company cash composition.

Balance sources: approved statement snapshots and original bank document scan/parse/validation/approval evidence in local FAROS, separate from SAP GL. Reserve: explicit nullable `minimum_cash` in an approved same-namespace budget for exact cutoff/next week. Counts: active companies permitted by `working_capital.view`, active account master/source mappings in the selected environment/currency. The existing single-source global context required a narrow GET Ringkasan read context; all mutation and other-menu scope guards remain intact.

Actual gap: 3 configured/authorized active companies, 2 registered bank accounts, 1 approved October statement, 0 approved WC budget/reserve. One bank account and two companies have no bank balance evidence in the selected scope. Group cash is therefore incomplete; the system does not manufacture the design image's figures.

## B. Implementation

Modified runtime files:

1. `faros-app/app/Http/Controllers/WorkingCapitalController.php`: early Ringkasan branch, read-only aggregation and sanitized view audit.
2. `faros-app/app/Http/Middleware/ApplyGlobalSource.php`: exact operational GET WC/Ringkasan all-source read context within the original environment; session source unchanged; malformed company-array guard retained.
3. `faros-app/resources/views/workspace/pages/working-capital.blade.php`: conditional Ringkasan partial and return link clearing an old automatically injected single-company filter. Other tab content/preview retained.
4. `faros-app/public/js/wc-operations.js`: mount the consolidated reader only when its marker exists; original budget controls retained.

New runtime files:

- `faros-app/app/Services/WorkingCapital/CashConsolidation.php`: batched account/source/statement/original/budget retrieval, authenticated evidence, cutoff prefix, deduplication, nullable totals/reserve/free cash/AP/previous-period analysis, isolation and coverage.
- `faros-app/resources/views/workspace/pages/cash-consolidation.blade.php`: four KPI, nine tabs, horizontal filters, company table/total, incomplete accounts, same-source donut/legend, insights/top three and expandable account provenance.
- `faros-app/public/css/cash-consolidation.css`: scoped Green Premium proportions and responsive table/card layout.
- `faros-app/public/js/cash-consolidation.js`: native GET/filter loading/reset and accessible local account expansion; no financial API.

Tests: new `CashConsolidationTest.php` (22 cases). Task-specific scripts, docs, preimages/patch/manifest and screenshots are listed in `docs/evidence/wc-consolidation/2026-11-22/manifest.json`.

No schema changes: all 33 existing migrations retained, 0 new migrations/tables/columns. Existing relationship diagram and in-memory dictionary are in architecture report. Reuses current approval/source/security/statement engine without changing WC forecast, funding, reserve policy, Bank/AR/AP matching or SAP writes.

## C. Quality assurance

**32 unique latest focused tests / 313 assertions PASS**: 22 new consolidation cases plus 10 directly related existing cases. Authoritative case IDs and completed-run provenance: `test-results.json`; raw JUnit/logs retained. The tests cover all requested scenarios through authorized company/account selection, all banks of a selected company, missing/null/zero/negative bank evidence, covered and unsupported cutoff, same-currency sums, consistent chart/KPI/table, equivalent overlapping statements, transfers, permissions, source masking/provenance, no SAP requests or finance writes, draft/missing/explicit-zero approved reserve, context isolation/POST guards, eight-tab regression, 13 configured synthetic entities and previous-period analysis. Related existing cases verify strict historical cutoff, duplicate bank-GL guard, tampered approval/source versions, three-actor budget, immutable report/export, missing-reserve funding and global source negatives. Test fixtures are Testing-only and rolled back, not operational data.

Completed runs: initial20 setup errors/0assertions (incorrect nonstatic facade invocation, corrected); interrupted second run excluded due concurrent independent Bank GL tests; third9cases/one boundary-fixture error; fourth10cases/one count-assertion scope error; focused15cases/two assertions corrected; corrected2cases/17assertions PASS. Latest per-case merge replaces failures without hiding initial evidence. Transfer fixture opening was corrected to the actual preceding900000 rather than bypassing the boundary guard. Finance preservation counts use raw DB counts to avoid comparing scoped and unscoped populations. Valid historical prefix correctly proved −25% in a fixture; missing previous coverage is tested separately. Malformed `company_ids` again yields409, preserving the existing negative test.

**27 actual browser checks PASS**, including native company/account/date filters, unavailable currency, masked detail, original cutoff tab, default-all return, eight other operational tab responses, denied company and responsive overflow/header separation. Six captures at1672/1280/1024/390 plus lower mobile and final typography captures. [Required screenshot](../../ui-reference/verification/faros_ringkasan_konsolidasi_actual.png). No browser JS exceptions in final run. Initial detail-navigation failure retained and fixed locally.

Actual SELECT-only read: 15November0/2 validated accounts, balance/reserve/free cash null. 31October1/2 validated, known subtotal **IDR64,154,337.38**, reserve/free cash null. Earlier statement is shown separately on15November. Local cold/warm reader observations0.373/0.157seconds, not a Production/60-account SLA. `Http::preventStrayRequests` on actual CLI read and `Http::assertNothingSent` in tests support no SAP calls; no runtime SAP transport or business mutation exists in this reader.

Protected102file baseline:100unchanged;2changes attributed to a concurrent independent Bank GL opening task (`BankBalanceOverview.php`, `BankGlOpeningEvidence.php`). No owned edit or rollback of those files. All existing Working Capital services, source/security policies, migrations, canonical UAT and Bank/AR/AP engines are unchanged by this task. Main actual finance row counts are compared before/after separately. Normal auth/source/view audit appends are expected; no financial records are created by reading Ringkasan.

## D. Visual verification

The reference is content-only1672×941. Required actual screenshot is full authenticated desktop1672×941 with original shell; additional unscaled content-aligned1672×941 crop from a1940×997 browser supports fair comparison. KPI height106, nine tabs, filter39, scope36, main≈1024/599columns and composition242 closely follow the reference. Existing typography/icons/skyline and real data sparsity remain explicit differences. No exact pixel-identity or fabricated similarity score. See [visual report](wc-consolidation-visual-20261122.md).

## E. Final result, limits and rollback

Implemented and technically verified locally. Management can inspect all permitted configured companies' bank positions, coverage and source drill-downs. Missing bank evidence, missing reserve and incomplete AP plan block final/sufficiency claims. Currency remains separate. Daily statement-prefix positions do not create a new approved reserve or change the existing Sunday budget workflow. Bank-document validation remains distinct from unassessed GL reconciliation and formal consolidated financial reporting.

Remaining data work: configure other actual companies/accounts, import/validate/approve bank statements covering the desired cutoff, and establish approved minimum cash / next-week plans. No current report certifies all13 real companies/60 real bank accounts, SAP live connectivity, official business UAT or a Production deployment. Gmail's previously deferred configuration is unrelated and unchanged.

Rollback restores only owned manifest hunks/preimages and removes unreferenced new read assets; retain all finance/source/audit history and existing migrations. Preserve shared/concurrent Bank GL changes. Source-before/source-after ZIP and owned patch are review artifacts, not instructions to restore entire shared files blindly. Main web/workers retained; task-owned browser is logged out/closed at final handover. See final preservation/audit/completion evidence for exact IDs and hashes.
