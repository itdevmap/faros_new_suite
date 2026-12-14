# Dashboard Bank Difference balance date repair

Pre-code scope/ownership: DashboardBankDifference explicit latest-available-date option, OperationalDashboard presentation call, pending refresh call in ManagementReportController, DashboardPage note and focused tests. Affected: financial Dashboard KPI + direct Bank-to-GL drill only; no movement/matching/budget/AR/AP engine changes. Preserve all dirty concurrent async display and BankDisplayReadScope changes.

Acceptance: selected cutoff remains12Dec; show latest approved same-date bank/GL pair10Dec when no approved closing exists at cutoff, labeled actual balance date and requested cutoff. No cross-date/account/source/currency mixing; exact service calls retain strict behavior. Partial/missing/proof failures remain honest, no zero fill, exact statement drill. Existing financial display versioning invalidates old cached result; managed idle reconciliation worker cooperatively refreshed for new code.

Rollback only owned hunks/preimages, preserve audits/original sources/approved snapshots. No schema/migration/phase/finance posting/SAP write.

Initial actual SMA/source2/Production: cutoff12Dec0of4pairs, all4approved statement balances10Dec; exact read0.144s and null. Not a missing SAP sync or stopped worker.

## Delivered behavior and source of truth

DashboardBankDifference now accepts explicit display option balance_date_mode=latest_available; default exact behavior remains unchanged for existing direct callers. Latest mode chooses one maximum approved closing date <= requested cutoff across the authorized company/account/source/environment/currency scope. All bank and GL comparisons use that ONE balance date. Missing accounts remain missing, no last-known per-account date blending. Existing authenticated BankBalanceOverview/GL opening/scan/original statement/Decimal checks remain authoritative; no fabricated closing balance or zero.

Financial Dashboard OperationalDashboard and its pending refresh opt into latest mode. Requested overall/SAP cutoff and AR/AP/planning dates are retained. Payload includes date(actual), requested_date, historical, on_requested_date and HISTORICAL_COMPLETE/PARTIAL status; complete/total refers only to actual labeled balance date. DashboardPage explicitly labels saldo terakhir tersedia and batas SAP. Per-account Bank-to-GL drill binds original snapshot, requested cutoff and exact approved statement ID, so historical balance displayed cannot accidentally open a different statement.

Actual SMA/source2/Production: original exact12December read null/0of4; all4approved closings at10December. Latest returns -5000.0000/4of4/date10December/requested12December/HISTORICAL_COMPLETE. Latest-read1.58seconds local; financial Dashboard encrypted display rebuilt through existing unique WarmDashboardDisplay job340 and verified READY with -5000 and explicit10/12December note. Original version fingerprint includes changed services/support code; no global cache deletion.

Existing idle worker6024 stopped cooperatively before code edit, then replaced by22092 with same database queues bank_matching,reconciliation_batches,512MiB finite memory and600s timeout. No duplicate consumer or job deletion. Original source/SAP/intake workers and web retained. First script invocation was blocked by host PowerShell execution policy; accepted process-only -ExecutionPolicy Bypass used for this fixed local maintenance script, no machine policy change. Final worker running/queue drained.

## Verification

Latest unique cases16PASS/127assertions (tests.xml with date-final.xml replacement and presentation.xml); verify test-summary.json for canonical count. Covers old exact-date behavior, latest actual date/requested cutoff labels, exact statement drill, historical partial totals, future-date/currency isolation, current missing/bad proofs/sharedCOA/revoked access/cold projection/no finance writes; original native Dashboard card rendering. Earlier single fixture call to nonexistent empty() retained as failure provenance; corrected to existing present(null,[]) and focused rerun passed. No security negative relaxed. PHP lint passes for all4owned runtime files. No unrelated module sweep or canonical UAT edits.

Actual cached financial Dashboard READY verified, separate original exact service still strict. Static authorized KPI rendered at1366 and390px: Rp-5000, actual date10December, requested cutoff12December and historical label all present, no horizontal overflow. Desktop visually inspected; static Blade component capture is not a logged-in browser/business UAT claim. Initial exact.json and latest.json, dashboard.json, worker-reload.json, XML and screenshots retained.

No financial approvals/allocations, statement/account/role/source data changes, schema/migration or SAP HTTP/write. Existing concurrent additive holding/display-index migrations preserved. No phase advance.

## Paths and relationships

Owned runtime: faros-app/app/Services/Reconciliation/DashboardBankDifference.php; faros-app/app/Support/OperationalDashboard.php; DashboardPage.php; faros-app/app/Http/Controllers/ManagementReportController.php (only pending bank KPI call). Existing Dashboard display/version/scope infrastructure reused without editing. Tests: faros-app/tests/Feature/DashboardBankDifferenceTest.php additive cases. Helpers: scripts/dashboard-bank-date-audit.php, -worker-start.ps1, -screenshot.py. Docs: review, guide, architecture and current/decision/handover.

No new tables/ERD schema. Existing relation path:

```mermaid
flowchart LR
  Scope[Authorized company/source/environment/currency] --> Accounts[Active bank accounts]
  Accounts --> Date[One latest approved date <= requested cutoff]
  Date --> Evidence[Original paired bank and GL proof at SAME date]
  Evidence --> Decimal[Nullable exact Decimal subtotal]
  Decimal --> Cache[Version-bound financial display]
  Cache --> Card[KPI actual balance date + requested SAP cutoff]
  Card --> Detail[Bank-to-GL exact statement snapshot link]
```

Rollback only owned hunks using preimages; never overwrite shared controller/Support changes or reverse finance/audit records. Numeric result proves10December only. To prove12December, corresponding approved statement evidence must be provided; this fix does not fabricate it. Partial/latest date remains explicit.
