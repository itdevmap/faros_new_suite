> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard Bank Difference — 23 November 2026

User requested actual verification because date advice did not make the result visible. Scope/ownership/rollback recorded before runtime edits in BANK_GL_VISIBILITY_SCOPE_20261123.md. Existing phase only; no Production deployment or new gate. Normal authorized account used in an owned incognito browser, password via hidden stdin; never stored in scripts/artifacts.

## Actual cause and change

Bank-to-GL already displayed bank=GL Rp64,154,337.38 and closing difference Rp0 for account ****5454/cutoff31October. The financial Dashboard instead gated Bank Difference behind whole-scope Working Capital bank-balance completeness. Missing account2 concealed the valid pair; moreover that gate required balanced GL, so it also suppressed a proven nonzero difference.

New `DashboardBankDifference` reuses `BankBalanceOverview` and exact-date approved bank/GL pairs. Complete total and display subtotal are separate: `total` stays null unless every eligible account is paired; `value` can show a clearly labeled partial subtotal. Same currency only; shared COA rows excluded from individual pairs; missing balances never become zero. Latest source publication is selected by signed sequence and authenticated again by the original overview/projection/opening proof. All-member reports/bank view/statement rights precede reads. Source/company/environment/CompanyDB/date isolation retained. No old-date fallback. Fresh source-version/staleness checks remain.

Five runtime paths:

- New `app/Services/Reconciliation/DashboardBankDifference.php` (display-only aggregate, exact-date drill, sanitized signed read audit).
- `app/Support/OperationalDashboard.php` (operational bank display consumes that aggregate; original report/cash/closing evidence remains separate).
- `app/Support/DashboardPage.php` (coverage/date/preparing note).
- `resources/views/workspace/pages/dashboard.blade.php` (explicit Parsial badge and direct exact-account/date Bank-to-GL link).
- `app/Http/Controllers/ManagementReportController.php` (only web GET overview has60-second execution budget after actual concurrent cold-source preparation hit the original30-second deadline; CLI, details, captures/POST/approval and global PHP configuration unchanged).

No Bank/GL calculator, statement parser, allocation/approval state, AR/AP engine, WC financial engine, permissions, routes, tables or migrations changed.33existing migrations inspected. Git unavailable; preimages, SHA256 manifest and contextual diffs provide rollback evidence. Independent source-context/WC and earlier period-filter deliveries preserved.

```mermaid
flowchart LR
 U[Authorized Dashboard GET cutoff] --> S[Exact company/source/currency namespace]
 S --> P[Authenticated current snapshot and original overview]
 P --> B[Same-date approved bank and GL pairs]
 B --> N[Nullable whole total and labeled partial value]
 N --> K[Existing premium KPI]
 K --> D[Same-account/date Bank-to-GL]
```

## Verification

Canonical evidence: `docs/evidence/bank-gl-visibility/2026-11-23/`. Final merged test-results.json gives unique completed cases/assertions; browser/checks.json gives actual normal-login native UI outcomes. Actual.json records full finance/source/security fingerprints unchanged across reads, authenticated new read events and zero external HTTP requests. Retained actual bank259transactions/223allocations/5cases/5snapshots,10AR/4APruns; no new financial rows or analysis/sync jobs. Existing display-only projection warmer may be queued on cache miss; no SAP access or financial authority comes from its progress.

Actual source/currency Testing/IDR:

| Cut-off | Display | Whole total | Coverage |
|---|---:|---:|---|
|31October2026|0.0000|null|1/2paired, Parsial|
|18November2026|null|null|0/2paired, no October fallback|

Actual browser verifies card value/coverage, native card click, exact Bank-to-GL balances, native GET period change, November unavailability,390px overflow and foreign-environment rejection. Desktop/mobile screenshots visually inspected. Green Premium layout retained, no theme or new financial action.

**26 unique latest focused backend cases / 303 assertions PASS; 7 actual authenticated browser checks PASS.** Unique results merged by class/method across initial22cases(4failed), corrected12cases(1failed), final2cases(1failed) and final2-named3case run(all passed). Final XML names/provenance are in test-results.json; overlap is not counted twice. Covers the original overview, Dashboard operational period/security, canonical preview/operational contract, new partial/nonzero/missing/stale/revoked/currency/source/shared-COA rules, cold-preparation state and exact native drill. PHP lint passed modified PHP runtime paths. No unrelated application sweep.

Screenshots: browser/dashboard-final-desktop.png, dashboard-verified-mobile.png and bank-to-gl-verified-desktop.png. These are normal-login retained SMA actual data, not component-only or synthetic previews. Earlier intermediate screenshots/errors are retained separately. Existing large-source authentication remains substantial work; scoped60-second web overview budget is explicitly a deadline adjustment, not a claimed speed optimization or concurrency SLA.

Provenance: initial four new positive tests returned null because the original projection deliberately defers cold builds. Tests now explicitly warm authenticated fixture projections and separately prove PREPARING/null until a new build completes. Cold test's queue default initially sync (worker-required), corrected to database with Queue.fake; mocked fixture sync requests were reset after snapshot setup before asserting no outbound requests during the actual read. Initial actual browser period submit hit PHP30-second timeout during concurrent warming; checks-initial.json/initial-native-period-500.png retained, then scoped web overview budget increased to60 and browser rerun. Missing bank evidence is not labeled as merely waiting for GL. No failed/intermediate run counted as passing.

## Operations and limits

Guide: `docs/guides/BANK_DIFFERENCE_DASHBOARD.md`. Whole-company difference still unknown until account2has a valid same-date statement. November bank balances remain absent. Partial zero is not full reconciliation; matched/approval/WC readiness are separate. Cold cache needs an available existing reconciliation worker and a subsequent reload; no fake zero/progress completion. Larger scopes and10-user load are not performance certified; the larger GET budget prevents the observed premature timeout without relaxing proof checks. No canonical business UAT update.

Audit: reports.bank_difference_viewed binds environment, status, paired/account counts and balance date only, no customer data or credentials. Engineering completion binds manifest and technical evidence. Existing web/workers retained; own incognito browser logged out/closed after QA. No real finance, SAP or Production mutation.

Rollback: compare current hashes then remove new service and restore owned support/view/controller hunks only. Preserve all immutable financial/audit/private proof files and independent work. No DB rollback or migration. Already authorized scope completed; no repeat approval gate.
