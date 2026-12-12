> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Persistence, ERD and immutable evidence

Phase B implementation record - 19 November 2026.

One additive migration: 2026_11_19_000026_create_ar_workspace_tables.php. It adds four sidecars; no existing table/migration is removed or rebuilt. Exact current schema and applied counts are in final-audit-local/testing.json. The original 28 migration hashes remain in the baseline. During development only the four empty owned Testing sidecars were rebuilt once before use to finalize their schema; actual local migration used the final schema directly. No populated original table/history was reset.

```mermaid
erDiagram
    SAP_DATA_SOURCES ||--o{ SAP_SNAPSHOTS : captures
    SAP_SNAPSHOTS ||--o{ AR_ANALYSIS_RUNS : analyzes
    USERS ||--o{ AR_ANALYSIS_RUNS : requests
    AR_ANALYSIS_RUNS ||--o{ AR_DOCUMENT_RESULTS : freezes
    AR_ANALYSIS_RUNS ||--o{ AR_ALLOCATION_CLAIMS : supports
    RECONCILIATION_CASES ||--o{ AR_ALLOCATION_CLAIMS : reserves
    RECONCILIATION_CASES ||--o{ RECONCILIATION_SNAPSHOTS : approves
    AR_DOCUMENT_RESULTS ||--o{ AR_EXCEPTION_TASKS : investigates
    USERS ||--o{ AR_EXCEPTION_TASKS : assigned
```

| Table | Main fields / relationship | Integrity and index contract |
|---|---|---|
| ar_analysis_runs | UUID; company/source/snapshot FK; environment/CompanyDB/version; actor FK; cut-off/currency; status; request/input/content hashes; encrypted payload; reason/timestamps | actor-request unique; source/date/status index; signed queue/completion; completed update and all delete denied |
| ar_document_results | UUID; run FK; family/source_key; BP hash; keyed search tokens; numeric document sort; posting/due dates; three evidence/matching/SAP dimensions; aging; nullable decimal totals/open/unapplied; applied; score; payload/index hashes; encrypted payload | run/family/key unique; status/customer/due/date indexes; signed manifest covers every row/index; UPDATE/DELETE denied |
| ar_allocation_claims | UUID; full source namespace/currency; case/run FK; invoice/payment key; mode; BP hash; decimal amount; lifecycle state/version/hash/timestamps | unique case-edge; payment supply/invoice demand indexes; signatures/frozen line checks; release is signed, DELETE denied |
| ar_exception_tasks | UUID; full source namespace; original result FK; family/key/category/priority/state; assignee FK; version; encrypted payload/hash/timestamps | source/family/key/category unique; state/priority/assignee indexes; signed changes; DELETE denied |

Financial decimals are DECIMAL(20,4). Unknown source amounts use nullable columns. Search/reference text and customer display payloads are encrypted or HMAC indexed; indexed financial metadata remains access scoped. Existing global source middleware registers new source-bearing models; child results are read only through a verified scoped run.

Analysis results are cache evidence, not approved financial snapshots. Existing approved snapshots remain immutable. A new source/cut-off/code revision creates a new analysis; it never overwrites history. Failed/queued/running states cannot be consumed as completed evidence. Finalized historical workflow still uses existing immutable reconciliation snapshot contract.

Rollback disables the feature/job dispatch and restores owned code hunks only after hash comparison. Populated sidecars, claims, tasks and audit are retained; migration down refuses populated sidecars. No SAP rollback is needed because no SAP write occurs.
