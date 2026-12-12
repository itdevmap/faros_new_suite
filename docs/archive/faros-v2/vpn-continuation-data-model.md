> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Data model — VPN continuation, 19 November 2026

No new financial tables or columns. Additive migrations 000024 and 000025 add three monitoring indexes. Both local and Testing advance from 26 to 28 migrations; table count remains 64. Existing immutable snapshots, source namespaces, reservation limits and append-only audit remain authoritative.

```mermaid
erDiagram
    SAP_DATA_SOURCES ||--o{ SAP_METADATA_CONTRACTS : verifies_schema
    SAP_DATA_SOURCES ||--o{ SAP_SYNC_RUNS : reads_only
    SAP_SYNC_RUNS ||--o| SAP_SNAPSHOTS : publishes_atomically
    SAP_SNAPSHOTS ||--o{ SAP_SNAPSHOT_ROWS : encrypts_original_records
    BANK_STATEMENTS ||--o| APPROVED_STATEMENT_SNAPSHOTS : approved_source
    APPROVED_STATEMENT_SNAPSHOTS ||--o{ BANK_TRANSACTIONS : canonical_origin
    APPROVED_STATEMENT_SNAPSHOTS ||--o{ STATEMENT_TRANSACTION_LINKS : source_rows
    BANK_TRANSACTIONS ||--o{ STATEMENT_TRANSACTION_LINKS : canonical_provenance
    BANK_TRANSACTIONS ||--o| BANK_MATCH_CURRENT : current_signed_state
    BANK_MATCHING_RUNS ||--o{ BANK_MATCH_RESULTS : recommendations
    BANK_MATCH_RESULTS ||--o{ BANK_MATCH_CANDIDATES : immutable_ranked_evidence
    BANK_MATCH_RESULTS ||--o| RECONCILIATION_TASKS : human_review
    RECONCILIATION_CASES ||--o{ BANK_ALLOCATION_RESERVATIONS : draft_capacity
    RECONCILIATION_CASES ||--o| RECONCILIATION_SNAPSHOTS : approved_only
    RECONCILIATION_SNAPSHOTS ||--o{ BANK_ALLOCATIONS : final_only
```

## Additional source families

| SAP family | Immutable source key | Window field | FAROS storage and meaning |
|---|---|---|---|
| DownPayments | DocEntry | DocDate | Existing encrypted snapshot rows, object_type DownPayments; source evidence only |
| PurchaseDownPayments | DocEntry | DocDate | Existing encrypted snapshot rows, object_type PurchaseDownPayments; source evidence only |
| Deposits | AbsEntry | DepositDate | Existing encrypted snapshot rows, object_type Deposits; source evidence only |

Keys and date fields were observed in real SMA metadata and GET responses. Empty complete collections remain empty; they are not invented documents. All existing company_id/source_id/environment/CompanyDB/source-version, per-row version hash, snapshot content hash and signed publication checks remain. Production business access is still refused by the SAP client.

The bounded Deposits read projection retains AbsEntry, DepositDate, DepositType, DepositAccount, AllocationAccount, DepositCurrency, DocRate, TotalLC/FC/SC and CheckLines/CreditLines/BOELines when present. It supplies no defaults and is built only after authenticating each complete original row. Field existence does not prove settlement, historical opening or reversal semantics. Unsupported drawn advances remain unknown/quarantined in AR/AP.

## Index dictionary

| Migration | Table | Name | Ordered columns |
|---|---|---|---|
| 000024 | bank_transactions | v2_bank_tx_account_window | bank_account_id, environment, transaction_date, company_id |
| 000024 | reconciliation_tasks | v2_task_account_priority | bank_account_id, environment, priority, state, bank_transaction_id |
| 000025 | reconciliation_tasks | v2_task_monitor_order | environment, priority, opened_at, id |

The wide default queue uses the last index for ordered paging after the exact count is resolved. Selective assignee/state/aging/candidate/amount filters retain the optimizer's choice. All company/account/environment/date predicates remain in the actual query. High sorts before Normal; id breaks timestamp ties. Rollback removes the owned query hint before dropping its index, and never drops populated financial tables.

## Signed monitoring files

Schema v3 state/transaction aggregates, exact-filter task pagination counts and activity selections live in private file cache, not financial tables. Every cache binds runtime/database, current authorized account/source/version scope, relevant query/period, signed event epoch, age and HMAC. Maximum age is 60 seconds. State and statement approval epochs invalidate transaction aggregates; task and statement epochs invalidate exact-filter task counts; five activity action epochs invalidate activity selection. Original selected task rows and original activity events are authenticated fresh on every read. Cold builders serialize with per-scope locks. Financial create/accept/submit/review/approve never consume cached balances or capacity.

Manual candidate review reuses the existing draft case, reservation and approval relations. Its signed `matching.manual_review_linked` audit event binds the case checksum to the original immutable result/candidate IDs and reason MANUAL_REFERENCE_REVIEW. It neither changes auto eligibility nor publishes a final allocation.

The latest-proof helper selects MAX(sequence) per immutable entity, then authenticates the complete selected event and current row. Cold date reads are bounded by primary-key chunks already derived from authenticated authorized state. Neither optimization changes the signature or financial decision contract.
