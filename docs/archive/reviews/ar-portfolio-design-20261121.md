> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR portfolio design and impact - 21 November 2026

The previous dashboard mixed two distinct questions: what SAP's invoice balances are at extraction, and which historical applications FAROS has proved at its cutoff. Historical/IR incompleteness suppressed valid current invoice balances, due-date analysis and aging. This enhancement adds a separate operational source-extraction portfolio and makes it the default AR presentation. The strict settlement result remains unchanged and selectable. No SAP business write, financial approval or cash forecast is created by displaying source invoice balances.

| Component | Action | Dependencies and risk |
|---|---|---|
| SnapshotEvidence | REUSE | Full original rows/HMAC/namespace/currency/period authentication retained |
| FinancialEvidenceProjection | EXTEND SAFELY | Retain NumberOfInstallments and minimal installment identity/date/total/paid fields after original authentication; AP logic ignores these additional fields |
| ArPortfolio | ADD NEW | Native currency total/paid/open at capture time, cancellation/DP/invalid amount guards, installment aging and due-date schedule |
| ArAnalysis | EXTEND SAFELY | Include ArPortfolio in engine fingerprint, signed encrypted per-document portfolio and signed result-id portfolio index; original INDEX/hash format unchanged so immutable old history remains verifiable with fresh=false |
| ArPortfolioView | ADD NEW | Validate membership in authenticated run manifest, decrypt once/run and project signed fields through materialized MySQL8 JSON_TABLE; no permanent table or DDL |
| ArWorkspace/controller | EXTEND SAFELY | Default controller basis snapshot; service legacy default cutoff for old callers. SQL source/customer/search/amount/aging/due/sort/pagination, correct portfolio totals/customer ranking/quality; preserve search basis |
| Canonical AR Blade/mint CSS | EXTEND SAFELY | Basis control, native balances/details, not-yet-due aging, four-week contractual schedule and collection drill-down; no sidebar/logo/illustration/framework change |
| Claims/workflow/Bank/AP/Working Capital | REUSE / NO CHANGE | Strict historical open remains authoritative for mutation/approval/forecast; no extra financial claims or native balances promoted to expected cash |

## Financial definitions

Snapshot basis is an invoice-document portfolio at the immutable SAP extraction timestamp, restricted to captured document window/source/environment/currency and current filters. Native local or foreign document total minus the corresponding native paid-to-date gives remaining invoice balance at extraction. Applied credits/payments are already included; never subtract them again. Original paid-to-date is not substituted into historical cutoff accounting. Negative/over-total paid, canceled/reversal, missing native amounts/currency or unproved drawn-DP gross/net contract cannot become available debt. Document closed with positive balance is a quality conflict. Canceled/reversal rows are excluded, not silently treated as paid financial settlement.

Current balance and due coverage are independent. DueDate is used even when historical UpdateDate is absent. An outstanding with missing due evidence remains a known balance with unknown aging; final overdue is withheld, not shown as zero. Days overdue compare due date to the extraction day in Asia/Jakarta. Day0 is due today, not overdue; days1-30,31-60,61-90,>90 form overdue age ranges, while future due is Not Yet Due. Due Soon is days1-7 in the future and belongs inside Not Yet Due. Contractual schedules are days0-6/7-13/14-20/21-27, not cash receipt guarantees. Collection priority orders overdue days then amount.

Multi-installment invoice aging uses each installment's remaining native total-paid and DueDate; installment identity must be unique and aggregate totals/paid match invoice header. Missing installment paid values (not exposed in older SAP versions) are unknown, never zero. A known one-installment invoice may use header remaining balance and header due. No equal/pro-rata spread is invented. An invoice can appear in multiple aging buckets but each monetary portion is counted once. Current total currency is singular; no direct currency addition. Multi-source different capture dates withhold a common-as-of total and render a source-selection warning for the detailed schedule. Invoice data outside the published window, BP journal opening amounts and unapplied CM/IP are not claimed included. Thus this is not a certified whole-company SAP Aging/GL balance.

## Data/relationships

No table/migration change:30 migrations/68tables. Existing encrypted ArDocumentResult.payload adds portfolio {as_of,basis,total,paid,open,due_date,days_overdue,state,reasons,aging,buckets,overdue,due_today,due_soon,not_due,weekly_due,installments}. ArAnalysisRun.payload adds portfolio keyed by signed result UUID. Its whole-run signed completion hash authenticates these fields; each key must belong to the already verified manifest. All original result INDEX and settlement columns remain unchanged. No migration, policy/grant change or historical overwrite. Source/customer/source IDs remain bound by existing snapshot/SQL permissions; JSON projection cannot add foreign documents.

```mermaid
flowchart LR
  Snapshot[Signed SAP snapshot] --> Native[Invoice total/paid/due/installments]
  Native --> Portfolio[Operational portfolio at extraction]
  Snapshot --> Proof[Strict historical source settlement]
  Portfolio --> Run[Signed encrypted AR analysis]
  Proof --> Run
  Run --> UI[AR basis selector / KPI / aging / collection]
  Proof --> Workflow[Existing claims and approval]
  Proof --> Forecast[Guarded Working Capital planning]
```

## Performance/security

No page-triggered full sync or row Service Layer request. Existing authorized idempotent background analysis produces the new engine run. Full run/index/source integrity remains mandatory. Native current fields are relationally projected for server-side search/filter/sort/pagination. JSON_TABLE derived relation is materialized once using a non-truncating LIMIT above input row count, avoiding optimizer merge/repeated decoding. Authenticated encrypted run payload is decoded once per run. Actual926-invoice workspace measured0.917s/576msSQL in a diagnostic call after remediation; no claim of a new15k/10-user P95 SLA.

Two actual browser attempts initially hit timeout/30s execution limit, which exposed these repeated decode issues; both were corrected before visual acceptance. CLI/native business values already agreed throughout. Tests/evidence record these failures honestly. Existing SAP read-only, immutable snapshots, source isolation and approval/Working Capital negative tests remain. No bypass via native balance display.

Primary SAP sources: [Customer Receivables Aging Report](https://help.sap.com/docs/SAP_BUSINESS_ONE/68a2e87fb29941b5bf959a184d9c6727/a8d7ac9975754253ae9aac47387f73c6.html), [OINV native fields](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/OINV.html), [Installment fields](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Document_Installments_members.html), [FP2502 installment paid exposure](https://help.sap.com/docs/SAP_BUSINESS_ONE/9b776934ab784fc2a18ef55e23eff817/70127e8f695c47a6b7bb0c9fd96c1940.html). Source behavior and capability limitations are distinguished from actual live testing. No further live SAP request or source publication needed for this cache-based enhancement.

Rollback uses only owned preimages after current SHA check, preserves prior source automation/multi-company changes, actual source/finance/audit and all immutable analysis versions; rerun normal authorized analysis for restored code if needed. New additive files may remain unused. No database reset or Production deployment.
