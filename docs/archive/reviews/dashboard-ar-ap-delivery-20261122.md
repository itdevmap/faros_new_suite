> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard AR/AP integration — 22 November 2026

Dashboard now uses the same authenticated current/native AR/AP portfolios as the repaired reconciliation modules. Previous operational KPI/progress came exclusively from legacy approved whole-control ManagementReports evidence, which remains unknown without a valid review/control. Thus current native balances were available in AR/AP but not surfaced on Dashboard. Main Dashboard may initially show Bank Command Center, while its Cash & Reports tab uses the canonical financial overview; both entry paths now share a view-only AR/AP summary.

## Changes and relationships

`DashboardDocumentPortfolio` reads authorized active company/source/environment/currency/cutoff scope, selects current covering source publication and latest analysis by signed request sequence, and reuses ArAnalysis/ApAnalysis verification plus signed portfolio indexes. Full source/version/code/manifest/index authentication remains mandatory. It never calls Service Layer, runs synchronization, queues analysis, creates allocations or changes approval. Exact Decimal amounts are aggregated from existing native portfolios; matching counts come from authenticated scalar indexes. Source snapshots → signed AR/AP runs/portfolio → Dashboard-only presentation/drill-through. No new database relationship/schema/table/migration;32migrations/72tables preserved.

Missing/newer pending/invalid/stale analysis never falls back to an older successful run or legacy amount when the enhanced module is enabled. All selected member permissions required; a revoked/foreign member yields no rows or proof IDs. CompanyDB/native key collisions remain isolated by source and run identity. Currency and a common extraction date are required for totals; multi-source extraction-date mismatch produces unavailable totals. Native balance/aging unknowns retain null final totals, with explicit known subtotal labels. Cancellation, DP, installment, historical settlement and forecasting algorithms are unchanged.

OperationalDashboard substitutes authenticated AR/AP native values/progress only in the live presentation; DashboardPage labels the extraction basis. ManagementReportController preserves source context, aligns an unspecified initial period to available source cutoff, and honors explicit requested periods. Source/currency/cutoff/native-basis drill-through preserved. Financial period form and details/alerts/activity links retain monitoring=0, fixing their previous accidental switch to Bank monitoring when the feature is enabled. BankMatchingController adds the shared panels only for Dashboard, and maps explicit cutoff to monitoring period end. Bank Command Center accessed within the Bank menu remains unchanged.

```mermaid
flowchart LR
 S[Authenticated SAP snapshot] --> AR[Existing signed AR run and portfolio]
 S --> AP[Existing signed AP run and portfolio]
 AR --> V[View-only Dashboard portfolio verification]
 AP --> V
 V --> D[Financial Dashboard and monitoring panels]
 D --> L[Same source/currency/cutoff AR and AP drill-through]
 H[Existing approved historical reviews] --> R[Immutable management reporting and closing evidence]
 B[Independent Bank and approved cash planning evidence] --> W[Existing cash forecast and budget]
```

View dictionary: `amount`/`overdue` are nullable final totals within selected captured invoice scope; `display_amount`/`display_overdue` permit explicitly labeled known subtotals only when selected sources/date/currency are fully authenticated; `unknown` and `unknown_due` remain distinct from zero. `scope_complete` means all configured selected sources have current verified runs at a comparable extraction date, not full company-ledger/IR/closing completeness. `done`/`partial_matches` are source matching categories, independent of native settled status and approval. `runs` stores only proof IDs/source/company references; no partner names in this Dashboard summary. Disabled enhanced modules retain the original approved-control Dashboard basis and do not read the new portfolio bridge.

New shared Blade partial and scoped mint CSS show outstanding/overdue/next7days, aging disclosure and matching/source coverage. Existing logo/sidebar/lighthouse/skyline/fonts/components retained. Main canonical Dashboard Bank/WC/closing calculations and immutable ManagementReports are not changed. Portfolio due dates do not become cash forecasts or approved budget.

## Actual source verification

SMA/company1/source1/version3/Testing/IDR, unchanged source snapshot `a34a0cf2-8453-4c0a-b5e9-405a15e29026`, captured21November2026 23:42:43WIB, document cutoff18November. AR run `34a22f5e-e36e-4796-aed4-057a6a4d3836`; AP run `0b285669-cd18-4f68-8931-078d9f212490`. Both fresh authenticated; no new source or analysis run needed.

| Dashboard indicator | AR | AP |
|---|---:|---:|
| Outstanding |1881500251.9400 /250positive invoices|277061257.0000 /45positive invoices|
| Overdue |709779031.2800 /120invoices|30166107.0000 /7invoices|
| Due Soon next7days |55546281.3000 /14invoices|28343874.0000 /13invoices|
| Source matched /population |631 /1172|159 /328|

Runtime independently compared both Dashboard summaries with actual ArWorkspace/ApWorkspace native open/overdue/aging/counts/matching: identical. Initial scoped management+Dashboard computation1777ms in this diagnostic; not a P95/15k/10user certification. Closing ready remains0; missing Bank closing/forecast evidence remains unknown. [Runtime evidence](../../evidence/dashboard-ar-ap/2026-11-22/runtime.json).

## Validation, boundaries and rollback

Focused test logs/JUnit, browser checks/screenshots, SHA preimages/protected-file checks, original finance/security preservation and full audit-chain checks are recorded under docs/evidence/dashboard-ar-ap/2026-11-22. Test counts/final outcomes are recorded in test-results.json after completion; initial failing fixture assertions are retained, not hidden. First new-suite issues were fixture-local: a global historical Testing case count mistakenly expected0 and a second synthetic source omitted its fake credential configuration. Both fixed in tests; no actual account/role/source change.

Final validation includes24tests/309assertions PASS, followed by14affected fallback/HTTP tests/213assertions PASS (13overlap, one new disabled-feature negative), plus a focused monitoring cutoff rerun. Latest per-case merge yields25unique passing cases; exact latest assertion count/provenance is in test-results.json. Tests cover native AR/AP equality with workspace, closed/open DP/unknown due, missing currency/cutoff/source, pending runs, revoked/source-version checks, twoCompanyDB same native keys, extraction-date mismatch, disabled-feature fallback, actual view routes, no financial/SAP mutation, historical approval totals/revision dedup and immutable report behavior. No full unrelated application sweep.

Browser evidence:10actualHTTP checks PASS, both pages at5viewports each PASS, and4native period/source/environment controls PASS. Screenshots at1672/1280 and mobile390visually inspected; no horizontal page/metric overflow or panel overlap. [Desktop financial](../../evidence/dashboard-ar-ap/2026-11-22/browser/finance-1672.png), [mobile monitoring](../../evidence/dashboard-ar-ap/2026-11-22/browser/monitor-390.png), [checks](../../evidence/dashboard-ar-ap/2026-11-22/browser-checks.json), [controls](../../evidence/dashboard-ar-ap/2026-11-22/browser-controls.json).

Preservation verified: actual5cases/5snapshots/223Bankallocations,9ARruns/3APruns, zeroAR/APclaims/settlements/tasks/cash plans/management captures/jobs unchanged. All5Bankcase and3APhistory signatures and current AR/AP runs authenticate; role/company grants fingerprints unchanged.92existing financial-engine/migration/security/report/UAT files protected against byte changes. Existing web and managed reconciliation/SAP workers remain healthy; no worker reload needed for this view-only bridge. Full local/Testing audit-chain evidence is retained. [Preservation](../../evidence/dashboard-ar-ap/2026-11-22/preservation.json).

Actual read-only browser checks compare both Dashboard routes, native values, uncovered cutoff and alternate currency unknowns, module outstanding/overdue/soon counts, same-source drill-through, period mode and responsive panel geometry. Existing source/finance/report history and canonical UAT are protected. Original monetary engines/approval/permissions/ManagementReports/WorkingCapital bytes unchanged. No financial mutation, SAP write, schema change or Production deployment. User-authorized Dashboard implementation, no repeated phase approval gate.

Limits: only actual SMA Testing configured; source coverage is captured invoice portfolio rather than full-company ledger. AR541historical balances/AP169historical balances and146APpayment residuals remain unproved; source completeness/official reports/12additional real company inputs and Gmail pending decisions retained. Full ledger/13company/P95/business UAT certification not claimed. Bank/forecast/closing unknowns need their own independent evidence.

Manual: [Dashboard AR/AP analysis](../guides/dashboard-ar-ap-analysis.md). Rollback: restore only owned current-hash-checked deltas from task preimages/patch, preserve all signed/source/finance/report/audit history. No migrations to reverse. New CSS/service/partial can be removed only with their owning Dashboard references reverted. Browser owns an isolated incognito profile and is logged out/closed after final evidence; original web/workers retained.
