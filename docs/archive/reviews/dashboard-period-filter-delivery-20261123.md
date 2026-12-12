> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard period filter repair — 23 November 2026

Scope approval is the user's explicit request to repair the500after changing the period. Existing business phase and Production gates unchanged. Initial scope, ownership, acceptance and rollback were recorded before runtime edits in DASHBOARD_PERIOD_FILTER_SCOPE_20261123.md.

## Findings and implementation

The local23November01:18:25UTC log records PHP's30-second fatal timeout. Original retained-data October request took34.559seconds and7205queries. ManagementReports called CashEvidence.matched separately for each of259transactions: repeated approved statement validation, encrypted allocation proof decryption, SAP source authentication and GL projection. Larger date windows also repeated scans of the same source; original/current copies could exceed the existing memory guard.

Only two runtime files changed:

- `faros-app/app/Services/WorkingCapital/CashEvidence.php`: new report-only `matchedBatch`, bounded10000transactions. Original `matched` remains untouched. Reuses BankReconciliation.bankBatch/bankConsumedBatch and original authenticated workflow, event, snapshot, source, date, capacity and GL-line comparison gates. Invalid statement/allocation batch falls back to strict row checks, preserving valid unrelated rows. Original superseded source is fully authenticated but only metadata retained; current source rows scanned once per call. A current scan can also prove that same immutable original snapshot. Every cached source retains its date-bound check. No proof persists across calls, requests, approval mutations or source versions.
- `faros-app/app/Services/Reporting/ManagementReports.php`: consumes the batch's same signed amounts and unmatched results. Route/controller/view/theme, report schema, exports/captures, financial publishing and WC callers of the original single-row method remain intact.

```mermaid
flowchart LR
  F[Native GET period filter] --> A[Existing authorization and namespace]
  A --> R[ManagementReports transaction]
  R --> B[Call-local bank and allocation proof batch]
  B --> S[Authenticated original and current SAP evidence]
  S --> C[Same capacity, cutoff and GL comparison]
  C --> D[Existing Dashboard and reports]
```

No tables, migrations, ERD relationships, permissions, source registrations, approval policies or SAP transport changed.33existing migration files inspected; migration status inspected before editing. Git executable/repository absent; exact preimages, hashes and contextual diffs retained. Independent WC/global-source and Bank GL deliveries preserved.

## Verification and evidence

Evidence: `docs/evidence/dashboard-period-filter/2026-11-23/`. See final generated `test-results.json`, browser/checks.json and verified-*.json for exact completed results. PHP lint passed both runtime files.

**14 unique latest focused backend cases / 180 assertions PASS.** Final runtime10cases/102assertions plus4nonoverlapping Dashboard period/security cases from corrected run. Source parity, query reduction, historical approval cutoff, per-row tamper isolation, company/environment/currency/future-date rejection, source-version freshness, empty/native period filters, exact report totals, stale review refusal, service permission refusal and unchanged WC cutoff gates verified. Final XML supersedes six overlapping cases from the earlier corrected10case/147assertion run. Six initial failing cases are retained and excluded from passing totals. No unrelated full-module sweep.

Actual authenticated browser native GET submissions all return200: October15.291seconds, November2.286seconds, combined October–November18.634seconds. Seven browser checks cover those three requests,390px overflow, foreign environment/company409 and reversed-date validation redirect. Actual desktop/mobile screenshots visually inspected; canonical Green Premium UI retained. Combined range displays223/259Bank(86%),631/1172AR and159/328AP. November still borrows no October mutasi.

Fresh-process local probes: October14.045seconds/939queries; November2.095seconds/263queries; combined17.613seconds/1092queries. All three preserve original before/after finance/source/security fingerprints, including259bank transactions,223allocations,5cases/5snapshots,10AR/4APruns and no plans/management captures. Http.preventStrayRequests/assertNothingSent held. These probes replace the long-process multi-period resource artifact, and match actual browser counts.

Resource recovery changes the old false-unmatched result for two October allocations: the prior duplicate scan hit RECON_SNAPSHOT_MEMORY_BUDGET; one fully authenticated scan now fits the same guard. At31October only2historical allocations qualify; later approvals remain excluded. The combined period can display all223approved allocations. This does not change any allocation or backdate approval.

Provenance retained: first six new cases failed because fixture setup's mocked SAP requests remained in the HTTP recorder; reset the recorder after fixture construction. One setup encountered shared fake-storage interference; assigned a per-process testing storage token. Intermediate browser harness had a15-second CDP wait shorter than page loading; tool wait corrected. Intermediate expanded-range request still timed out; retained500screenshot/checks-intermediate.json, then fixed duplicate source scans. A repeated multi-period diagnostic in one long CLI process encountered resource-dependent refusals and duplicate query listeners; retained artifact explicitly superseded by isolated-process verified-*.json and actual native browser requests. No failure is counted as passing.

Audit coverage reuses authenticated reports.viewed and reports.document_portfolio_viewed. Final engineering receipt binds code/test evidence; runtime verification compares finance/source/security fingerprints and forbids external HTTP. No SAP requests or business writes, analysis/sync jobs, approval actions, fixture finance data or Production deployment on retained local data. Automated fixtures remain isolated Testing, not business UAT. Canonical UAT checklist untouched.

## Limitations, guide and rollback

User guide: `docs/guides/DASHBOARD_PERIOD_FILTER.md`. Full source authentication still costs about15–19seconds for the inspected October-containing ranges; no P95,10-user concurrency or arbitrary-size SLA claimed. Missing November bank statements, account2statement, old-cutoff AR/AP analysis and WC budget/forecast evidence remain explicit unknowns. Bank matched progress is separate from Bank-to-GL closing completeness.

Rollback only the new CashEvidence method and ManagementReports batch invocation using owned preimages/contextual diff after comparing current hashes. Preserve independent edits and immutable financial/audit records; no DB or migration rollback. Local HTTP code loads on the next request; existing web service retained and owned browser logged out/closed after QA. No additional phase approval requested because this repair was already authorized.
