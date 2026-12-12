> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Gunakan IMPLEMENTED_DATA_MODEL.md untuk 12 tabel/26 migrasi aktual. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 03 — Multi-company / bank architecture and data dictionary

**Design only. No migration created/applied.** Current schema fact: [local dictionary/FKs/indexes](../../faros-v2/evidence/database-local.json), [migration inventory](../../faros-v2/evidence/migration-status-local.txt). Target 13 companies/60+ accounts; currently verified local active counts 1/2. CompanyDB remains a SAP source identifier, not a replacement FAROS database.

## Existing relationships to reuse

```mermaid
erDiagram
 companies ||--o{ sap_data_sources : has
 companies ||--o{ bank_accounts : owns
 sap_data_sources |o--o{ bank_accounts : maps
 bank_accounts ||--o{ statement_imports : receives
 statement_imports ||--o{ statement_parse_runs : parses
 statement_parse_runs ||--o| bank_statements : produces
 bank_statements ||--o| approved_statement_snapshots : approval
 approved_statement_snapshots ||--o{ statement_transaction_links : preserves
 bank_transactions ||--o{ statement_transaction_links : canonical
 bank_transactions ||--o{ bank_allocations : consumes
 sap_data_sources ||--o{ sap_snapshots : captures
 sap_snapshots ||--o{ sap_snapshot_rows : evidence
 reconciliation_cases ||--o| reconciliation_snapshots : publishes
 reconciliation_snapshots ||--o{ bank_allocations : final
```

Canonical bank transactions indirectly inherit SAP source through bank account. They do not currently carry every V2 requested field directly; they are immutable approved rows. Import/run/row provenance already exists through snapshot/transaction links. Extend by sidecar relations rather than UPDATE historical bank rows. Bank GL uses internal `ChartOfAccounts.Code`; retain formatted code as display only. Account owner/value date require authenticated source or explicit configuration; absence stays null.

## Proposed additive entities

Names below are provisional scoped migrations for PHASE B, not existing tables. Use UUID identifiers consistent with financial rows, restrictive FKs, UTC timestamps displayed WIB, financial decimal(20,4), exact currency, encrypted raw/reason text where sensitive. Store all namespace fields consistently and recheck against parent FK relations in services; individual FKs alone do not prove cross-field namespace equality.

| Table / lifecycle | Minimum fields and keys | Purpose / indexing |
|---|---|---|
| `statement_import_rows` / immutable per parse attempt | UUID id PK; import_id/run_id FKs; company_id/account_id/env; nullable source_id and captured CompanyDB; record ordinal, physical start/end lines, record_kind, disposition, nullable normalized fields/value_date, encrypted raw cells, source/record hashes, reason code, duplicate_of_row_id/canonical_tx_id nullable | Unique(run_id,record_ordinal); index(import_id,disposition), (company_id,env,account_id,run_id). Same source reparse appends new attempt; never relabel original raw evidence |
| `bank_matching_runs` / controlled job state | UUID id; company/source/env/CompanyDB; snapshot manifest/hash, cutoff/search window, policy version/hash, initiator, idempotency key, lease, state/counters/time | Unique(source_id,idempotency_key); run request identity includes window/snapshot/policy; index(source_id,state) |
| `bank_match_results` / immutable calculation | UUID id; run_id/tx_id; exact namespace; matching_status, processing outcome, reason codes, remaining amounts, selected economic key, evidence/policy hashes | Unique(run_id,tx_id); index(company_id,env,matching_status). Missing candidate evidence is distinguishable from completed zero-result search |
| `bank_match_current` / mutable locked pointer | tx_id PK/FK; result_id FK; company/source/env; revision; updated_at | Exactly one current pointer per accepted canonical transaction; create initial UNMATCHED/NEEDS_REVIEW state transactionally, compare-and-swap updates; finalized allocations remain authoritative |
| `bank_match_candidates` / immutable per result | UUID id; result_id; source/snapshot ids; economic JE/line identity; document type/DocEntry/DocNum/TransId; nullable encrypted BP; amount/currency/date/account; rank/score/evidence/failed constraints/hash | Unique(result_id,economic_key); index(result_id,rank,id), namespace/date/amount key in reviewed projection if needed. Alternative display identities never create second cash capacity |
| `bank_allocation_reservations` / controlled provisional capacity | UUID id; case/run/tx/result refs; source/economic JE-line identity; amount/currency; state/expiry/version | Index(source_id,economic_key,state), (tx_id,state). Idempotent pair identity per owner. Sum capacity under existing deterministic source/account locks; release/convert atomic with final bank_allocations; no independent ledger of actual cash |
| `reconciliation_tasks` / assigned exception workflow | UUID id; result/case refs; company/source/env; assignee nullable; reason_code/priority, state, version, opened/assigned/due/closed timestamps | Unique active task per result/reason via reviewed generated key or current pointer; index(namespace,state,priority,due_at,id). Audit each assignment/action |
| `statement_expectation_rules` / versioned configuration | UUID id; bank_account_id; effective range; daily/monthly mode, timezone/calendar/deadline/no-movement rule, revision/approval/audit refs | No overlapping active versions; index(account_id,effective_from,effective_to). Unconfigured obligations show NOT_CONFIGURED, not missing |
| `bank_matching_rule_versions` / immutable published policy | UUID id; source/company/env, version, definition JSON/hash, creator/publisher, effective dates | Deterministic configurable weights/hard gates and ±7 calendar-day default; unique(scope,version). Separate from approval policies; independently validate before activation |
| `reconciliation_batch_runs` / controlled envelope | UUID id; actor, exact namespace/account/period/action, request_hash/key, counters/status/time | Unique(actor,action,idempotency_key); cannot inherit authority from a selection checkbox |
| `reconciliation_batch_items` / durable per-item outcome | UUID id; batch_id, entity_id/expected_version/source/result refs; status/reason, new_version/snapshot id/time | Unique(batch_id,entity_id); item transactions and safe retries; run summary derives durable item counts |

11 proposed tables: not all created in first slice. Reassess exact overlap before each migration. Optional future signed materialized SAP projection (manifest + projection rows) is an alternative optimization requiring a reviewed integrity contract; it is **not** silently included in these eleven or approved here.

```mermaid
erDiagram
 statement_parse_runs ||--o{ statement_import_rows : inventories
 bank_transactions ||--o{ bank_match_results : evaluated
 bank_matching_runs ||--o{ bank_match_results : produces
 bank_match_results ||--o{ bank_match_candidates : ranks
 bank_transactions ||--o| bank_match_current : current
 bank_match_results ||--o| bank_match_current : points_to
 bank_match_results ||--o{ reconciliation_tasks : exceptions
 bank_transactions ||--o{ bank_allocation_reservations : provisional
 reconciliation_cases |o--o{ bank_allocation_reservations : owns
 bank_accounts ||--o{ statement_expectation_rules : schedule
 bank_matching_rule_versions ||--o{ bank_matching_runs : frozen_policy
 reconciliation_batch_runs ||--o{ reconciliation_batch_items : executes
```

## Migration and retention acceptance

Additive up only after scope approval, first guarded Testing target. No destructive down on populated evidence. Legacy rows are not automatically assigned new source/owner/date or declared reconciled. A backfill must be an authorized idempotent job, verify original signed provenance, emit audit and mark unknowns; DB DDL migration cannot invent business statuses. Uniqueness/capacity constraints need explicit parallel MySQL tests; encrypted payloads are not useful search indexes, so store minimal non-PII typed fields plus HMAC references. Keep historical keys needed to authenticate/decrypt evidence.
