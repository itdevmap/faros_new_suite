> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard Bank monitoring — delivery 22 November 2026

Implemented within existing active scope following the explicit request to analyze and fix question marks/zero transaction and matching cards. No new business phase or Production deployment.

## Root cause and behavior

1. A previous AR/AP Dashboard correction replaced Bank monitoring's default approved-statement dates with the latest SAP month (1–18 November). Actual bank evidence is 1–31 October; November correctly had zero transactions. Controller now independently defaults bank to its latest approved statement and AR/AP to authorized SAP cutoff. Explicit date/cutoff requests remain exact; an empty period offers a native link to the available approved-statement period.
2. Statement cards consumed scheduled obligation coverage. With no configured calendar, those fields are intentionally null; hiding actual documents behind `?` was misleading. Actual receipt counts now come from non-superseded validated statement documents, original file/scan/parse/validation checks and matching account/company/environment/source/currency. The received card counts documents; the missing card counts accounts without such a document. Expected/overdue obligations remain separate and visibly **Belum diatur**. Document receipt is not approval/full-period coverage/matching.

## Actual retained SMA Testing verification

| Metric | Before screenshot | After default Bank October |
|---|---|---|
| Active accounts | 2 | 2 |
| Received statement documents | ? | 1 |
| Accounts without statement | hidden by ? | 1 |
| Total bank transactions | 0, November | 259, October |
| Auto / Manual matched | 0 / 0 | 223 / 0 |
| Requires action | 0 | 36 |

Explicit November remains zero without borrowing October transactions. AR outstanding Rp1,881,500,251.94 and AP Rp277,061,257 retain snapshot cutoff18November. Two calendars still absent; no overdue obligation count can be certified. Account2 still needs a real statement; no re-upload or re-approval of account1 is required.

## Changed files

Runtime ownership:
- `faros-app/app/Http/Controllers/BankMatchingController.php`: only center date/portfolio selection.
- `faros-app/app/Services/Reconciliation/BankCommandCenter.php`: exact source account scope, fresh actual receipt read aggregate, safe period/count audit metadata and additional view data.
- `faros-app/resources/views/workspace/pages/bank-command-center.blade.php`: explicit bank period, available-period link, independent scheduled-obligation explanation, actual document counts per account and proof error feedback.
- `faros-app/resources/views/workspace/pages/bank-monitoring-kpis.blade.php`: extracted existing six-card markup with corrected counts/units; same CSS/assets/theme.

Tests: new `DashboardBankMonitoringTest.php`; updated default-date regression in `DashboardDocumentPortfolioTest.php`; one obsolete text expectation in `SmartBankMatchingV2Test.php`. Helpers: `scripts/dashboard-bank-monitoring-runtime.php`, `scripts/dashboard-bank-monitoring-component.py`. Documentation: scope/delivery report, `docs/architecture/DASHBOARD_BANK_MONITORING.md`, `docs/guides/DASHBOARD_BANK_MONITORING.md`, additive CURRENT_PHASE/DECISION_LOG/HANDOVER_LOG entries. Exact owned path hashes and preimages in evidence manifest. No routes, auth, matching engines, allocation/approval publisher, SAP transport, queue, CSS or other module implementation changed.

## Focused tests and evidence

Evidence directory `docs/evidence/dashboard-bank-monitoring/2026-11-22/`:
- **21 unique latest backend cases / 210 assertions PASS**, merged by class/method across recorded runs in `test-results.json`. Includes receipt availability without calendar, partial-month obligation negative, received document exclusion on proof failure, empty manual period, second missing account, environment/source/company revocation, signed monitoring cache refresh after state change and statement approval, state/task replay rejection, matching workspace and AR/AP/default/explicit-date regressions.
- Initial new route fixtures omitted operational mode and rendered preview:2failed assertions, corrected. Intermediate18case run had17pass/1obsolete caption failure because its PHP process had already loaded the old expectation; final9case run85assertions passes new page tests and corrected caption plus receipt/calendar/cache/workspace regressions. Failed XML retained; latest merge has no unresolved failure. No fabricated single-run21case claim.
- `actual.json`: actual guarded local read PASS; all selected finance/security fingerprints and counts preserved across reads, three new read audit events authenticated. No live SAP request permitted by helper. Existing5cases/5snapshots/223allocations/10ARruns/4APruns/259bank transactions retained.
- `component-checks.json`:3 native Chrome checks PASS (actual six values; no document overflow at1672/390). Desktop/mobile images visually inspected. **Screenshots are server-rendered Blade KPI component previews from actual retained data, not full authenticated Dashboard screenshots.** No full-page or SPA browser certification claimed; Laravel feature routes exercised the actual page and link render.
- PHP lint passes both modified PHP runtime files. Existing33migration status inspected; no migration/schema/ERD-table change. Architecture diagram describes existing relations/read flow only.

## Audit, operations and rollback

Existing signed `bank.command_center_viewed` is extended using allowed metadata fields only; read events authenticate. No financial/source/role/approval/config mutation or SAP request/write. Existing web and managed SAP/reconciliation workers retained; no reload needed for these HTTP read paths. Canonical business UAT checklist unchanged; technical fixtures do not certify user/business UAT.

User operation: open `/dashboard?mode=operational`, retain SMA Testing source, Ctrl+F5. Inspect bank period1–31October and counts above. Explicit November users can click available-period link. A real statement for second account and explicitly configured official receipt calendars remain data/configuration work.

Rollback only owned hunks using preimages and `owned-changes.patch`, after comparing current hashes. Preserve concurrent Working Capital, Bank GL opening, signed histories and all populated data. Git unavailable; no git commit claim. No repeated implementation approval gate; user visual/business review remains available without changing UAT status automatically.
