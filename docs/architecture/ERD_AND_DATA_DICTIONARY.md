<!-- PERFORMANCE_RUNTIME_20261213 -->
## Performance runtime / physical index — 13 December 2026

Additive non-unique BTREE `sap_rows_display_identity` on `sap_snapshot_rows(sap_snapshot_id,id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash)`, migration `2026_12_12_000002_index_bank_display_row_identity`. No new table/column/FK or financial schema. Existing `jobs.reserved_at` receives owner/attempt-guarded activity renewal; no job payload credentials added. Full relationship, dictionary, guards and rollback: [FAROS_PERFORMANCE_RUNTIME](FAROS_PERFORMANCE_RUNTIME.md). Local and Testing only; no external Production migration.

<!-- /PERFORMANCE_RUNTIME_20261213 -->

## Scan runtime delta — 17 November 2026

Tiga telemetry nullable pada statement_imports; relasi dan tabel finansial tetap. Lihat [ERD, dictionary, state dan audit coverage](../reviews/INTAKE_SCAN_RUNTIME_ARCHITECTURE.md). Migrasi baru 000015 diterapkan setelah Testing; 17 migration sebelumnya dipertahankan. Tidak ada update SAP atau perubahan approval.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/PHASE_10_ARCHITECTURE.md), [manual](../guides/USER_MANUAL_REPORTS.md), [delivery](../reviews/PHASE_10_DELIVERY.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/PHASE_09_ARCHITECTURE.md), [manual](../guides/USER_MANUAL_WORKING_CAPITAL.md), [delivery/evidence](../reviews/PHASE_09_DELIVERY.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

## Implemented through Phase08 — 2026-11-17

Canonical implementation detail: [Phase08 AP/Holding ERD, dictionary, locks and audit](../reviews/PHASE_08_ARCHITECTURE.md), [final cross-phase report](../reviews/PHASE_02_08_FINAL_DELIVERY.md). AP uses the shared AR document-evidence workflow with AP policy; immutable ap_settlements and holding_payment_links add four triggers. Holding requires both company AP grants plus Holding bank.match.view/bank.statement.view, three independent actors and fresh two-source evidence; attribution cannot alter AP/bank balances. Parser/download now authenticates signed scan events, not mutable clean flags. Production/live evidence unavailable. Historical blueprint sections below are not claims of completed later-phase features.


## Implemented Phase02 additive schema (latest)

Sixth migration `2026_11_16_000003_create_security_and_audit_tables.php` adds seven tables; original five unchanged. No financial schema yet. Runtime accounts are now CRUD only. Dedicated guarded migrator owns DDL, including MySQL audit triggers. Empty testing down/up was executed before audit population; populated audit rollback is refused.

```mermaid
erDiagram
 users ||--o{ user_roles : assigned
 roles ||--o{ user_roles : grants
 roles ||--o{ role_permissions : includes
 permissions ||--o{ role_permissions : capabilities
 users ||--o{ user_company_access : scoped
 companies ||--o{ user_company_access : permits
 users |o--o{ audit_events : retained_actor
 companies |o--o{ audit_events : event_scope
 audit_streams ||--o{ audit_events : serializes
```

| Table | Implemented keys/fields and behavior |
|---|---|
| roles | bigint id PK, code varchar64 unique, label120, is_system/is_active booleans, timestamps |
| permissions | bigint id PK, code96 unique, label160, is_global boolean |
| role_permissions | composite PK role_id/permission_id; restrictive FKs |
| user_roles | composite PK user_id/role_id; restrictive FKs |
| user_company_access | composite PK user_id/company_id; restrictive FKs; can_view/can_approve default false, timestamps |
| audit_streams | tinyint singleton id1 PK, unsigned bigint sequence, char64 head_hash; FOR UPDATE serialization |
| audit_events | UUID PK, unique bigint sequence, UUID request_id indexed, nullable restrictive actor/company FK, module40, action96 indexed, entity_type64, nullable entity_id96, before_data/after_data nullable JSON, UTC datetime(6) indexed, char64 prev_hash/event_hash; composite company/time index; SQL UPDATE/DELETE triggers refuse |

Every mutation and event commit atomically. Canonical HMAC uses APP_KEY with previous-key verification during rotation; retain old keys securely while old events exist. This does not replace independent retention/backups or prevent a privileged DB administrator from altering schema. Historical auth_events remain foundation history; new auth events also enter signed chain. QA actors are retired, never deleted.

# ERD / DATABASE DICTIONARY — HUMAN READABLE

## Implemented Phase 01 schema (2026-11-16)

The actual Laravel project is `faros-app/`. Only the following foundation tables are implemented. All Bank/AR/AP/SAP/RBAC/Working Capital tables below this section remain **proposed**, including the weekly budget extension. The reference migration in `laravel-starter/` was not applied.

```mermaid
erDiagram
 users |o--o{ sessions : authenticates
 users |o--o{ auth_events : actor
 users {
  bigint id PK
  varchar email UK
  varchar password
  boolean is_active
 }
 sessions {
  varchar id PK
  bigint user_id FK
  longtext payload
  int last_activity
 }
 auth_events {
  bigint id PK
  bigint user_id FK
  uuid request_id
  varchar action
  char identity_hash
  datetime occurred_at
 }
 companies {
  bigint id PK
  varchar company_code UK
  varchar company_name
  boolean is_active
 }
```

`companies` is deliberately independent in Phase 01: no company query/API is exposed. User-company grants, source identity and policies belong to Phase 02/03. No financial values or SAP business objects exist in this schema.

| Implemented table | Columns, null/default and keys |
|---|---|
| `users` | `id` unsigned bigint auto PK; `name` varchar255 required; `email` varchar255 unique required (input max254, normalized lowercase); `email_verified_at` nullable timestamp; `password` varchar255 hash; `is_active` boolean default true; `remember_token` nullable varchar100 (remember-me UI disabled); nullable created_at/updated_at timestamps |
| `sessions` | `id` varchar255 PK; nullable unsigned bigint `user_id` FK users.id ON DELETE SET NULL; nullable `ip_address` varchar45 and `user_agent` text (session infrastructure only, not copied into audit evidence); `payload` longtext required, encrypted before database encoding when SESSION_ENCRYPT=true; `last_activity` integer indexed |
| `password_reset_tokens` | `email` varchar255 PK; token varchar255; nullable created_at timestamp. Framework infrastructure only: no reset route or mail workflow implemented |
| `companies` | `id` unsigned bigint auto PK; `company_code` varchar32 unique; `company_name` varchar160; `is_active` boolean default true; nullable timestamps; no seeded companies or write route |
| `auth_events` | `id` unsigned bigint auto PK; nullable user_id FK users.id ON DELETE SET NULL; request_id UUID (char36) index; action varchar48 index; nullable identity_hash char64 keyed HMAC of normalized attempted identity; occurred_at datetime(6) indexed, UTC; no updated_at or raw credentials/PII |
| `cache` | key varchar255 PK, value mediumtext, expiration bigint indexed; production-like local rate limiter uses database cache |
| `cache_locks` | key varchar255 PK, owner varchar255, expiration bigint indexed |
| `jobs` | id unsigned bigint PK, queue varchar255 indexed, payload longtext, attempts unsigned tinyint, reserved_at nullable unsigned int, available_at/created_at unsigned int; no business jobs or workers running |
| `job_batches` | id varchar255 PK, name varchar255, total_jobs/pending_jobs/failed_jobs int, failed_job_ids longtext, options nullable mediumtext, cancelled_at/finished_at nullable int, created_at int |
| `failed_jobs` | id unsigned bigint PK, uuid varchar255 unique, connection/queue text, payload/exception longtext, failed_at timestamp default current; no SAP/email payloads written |
| `migrations` | Framework migration repository: id unsigned int PK, migration varchar255, batch int |

Five migration files in `faros-app/database/migrations/` create these tables. Up order: users/password_reset_tokens/sessions, cache/locks, queue infrastructure, companies, auth_events. Down reverses migration order, drops auth_events before users and drops sessions before users; cache/queue tables are independent. MySQL DDL rollback/up is verified only on the dedicated test schema, not on development data. No production migration authorization is implied.

Local schemas are `faros_phase01_local` and `faros_phase01_testing` on MySQL 8.4 loopback 3307 with separate schema-scoped accounts. TestDatabaseGuard checks exact database/user/driver/host/port and rejects URL overrides/cached config before transactional tests. The development account includes DDL for local migrations; production migration/runtime credential separation is still required before deployment.

Auth events reject update/delete via the Eloquent instance API. This is a **foundation subset**, not the immutable hash-chain audit engine: direct SQL, privileged operations and FK nulling are not cryptographically prevented. Full audit/RBAC/retention, strict audit database privileges and actor preservation are Phase 02 decisions. QA fixture cleanup deletes only its own synthetic events/user from the test schema.

## Proposed business schema (not implemented by Phase 01)

Names use **snake_case**, explicit table names and FK suffix `_id`. No opaque abbreviations. MySQL 8, InnoDB. Financials `decimal(20,4)` plus `currency_code`, no float. `company_id`, `sap_data_source_id`, `as_of_date` where applicable. Synthetic/test data isolated by DB, never use production source identity.

```mermaid
erDiagram
 companies ||--o{ bank_accounts : owns
 companies ||--o{ sap_data_sources : configures
 companies ||--o{ reconciliation_batches : scopes
 sap_data_sources ||--o{ sap_documents : sources
 sap_documents ||--o{ sap_document_lines : details
 sap_documents ||--o{ sap_payment_allocations : applies
 bank_accounts ||--o{ bank_statements : contains
 bank_statements ||--o{ bank_transactions : contains
 statement_imports ||--o{ bank_statements : creates
 email_messages ||--o{ statement_imports : attaches
 reconciliation_batches ||--o{ reconciliation_matches : contains
 bank_transactions ||--o{ reconciliation_matches : links
 reconciliation_matches ||--o{ reconciliation_allocations : allocates
 sap_documents ||--o{ reconciliation_allocations : target
 reconciliation_matches ||--o{ reconciliation_approvals : approves
 reconciliation_matches ||--o{ approved_match_snapshots : freezes
 companies ||--o{ cash_plan_weeks : forecasts
 cash_plan_weeks ||--o{ cash_plan_lines : schedules
 users ||--o{ audit_events : acts
 roles ||--o{ role_permissions : grants
 permissions ||--o{ role_permissions : controls
 users ||--o{ user_company_access : scopes
 companies ||--o{ user_company_access : authorizes
```

## Key Tables and purpose
| Table | Purpose | Keys and critical fields |
|---|---|---|
| companies | FAROS legal entities | id, company_code unique, company_name, is_active |
| sap_data_sources | Connection config per company/environment | id, company_id, environment, company_db, base_url, credential_reference, is_active |
| sap_sync_runs | Requested period / status / counts | id, sap_data_source_id, object_type, period_start, period_end, status, fetched_count, error_summary |
| sap_documents | Durable SAP document headers | id, source_id, sap_object_type, sap_doc_entry, sap_doc_num, posting_date, amount, currency_code, version_hash |
| sap_document_lines | Document lines and journal bank GL evidence | id, sap_document_id, line_number, gl_account_code, debit_amount, credit_amount, bp_code |
| sap_payment_allocations | Payment application to invoices | source_id, payment_doc_id, invoice_doc_id, applied_amount, reconciliation_date |
| bank_accounts | Bank master and GL mapping | company_id, bank_code, masked_account_number, gl_account_code, currency_code |
| statement_imports | Intake history for email/manual | source_type, file_sha256, parse_status, sender_reference, imported_by |
| email_connections | OAuth/IMAP mailbox configuration | provider, encrypted credential ref, filter/schedule, last_uid |
| email_messages | Envelope/attachment provenance | provider_message_id, from_address, received_at, attachment_sha256 |
| bank_statements | Bank header and balance | bank_account_id, period_start/end, opening_balance, closing_balance, validation_status |
| bank_transactions | Normalized ledger of statement rows | statement_id, transaction_date, signed_amount, description, reference, running_balance, row_fingerprint |
| reconciliation_batches | Bank/AR/AP run scope | module, company_id, source_id, period_start/end, cutoff_date, status |
| reconciliation_matches | Matching groups | batch_id, bank_transaction_id nullable, type, status, confidence, version |
| reconciliation_allocations | Many-to-many accounting evidence | match_id, sap_document_id, allocation_amount, currency_code, allocation_role |
| reconciliation_issues | Differences/exceptions | match_id nullable, company_id, issue_type, owner_user_id, root_cause, status |
| reconciliation_approvals | SoD and verification | match_id, reviewer_user_id, approver_user_id, decision, decided_at, evidence_hash |
| approved_match_snapshots | Immutable final evidence | match_id, version, data_json, checksum_sha256, approved_at, created_at |
| cash_plan_weeks | Weekly company planning | company_id, cutoff_date, week_start, currency_code, status |
| cash_plan_lines | AR/AP forecasts and intercompany funding | cash_plan_week_id, category, source_doc_id, expected_date, expected_amount, probability, company_id |
| bank_cutoff_balances | Evidenced/as-of balance | account_id, cutoff_date, balance, evidence_statement_id, quality_status |
| users | Laravel user accounts | id, name, email, password_hash |
| roles / permissions / role_permissions | RBAC | explicit permission codes, roles, pivot |
| user_company_access | Scope of legal entity access | user_id, company_id, can_view, can_approve |
| audit_events | Immutable detail of every sensitive action | actor_id, company_id, module, action, entity_table, entity_id, before_json, after_json, request_id, ip_hash, occurred_at, prev_hash, event_hash |

## Integrity and algorithm notes
- `sap_documents` unique (`sap_data_source_id`, `sap_object_type`, `sap_doc_entry`), not DocNum alone.
- `sap_payment_allocations` must match source (unless explicitly cross-company settlement evidence) and preserve document reference lineage.
- `bank_transactions` dedupe via bank account + stable transaction fingerprint + source provenance; collisions flagged for manual review, not silently dropped.
- `reconciliation_allocations` lock allocation groups and enforce available remainder atomically.
- Approved snapshot insert once per approved match/version; idempotent replays; never rewrite historic snapshot on SAP resync.
- User permissions must scope company on every API and SQL query; no IDOR.
- Every migration must update this document and include Mermaid ERD changes and rollback strategy.

## Working Capital weekly budget extension (Phase 0 design; Phase 09 migration only)
See `docs/architecture/WEEKLY_BUDGET_DESIGN.md` for full field-level definitions, source lineage, financial formulas, permissions and UAT.

```mermaid
erDiagram
 companies ||--o{ cash_plan_weeks : plans
 cash_plan_weeks ||--o{ cash_weekly_budgets : versions
 cash_weekly_budgets ||--o{ cash_weekly_budget_lines : contains
 cash_plan_weeks ||--o{ cash_weekly_actuals : measures
 cash_weekly_budgets ||--o{ cash_weekly_budget_comparisons : compares
 cash_plan_weeks ||--o{ cash_plan_lines : selects
 bank_accounts ||--o{ bank_cutoff_balances : proves
 bank_accounts ||--o{ cash_weekly_actuals : actual_bank
 companies ||--o{ intercompany_funding_requests : requests
 cash_plan_weeks ||--o{ intercompany_funding_requests : funds
 cash_weekly_budgets ||--o{ cash_budget_approval_events : approves
 users ||--o{ cash_budget_approval_events : acts
 sap_documents ||--o{ cash_weekly_budget_lines : baseline_source
```

Weekly budget is **not** interchangeable with AR/AP forecast or actual. `cash_weekly_budget_lines` stores approved budget baseline, `cash_plan_lines` stores selected projected AR/AP, and `cash_weekly_actuals` stores verified realized movements. `cash_weekly_budget_comparisons` records budget version and cutoff/as-of so history is reproducible. Current table names are proposals subject to normalization audit before migrations.

## Implemented Phase03 SAP snapshot schema

17 November2026 SAP Testing TLS amendment: the existing encrypted `sap_data_sources.credentials` JSON contains `username`, `password` and optional boolean `verify_tls` (missing defaults true). Explicit false is allowed only for a Testing source, selected by authorized Admin; Production/malformed flags fail closed. No column/table/relationship or migration change. TLS changes preserve credential values, increment existing source version, clear last_test_at and append `source.tls_policy_changed` with version/status/changed-fields only. Credential rotation preserves the flag; no raw credential JSON is exposed to the browser. This is distinct from source identity/financial snapshot verification.

Seventh migration adds four tables, no old migration edits. Namespace is company_id + sap_data_source_id + environment + company_db. Source identity immutable through service/API; credentials rotated with version increment and connection-test invalidation. Production registered inactive and network use explicitly blocked.

```mermaid
erDiagram
 companies ||--o{ sap_data_sources : owns
 sap_data_sources ||--o{ sap_sync_runs : requested
 users ||--o{ sap_sync_runs : actor
 sap_sync_runs ||--o| sap_snapshots : completed_atomic
 sap_snapshots ||--o{ sap_snapshot_rows : immutable
```

| Table | Fields and keys |
|---|---|
| sap_data_sources | bigint idPK/companyFK restrict; environment enum Testing/Production; company_db128; base_url255; unique credential_reference96; credentials nullable Laravel encrypted-array text, hidden serialization; version uint1; is_active; nullable last_test_at; timestamps; unique environment/company_db and company/environment/active index |
| sap_sync_runs | UUID PK; source/company/actor restrictiveFK; environment16/company_db128; source_version uint; period_start/end dates; object_types and nullable reconciliation_ids JSON; idempotency_key char64 unique per source; status24; fetched_count/completed_objects uint; nullable error_code64/start/end time; timestamps; company/environment/time index |
| sap_snapshots | UUID PK; unique completed run restrictiveFK; source/company restrictiveFK; environment/db namespace; window dates; captured_at UTC datetime6; content_hash64; company/source/cutoff index |
| sap_snapshot_rows | bigint PK; snapshot/source/company restrictiveFK; environment/db namespace; object_type64/source_key128; nullable posting_date; version_hash64; payload encrypted-array longtext, hidden serialization; unique snapshot/object/key; company/source/object/date index |

Snapshot and rows UPDATE/DELETE refused by four SQL triggers. Build all rows within final snapshot transaction, never expose failed/partial sync. New resync creates new version; old snapshot retained. Internal reconciliation key reads require explicit numeric IDs, do not imply coverage completeness. Down order rows/snapshot/run/source; only empty dedicated testing down/up was executed. Populated evidence must be retained.

## Implemented Phase04 — private intake and Gmail OAuth

Migrations000005 (six new tables) and000006 (four provenance triggers), no preceding migration rewritten. Initial000005 testing empty down/up verified; later000006 applied local/testing after QA records existed. Populated combined rollback refused. Every record retained with restrictive FKs; actual private files separated by MySQL schema namespace, outside public/signed temporary URL serving.

```mermaid
erDiagram
 companies ||--o{ bank_accounts : owns
 sap_data_sources |o--o{ bank_accounts : optional_bank_GL_map
 bank_accounts ||--o| mailbox_connections : configures_Gmail
 mailbox_connections ||--o{ oauth_challenges : one_time_consent
 users ||--o{ oauth_challenges : session_bound
 mailbox_connections ||--o{ mail_fetch_runs : requests
 bank_accounts ||--o{ statement_imports : immutable_source
 mailbox_connections |o--o{ statement_imports : transport
 statement_imports ||--o{ statement_origins : every_arrival
 mailbox_connections |o--o{ statement_origins : provenance
```

| Table | Implemented fields / keys |
|---|---|
| bank_accounts | bigint idPK/companyFK; nullable sourceFK, restrictive; environment Testing/Production; bank_code32, encrypted account_number text, account_hash char64 (stable HMAC), last_four4, currency_code3, nullable gl_account64, active/version1/timestamps; unique company/environment/account_hash. Hash includes bank_code; optional SAP namespace must match company/environment |
| mailbox_connections | UUID PK; company/account/actor restrictiveFK; account unique; environment16/provider16 gmail; encrypted mailbox_address, allowed_senders array, nullable tokens array; active/schedule false by default; version1, nullable last_fetch_at, timestamps |
| oauth_challenges | UUID PK; mailbox/user restrictiveFK; connection_version; state_hash64 unique, session_hash64; encrypted verifier; expires_at, nullable used_at, timestamps; state consumed before external token exchange |
| mail_fetch_runs | UUID PK; mailbox/company/actor restrictiveFK; environment, connection_version, period_start/end; idempotency_key64 unique/mailbox; queued/running/completed/failed; processed/imported/skipped uint counters, nullable error/start/end times, timestamps; company/env/time index |
| statement_imports | UUID PK; company/account/actor restrictiveFK; nullable mailbox restrictiveFK; environment/source, nullable message/attachment SHA64; encrypted original_filename; format8/size bytes/checksum64/generated private_path; status quarantine/ready/rejected; scan_status/scan_checksum/scanned_at/error; version1/timestamps; unique account/checksum, company/env/status/time index |
| statement_origins | UUID PK; import/actor and nullable mailbox restrictiveFK; source/message/attachment fingerprints; unique provenance_key64; received_at UTC6; same bytes from multiple messages retain independent origins |

Original import identity, format/size/checksum/path/filename/source fields SQL-immutable; status/scan/version remain mutable for processing. Import DELETE refused. Origins UPDATE/DELETE refused. Original files never overwritten on retry. File hash rechecked before/after scan and before download. A clean scan is not a financial approval. No parsing/transaction/approval tables in this phase.

## Implemented Phase05 schema

Seven tables/thirteen integrity triggers, full ERD/fields/indexes/canonical rules in [Phase05 architecture](../reviews/PHASE_05_ARCHITECTURE.md). Original migrations retained; populated evidence forward-only.

## Implemented Phase06

See [Phase06 ERD and dictionary](../reviews/PHASE_06_ARCHITECTURE.md): reconciliation_cases/snapshots, bank_allocations, bank_transfer_legs, SAP signed coverage. Approved records immutable; economic IDs survive resync.

## Implemented Phase07

See [Phase07 AR ERD/dictionary](../reviews/PHASE_07_ARCHITECTURE.md). ar_settlements immutable per approved reconciliation snapshot/invoice; exact nullable as-of amounts, encrypted BP/HMAC, aging/reasons/hash, two triggers. Source application and capacity proof remain encrypted in signed snapshot.


## SAP Bank GL completion - 2026-11-17

No schema/migration/index change. Existing companies -> sap_data_sources and companies -> bank_accounts relations, with optional bank_accounts.sap_data_source_id mapping, are retained. gl_account stores SAP ChartOfAccounts.Code, not formatted display code; currency_code remains the physical account currency. Existing encrypted account_number/last_four protect identity. New selector reads minimal bank/cash COA directly; no local catalog table or balance snapshot is fabricated. Source/company/environment/mata uang and version revalidated before account commit, with signed bank_gl.validated source/version metadata. Actual SAP AcctCurrency (legacy Currency accepted only when nonconflicting) is supported in bank reconciliation; individual journal currencies still require explicit proof. See reviews/SAP_BANK_GL_DELIVERY.md for flow, permissions, evidence and rollback.


## CR Report Center & Dynamic Roles ? approved A?E, 17 November 2026

Implementation adds roles.description/revision and management_reports.report_kind/schema_version; retains original payloads/keys. Four new tables: approval_workflows, approval_workflow_versions, approval_steps, approval_policy_bindings. See [actual ERD, FK/index/check/guard dictionary and contracts](../reviews/REPORT_CENTER_RBAC_ARCHITECTURE.md). Two additive migrations000013/14; no financial-table rewrites or SAP DML. Global Source Context additions elsewhere in this document belong to their separate workstream.


## Global source context amendment ? 2026-11-17

No relational/schema change or migration. Existing sessions, cache_locks and audit_events are reused. Session key `faros.global_source`: actor_id (authenticated owner), revision (new UUID per selection), mode (preview/operational), company_id (nullable allowed company), source_id (nullable active SAP source), environment (Testing/Production), source_version (nullable expected SAP version). Invalid marker `faros.context_invalid` requires explicit reselection. Source relationship remains Company -> SapDataSource -> bank accounts/snapshots -> dependent financial records; no new FK.

New ManagementReport/CashReport encrypted JSON captures may contain `global_source_context` with mode/company_id/source_id/environment/source_version. Bind before computing canonical content_hash; revision/actor omitted from capture identity. Existing captures unchanged. Request scopes filter direct namespace fields, indirect bank-account relations and report company membership; payload access also validates source identity. Console/job explicit guards remain authoritative. See reviews/GLOBAL_SOURCE_DELIVERY.md.


## Final Premium acceptance checkpoint - 18 November 2026

No table/column/index/FK/migration change. Existing bank_accounts.is_active (boolean) now has a guarded configuration action: admin.companies, global source/revision/CSRF, company/source/account row locks and expected_active concurrency check. Activation requires active matching company/source/env and refuses another active mapping of the same source GL. Deactivation does not delete or change statement/import/approved finance history. Signed audit action intake/bank_account.status_changed records before.is_active and after.is_active/environment/source_id; encrypted account_number/account_hash are never included. Diagram and action coverage: reviews/FINAL_PREMIUM_DELIVERY.md. Existing18migrations retained.


## Explicit company holding designation - 12 December 2026

Additive `companies.is_holding` (nullable boolean, default NULL) and `companies.holding_version` (unsigned integer, default 1) support an explicit audited Admin choice. NULL preserves legacy configured ID defaults; false overrides them; inactive companies never qualify. No designation backfill or finance/source relation change. Canonical relationship diagram, dictionary, transactional locks and rollback guard: [Holding configuration](HOLDING_CONFIGURATION.md).

## PMI confidence selection - 13 December 2026

No schema change;35 migrations retained. Optional signed `bank_matching_runs.policy.confidence_threshold` (integer90..100) and `confidence_selection_version` (`bank-confidence-v1`) bind source-specific selection. New `bank_match_results.reason_code=CONFIDENCE_SCORE_PROVISIONAL` uses existing selected economic key, candidate evidence, current state and one active reservation; it does not imply financial approval. Existing relationships/financial tables unchanged. Dictionary and relationship flow: [Bank workbench automation](BANK_WORKBENCH_AUTOMATION.md#pmi-source-confidence-selection--13-december-2026).

## AR Matched automatic source review - 14 December 2026

No schema/migration change. Existing reconciliation_cases/snapshots and immutable ar_settlements publish selected verified matched invoice reviews; no new allocation claim or cash application. Signed payload.kind=ar_matched_review and matched_review(run_id,run_checksum,result_ids,version) retain original namespace and row evidence. Directive/request/case/three stage/checkpoint/blocked audit records authenticate the AR-only machine workflow, independently of manual actor independence or Bank policy. Selected review GL completeness/difference remain unknown. Full dictionary, diagram, cache/permission/duplicate boundaries and rollback: [AR automatic review](AR_MATCHED_AUTOMATIC_APPROVAL.md).


<!-- AR_AP_READING_REPAIR_20261213 -->
## AR/AP signed reading payload - 14December2026

No tables, columns, migrations or relationships added. Existing matching_status VARCHAR supports EXCLUDED (cancel/cancellation; not Matched/approval). Optional signed result payload: source_header (native snapshot amount/due/document/cancel status and basis), reading_conflicts (technical IDs and exact cash/journal comparisons), portfolio.balance_evidence (exact closed, signed-closed bound instalment or verified single-instalment native residual). active_documents excludes cancelled matching work; historical cancellation effect stays unknown. Full field semantics and diagram: [AR_AP_READING_AND_CANCELLATION.md](AR_AP_READING_AND_CANCELLATION.md). Namespace, HMAC, immutable and allocation guards remain.
<!-- /AR_AP_READING_REPAIR_20261213 -->

##14December2026 — shared evidence storage dictionary

Additive evidence_payload_versions, evidence_payload_transitions and evidence_read_generations relationships/keys, legacy/reference format, invariants and UI-only DTO are defined in [Document workspace/storage architecture](DOCUMENT_WORKSPACE_AND_PAYLOAD_STORAGE.md). Snapshot-row/result IDs, original version_hash/payload_hash/index_hash, parent namespace, amount/date columns and audit signatures retain their original meaning. Shared payload version ID is a storage key, never a SAP DocEntry, financial approval or proof of completeness. Every referenced version is retained; no cascade deletion. No existing financial relationship was dropped or renamed.

<!-- KMK_LIQUIDITY_20261218 -->
18Dec2026 additive bank_accounts metadata: liquidity_type varchar(20) default operating (operating/kmk), liquidity_version unsigned integer default1, liquidity_reference nullable varchar(500). No new table/FK/index/money column. Independent presentation version does not replace bank account/source identity version. Existing Company->BankAccount->ApprovedStatementSnapshot and CashWorkflow->CashSnapshot relationships unchanged; signed audit records designation old/new/type/version/rationale. See ../faros-v2/working-capital-budget/20-kmk-liquidity.md for diagram and exact management formulas.
<!-- /KMK_LIQUIDITY_20261218 -->


<!-- CLOSING_DETAIL_GENERATIONS_20261223 -->
## Closing detail read generations ? local FAROS, 23 December 2026

Migration `2026_12_23_000001_add_closing_snapshot_read_generations` adds one append-only invalidation log. These are logical parent links derived by database triggers, not new foreign-key constraints or an alternative ledger.

```mermaid
erDiagram
  sap_snapshots ||--o{ closing_snapshot_read_generations : logical_parent
  sap_data_sources ||--o{ closing_snapshot_read_generations : logical_parent_source
  sap_snapshots ||--o{ sap_snapshot_rows : existing_rows
```

| Field / index | Definition |
| --- | --- |
| id | Unsigned bigint auto-increment primary key; version uses COUNT plus MAX, not commit-order assumptions. |
| sap_snapshot_id | UUID from the immutable parent snapshot. Indexed with id as closing_generation_snapshot. |
| sap_data_source_id | Unsigned bigint from the parent snapshot, regardless of the child row's declared namespace. |
| storage_mutation | Boolean false for row INSERT, true for UPDATE/DELETE. Source/flag/id index closing_generation_mutation. |
| guards | closing_generation_u/d reject log UPDATE/DELETE; closing_rows_generation_i/u/d append within the originating transaction. Existing row immutability guards remain. |

No historical backfill, business amount, credentials, customer data, finance approval or SAP change is stored here. New displays authenticate complete originals before publishing; the log then fences later changes. Relevant events and source mutation events are read by index. Logical old rows without events establish no independent proof. No new business relationship for the encrypted disposable detail chunks/manifests in existing file cache. Populated log down-migration is refused; forward repair preserves continuity.
<!-- /CLOSING_DETAIL_GENERATIONS_20261223 -->

Closing successful-read audit uses the existing jobs/failed_jobs and audit_events tables without new columns. RecordClosingReadAudit payload is encrypted; logical receipt UUID becomes audit_events.entity_id with entity_type=closing_read, while request_id preserves the original HTTP UUID. Observation time is sanitized description; append time remains occurred_at. This receipt is access-audit infrastructure and cannot approve or substantiate SAP financial data.
