> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Scope dampak B1-B8 sudah dijalankan; final regression mencakup 30 topik. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 02 — Dependency and impact matrix

PHASE A changes documentation only. This matrix defines focused regression for future approved slices, not authority to run all modules or mutate finance now.

```mermaid
flowchart LR
 Source[Company + source + environment + CompanyDB] --> Intake[Import and row inventory]
 Source --> Sync[Period SAP snapshots]
 Intake --> Statement[Validation and statement approval]
 Statement --> Tx[Existing canonical bank transactions]
 Sync --> Evidence[Verified financial projection]
 Tx --> Candidates[Candidate graph + current match status]
 Evidence --> Candidates
 Candidates --> Reservations[Provisional allocation reservations]
 Reservations --> Workflow[Existing case review and approval]
 Workflow --> Snap[Immutable allocations and snapshot]
 Snap --> BankReport[Bank reports and Dashboard]
 Evidence --> ARAP[Shared AR/AP settlement]
 ARAP --> WC[Existing Working Capital]
 Snap --> WC
 Candidates --> Tasks[Command Center and exception tasks]
 RBAC[AccessControl + source revision + audit] --> Workflow
 RBAC --> Tasks
```

| Slice | Changed menu / primary owners | Direct consumers affected | Required focused checks |
|---|---|---|---|
| B1 row ledger | Rekening Koran; Intake/Parsing/validation | Bank transaction eligibility, statement history/review/download | raw↔record identity, 1.000 = 990+10 accounting, no zero for invalid, duplicate/overlap, scan/source/permission, retries and existing approval preserved |
| B2 source contracts/index | SAP & Sync; SnapshotEvidence/projection | Bank and AR/AP; raw-reader WC/Reports/Holding only if adapter changes | metadata types, GET-only, namespace/version/cutoff, tamper unused fields, missing/cancelled history, bounded memory; no unverified DP credit support |
| B3 matching/recommendations | Rekonsiliasi Bank; bank engine/controller/jobs | Existing allocation workflow/transfer, audit | ±7 inclusive boundaries and cutoff; strong reference/unique candidate; payment+JE dedupe, residual/existing allocation, concurrent jobs, reservation release |
| B4 Command Center | Bank tabs + Dashboard monitoring | Statement coverage, task assignment, global source selection | allowed companies only; source-global filters, daily/monthly union, unknown schedule, persisted task aging, server filters/paging, actions retain context |
| B5 individual/batch workflow | Approval tabs for Bank, later AR/AP | Snapshots, audit, report exports, WC actual | per-item eligibility/permission/version, approval threshold/SoD, idempotency, mixed-batch outcomes, signed snapshot immutability |
| B6 AR/AP relationships | AR/AP separated existing menus | Outstanding/aging/planning, bank evidence links, reports | source allocation/application dates, cancellation/DP/credit/withholding, economic identity, no bank-matched→settled shortcut |
| B7 WC integration | WC read adapters only if necessary | Cut-off/Budget Mingguan/Budget vs Actual/AR/AP plan/Forecast/Funding | null vs zero, approved baseline vs reforecast, actual classifications, no duplicate cash, intercompany elimination and both-company rights |
| B8 performance and closure | Affected queries/jobs and shared shell | Screens that actually reuse changed dependencies | 15k transactions/month, 10 independent sessions, permitted 13/60 synthetic scope, RSS/query/latency; full final regression only after all slices and concrete dependency coverage |

## Explicit source and UI boundaries

Global source selection applies to all modules in the same browser session today. Command Center default follows that selection. To consolidate permitted companies, use existing all-company FAROS environment context; each row retains exact SAP source identity. Do not silently bypass source scopes, combine Testing/Production, or make each tab hold a hidden independent source. Cross-source consolidation requires reviewed query authorization, not `withoutGlobalScope()` as a shortcut.

Do not use Command Center filtered-view counts as global company totals without showing denominator/coverage. Reports and WC retain separate permissions, source evidence and approved classifications. An optional menu link never grants query rights. Configuration Admin remains distinct from Finance.

## Parallel change and rollback rule

Use [source manifests](../../faros-v2/evidence/source-inventory-before.json) to compare at implementation start, read latest logs and migration state again, and claim exact file ownership per slice. Stop the affected file if another writer has changed its contract. Do not restore this baseline over later work. Existing tests/history/UAT JSON and actual browser/worker state are outside this audit's ownership.
