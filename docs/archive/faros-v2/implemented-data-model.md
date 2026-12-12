> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS V2 additive data model

Implementation ownership: V2 migration paths 000016-000023. All tables coexist with the original statement, SAP, financial snapshot and approval tables. No SAP schema or business document is changed. Populated evidence tables refuse destructive rollback.

```mermaid
erDiagram
    STATEMENT_PARSE_RUNS ||--o{ STATEMENT_IMPORT_ROWS : inventories
    BANK_ACCOUNTS ||--o{ STATEMENT_IMPORT_ROWS : isolates
    SAP_DATA_SOURCES ||--o{ SAP_METADATA_CONTRACTS : verifies
    SAP_DATA_SOURCES ||--o{ BANK_MATCHING_RULE_VERSIONS : configures
    SAP_SNAPSHOTS ||--o{ BANK_MATCHING_RUNS : authenticates
    BANK_ACCOUNTS ||--o{ BANK_MATCHING_RUNS : queues
    BANK_MATCHING_RUNS ||--o{ BANK_MATCH_RESULTS : evaluates
    BANK_TRANSACTIONS ||--o{ BANK_MATCH_RESULTS : retains_history
    BANK_MATCH_RESULTS ||--o{ BANK_MATCH_CANDIDATES : ranks
    BANK_TRANSACTIONS ||--o| BANK_MATCH_CURRENT : current_state
    BANK_MATCH_RESULTS ||--o{ BANK_ALLOCATION_RESERVATIONS : proposes
    RECONCILIATION_CASES ||--o{ BANK_ALLOCATION_RESERVATIONS : claims
    RECONCILIATION_SNAPSHOTS ||--o{ BANK_ALLOCATIONS : finalizes
    BANK_MATCH_RESULTS ||--o| RECONCILIATION_TASKS : opens
    BANK_ACCOUNTS ||--o{ STATEMENT_EXPECTATION_RULES : versions
    RECONCILIATION_BATCHES ||--|{ RECONCILIATION_BATCH_ITEMS : processes
    RECONCILIATION_CASES ||--o{ RECONCILIATION_BATCH_ITEMS : transitions
```

| Table | Identity / namespace | Payload and controls |
|---|---|---|
|statement_import_rows|UUID; parse run, import, company/account/source/environment/CompanyDB; unique run/source_row|Encrypted raw/normalized record; logical row and physical line range; disposition/reason; content hash and ordered signed manifest. UPDATE/DELETE denied.|
|sap_metadata_contracts|UUID; source/company/environment/CompanyDB/source version|Encrypted XML-derived type definitions; metadata/content hashes, actor/time; immutable. Type existence alone does not establish financial semantics.|
|bank_matching_rule_versions|UUID; source, monotonic version, creator/publisher|JSON weights and fixed hard constraints; hash and signed draft/publication events. Published versions immutable; independent publisher.|
|bank_matching_runs|UUID; full namespace/account, actor, source version, snapshot, generation, cutoff, request key|Pinned rule/source manifest; hash and signed queued/completed events; status/progress/error timestamps. No delete.|
|bank_match_results|UUID; run/transaction/company/source/environment|Encrypted immutable result and ordered candidate hash manifest; reason/status/count/hash. One result per run/transaction.|
|bank_match_candidates|UUID; result/economic key, rank|Encrypted document relationships, confidence components/hard constraints, residuals or manual group proposal; hash. Unique economic event per result. Immutable.|
|bank_match_current|Transaction PK; company/source/account/environment|Separate matching/workflow/origin, version, result/case/snapshot pointers; full signed state hash. Origin AUTO/MANUAL/NONE/LEGACY/UNKNOWN is explicit. No delete.|
|bank_allocation_reservations|UUID; company/source/account/environment/transaction/GL key|Decimal(20,4), currency; result/case owner, ACTIVE/RELEASED/CONVERTED, version/hash. Source/account locks protect bank and GL capacity across snapshots. No delete.|
|reconciliation_tasks|UUID; result unique, transaction/company/source/account/environment|Assignee, reason, priority, state/version, UTC opened/due/closed fields and full signed hash. No delete.|
|statement_expectation_rules|UUID; account/company/source/environment, monotonic version|Effective date, daily/monthly calendar, deadline WIB, grace days, exclusions; hash and audit. Immutable. Missing rules mean unknown coverage.|
|reconciliation_batches|UUID; actor/module/company/source/environment/CompanyDB|Encrypted ordered case/version manifest, action, request hash, total/processed/status. Signed queue/completion/interruption; no delete.|
|reconciliation_batch_items|UUID; batch/case unique|Requested case version; pending/succeeded/failed/skipped, safe reason, resulting snapshot/hash. Terminal results immutable and independently audited.|

Migration 000020 adds explicit `match_origin`; 000022 adds `(action, entity_id, sequence)`; 000023 adds `(action, sequence, company_id)` for ordered scope activity to audit evidence lookups. Original allocation/snapshot tables remain the only source of finalized financial amounts. Provisional reservations never become WC actual cash.

Encryption uses existing Laravel application keys. New V2 JSON hashes sort associative keys recursively to survive MySQL JSON ordering; existing historical financial hashes retain their original algorithm. Monitoring verifies current state against signed audit events in bounded batches inside a consistent transaction. Mutations independently revalidate source evidence and capacity.

Rollback: disable the affected server flag and stop only the owned reconciliation worker after its job. Retain populated tables, encrypted evidence and audit chain. Do not run migration reset/fresh or delete reservations to recover a job. Use checked release/return/dismiss or audited queue recovery.
