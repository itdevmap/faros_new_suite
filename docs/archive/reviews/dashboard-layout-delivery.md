> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard structural parity correction - 17 November 2026

The previous UI parity delivery only matched component styling. Operational Dashboard still showed the Management Report form/table while simulation showed the accepted overview. This correction changes the default operational Ringkasan into the actual dashboard structure. Both modes now share dashboard-v3 geometry and the same KPI/card components, without loading operational-report/control/parity stylesheet overrides into the overview. Simulation code/data remain unchanged.

Default /dashboard has the same header/four KPI positions, cash-flow + progress middle row, budget/closing + alerts + activity bottom row. Report filters move behind Filter & laporan rinci -> details=1. Non-summary report tabs, immutable report reads, capture/export and history retain their existing controller/service/view paths. Newly added JS only renders local authorized JSON and interactions; no requests/mutations/providers. Exact monetary text is formatted as decimal strings, not JS floats; numeric conversion is for graph coordinates only. No dummy points/null-to-zero conversion.

OperationalDashboard presenter consumes authorized ManagementReports evidence and optionally calls existing bounded CashReportService only if every selected company has working_capital.view. No new financial engine, evidence override or database query outside those engines. It requests5weeks, latest Sunday at/before management cutoff, actual as-of management cutoff and include_provisional=false. Other data errors leave the optional WC card unknown; original Dashboard/report authorization remains mandatory. Null actual/net movement prevents actual cash/absorption; actual cash uses total independently evidenced net movement, not AR-AP alone. Budget uses baseline AR+AP; actual AR+AP is distinct. Bank progress counts proven matching; AR/AP measures complete control coverage, explicitly not invoice settlement. Activity comes only from already authenticated SLA timestamps, never raw cross-company audit.

No schema/FK/index/migration, permission grant, SAP request/write, real financial mutation or phase advancement. Existing18 applied migrations, source namespace/version isolation, approval separation, Testing opt-in, signed audit and immutable captures preserved. Source controller changes are a view branch only; formatter import/spacing normalized by Pint and business methods retained. No other module layout changed in this correction.

## Impact and verification

Focused scope: Dashboard simulation/operational, source switching, read-only WC summary and permission/unknown negatives, Management report detail/tab/capture/export access. Relevant suites: OperationalDashboardTest, PremiumUiTest, GlobalSourceTest and ManagementReportsPhase10Test. No unrelated full sweep. Final test/browser/static evidence is in docs/evidence/dashboard-layout/2026-11-17/verification-summary.json. Screenshots compare equal1366x900 viewport; mobile390 and tablet1024 also checked. QA identities/sources are synthetic Testing, retired with audit; own browser/QA servers stopped. No user source or financial approval selected by this task.

## Relationships and audit

```mermaid
flowchart LR
    Source[Global source and existing RBAC] --> Reports[ManagementReports scoped evidence]
    Reports --> Presenter[OperationalDashboard read-only presenter]
    Rights[All selected companies WC view rights] --> Cash[Existing CashReportService]
    Cash --> Presenter
    Presenter --> Overview[Shared V3 overview layout]
    Overview --> Detail[Existing detail tabs capture export and history]
```

No relational changes. Existing reports.viewed/reports rejection and action audit remain authoritative. Optional WC calculation reads existing proofs and does not capture/approve; new rendering emits no business mutation event. Signed local audit verified after tests.

## Guide, limitations and rollback

Guide: docs/guides/USER_MANUAL_DASHBOARD_LAYOUT.md. Unknown actual/budget/forecast remains Belum tersedia; empty graph is intentional without evidence. Average weekly cash flow remains unavailable without a complete actual series. Recent Activity covers report-eligible review workflows, not all uploads or SAP events. Closing readiness is scoped evidence only, not external/statutory authorization. Browser checks use empty synthetic operational sources, not live financial UAT; engine-backed nonempty numerical cases are tested separately. No Production/load certification.

Rollback only owned controller/layout/module-mount changes and new presenter/view/assets after checking intervening edits; before.zip, hashes and source.diff preserve exact deltas. Keep all records, audit, source versions, sessions, keys and migrations. Prior component-only UI_PARITY_DELIVERY is superseded for Dashboard structure by this correction; other module styling from that task remains. No new phase gate is opened.

## Final executed results

41 tests /445 assertions PASS,2:11.662,72MB. Final browser60PASS/0FAIL,6screenshots. All10 panel rectangles (header/KPIs/middle/chart/progress/bottom/budget/closing/alerts/activity) exactly match simulation at1366x900: x/y/width/height deltas0 at measured precision. Mobile390 and tablet1024 show no horizontal overflow/sidebar overlap; chart modes, table disclosure, management detail navigation, report Bank tab and SAP/FAROS/preview source transitions pass. No JS errors/provider/approval calls. Final PHP lint3/Pint3/Python syntax PASS; existing8871 login200, local audit valid,18migrations. Browser QA retired with valid audit and own processes stopped. First browser50/0 was broadened to60/0 with full-rectangle checks after wrapping long operational KPI notes. No business-negative check disabled.
