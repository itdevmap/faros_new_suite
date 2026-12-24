# Closing automatic source synchronization

17 December 2026, design before additive migration. Existing immutable SapSyncRun/SapSnapshot/SapSnapshotRow remain the sole journal/COA/payment storage. Closing does not create an alternative financial ledger or edit existing publications. Monthly period publications allow bounded historical backfill and period replacement without the existing 366-day guard being bypassed.

New tables: closing_automatic_facts (immutable UUID; exact source/company/environment/CompanyDB/version; actor; encrypted facts; content hash; collected timestamp), closing_automatic_sources (one row per source; exact identity/version; actor; enabled; next attempt; last immutable facts ID; pending existing SAP run; encrypted scheduling state; sanitized status/reason; timestamps). Source state is orchestration, never financial approval. Foreign keys restrict deletion; migration down drops only these new tables after dependent FK removal. Preserve/export evidence before any production rollback.

```mermaid
erDiagram
  companies ||--o{ sap_data_sources : owns
  sap_data_sources ||--o{ closing_automatic_facts : publishes
  sap_data_sources ||--o| closing_automatic_sources : schedules
  closing_automatic_sources }o--o| closing_automatic_facts : current_facts
  closing_automatic_sources }o--o| sap_sync_runs : pending_period
  sap_sync_runs ||--o| sap_snapshots : publishes
  sap_snapshots ||--o{ sap_snapshot_rows : contains
```

Collector uses original SAP credential/TLS/DNS protections; narrowly documented company-info/admin-info read actions and existing SELECT-only SQLQueries may supplement standard entity GET. No query/view/config creation. Read-only action POST authorization is explicitly supplied by the latest user request. Source facts cannot be used after source version or company identity changes. Only company-local/system currency from authenticated SAP company responses is accepted; missing currency never defaults to another source/bank.

Scheduler queues bounded jobs under existing SAP queue; one pending source window, retry/backoff, actor/source reauthorization. Closing-specific period mode suppresses unrelated bank/AR/AP after-sync automation while retaining original sync publication/integrity/permissions. Full/backfill/resync refreshes complete monthly ranges; recent overlap and rotating older ranges detect corrections when SAP exposes no update watermark. New-journal ID scan can select older posting months for backdated entries. Watermarks advance only after successful publication; failed/partial runs never replace source data.

Closing composes non-overlapping monthly slices from authenticated complete existing publications. Each journal contributes once, account masters remain source-specific, and complete opening requires continuous coverage from verified first journal date. Data reads remain local; page requests do not contact SAP or dispatch full-history sync. Changes in facts/state/snapshots invalidate Closing display dependencies.

Validation dictionary: SOURCE DATA VERIFIED, CALCULATION VERIFIED, SAP OFFICIAL REPORT MATCHED, MISMATCH, UNMAPPED, DATA INCOMPLETE, VALIDATION BLOCKED. Official matching requires a separately authoritative published SAP report/query with identical context; journal arithmetic alone is insufficient. A template catalog is not a complete formula/account adapter. Unsupported structures, unknown origins and missing assignments remain blocked pending verified API metadata or Finance semantic confirmation, without an operational manual-export requirement.


## Data dictionary and evidence relationships

| Table / field | Meaning and safeguards |
|---|---|
| closing_automatic_facts.id | Immutable UUID; model rejects update/delete; read verifies encrypted payload SHA256 and authenticated publication event. |
| sap_data_source_id, company_id, environment, company_db, source_version | Exact source namespace. A newer version never reuses old facts. Restricted foreign keys preserve references. |
| actor_id, collected_at | Authorized collecting actor; UTC microsecond timestamp; no implicit permissions. |
| facts, content_hash | Encrypted array containing service document/EDMX/version, read outcomes, UDF/CF catalog and first/last journal facts. SHA256 of canonical JSON; 64MiB collection bound. No credentials/session cookies. |
| closing_automatic_sources.sap_data_source_id | Primary key: one orchestration record per existing source. |
| enabled, next_attempt_at, status, reason_code | Explicit enable, due/backoff time and sanitized operational outcome. No financial acceptance. |
| facts_id, pending_run_id | Restricted references to immutable facts and existing SapSyncRun; only completed authenticated publication advances the month checkpoint. |
| state | Encrypted plan/cursor/pending-cursor/history rotation/failure counter and official-report proof UUIDs. Never a second financial ledger. |
| closing-official-api UUID + signed audit | Encrypted independent API report rows, source/version, period, basis, currency, Finance authority/contract and ledger-publication fingerprints. Audit checksum authenticates the private artifact. |

Existing financial publications are not overwritten. Virtual ClosingCompositeSnapshot is an in-memory projection of signed actual publications; it is never inserted as a SAP snapshot. Original proof/signature/content/namespace checks remain mandatory for every component, even when historical pieces are selected with current=false. Pending/latest are selection concerns, not a waiver of integrity. Latest complete month replaces that month once; a gap before the requested range prevents opening completeness, while a gap inside it blocks the report. Latest COA remains source-specific. A backdated journal moved between months can trigger duplicate-ID blocking until both months are refreshed.

SAP reads retain TLS/DNS/response limits. GET retries remain bounded; one 401 session renewal replays only the same authorized read. The two documented no-argument company read POSTs send `{}`. Other POST/actions, SQLQuery creation/update, batch and all business mutations remain forbidden. Extra GET collections U_GROUP_CASHFLOW and JournalEntryDocumentTypes are probed only when advertised by the actual company metadata. Catalog counts do not prove full report semantics or Finance authorization.

Impact checks include all Closing tabs/drill-down, Administration permissions, global source isolation and SAP runtime. Broad technical regression was explicitly requested by the user for this delivery; this does not change business UAT status or authorize other phases. The previous export-based comparator remains a legacy diagnostic utility; it is not invoked as an operational prerequisite by this automatic path.

## Confirmed Cash Flow and P&L review rules

Finance confirmed U_GROUP_CASHFLOW, COA U_AA_GROUP_CF and CashAccount=tYES on 17 December. The company-specific catalog is authenticated in immutable facts, and actual cash flags are resolved from the selected source COA. U_AA_CF_GROUP O/I/P and U_AA_CF_POSITIF/U_AA_CF_NEGATIF determine classification and labels. These native group letters are configurable; COA, CompanyDB and SBU codes are never hardcoded. Explicit existing source profiles remain compatible and take precedence.

A balanced journal with noncash counterparts all in one direction has an exact allocation: each contribution is minus that counterpart's signed debit-minus-credit. Multiple cash legs contribute their combined net once through one anchor cash line. Pure transfers between distinct cash accounts produce no receipt/payment. Mixed debit/credit counterparts, zero-net mixed journals or missing mapping are not prorated; the exact cash residual is Unallocated, including a zero residual with a review flag. Sum of allocated plus unallocated contributions must equal raw journal cash net. Report and detail consume the identical contribution list. Unallocated is included in net cash but prevents classification/official acceptance. Opening and ending remain null until continuous history is proved.

ClosingPnlCandidates reads each source's own COA hierarchy, parent/type/native group fields if exposed, and only the relevant classification UDFs. Existing confirmed Profit/Cost rules and explicit source-bound account rules are the only proven mappings. Names and ancestry yield review recommendations, with separate nonoperating-income/expense candidates, never automatic promotion. Root/type anomalies, conflicts and cycles remain visible. No unverified numeric native group convention is assumed; GroupMask/GroupCode were not exposed in actual metadata. No separate P&L grouping UDF/master has yet been verified. Candidate JSON/CSV is FAROS-generated review material, not a required manual SAP export or accepted report.

When a historical gap makes opening unknowable, composite selection retains all requested months and the prior comparison month; scanning an unrelated incomplete annual suffix cannot establish the missing opening. Whole selected publications still receive the original full integrity checks. Once history is contiguous, all history remains included for balances. This optimization never turns a partial history into a zero opening.

Candidate reads reauthorize Closing and source identity before output, append signed checksums, and exclude author/control UDFs. Private raw evidence remains encrypted. There is no new mapping-edit UI, approval workflow or financial table for candidate recommendations.

Automatic Closing display dependencies exclude unpublished queue progress (fetched counts, retry/plan timestamps and pending-window bookkeeping). Those fields cannot invalidate an already authenticated completed period. Enabled/namespace/version, facts/proofs, completed runs/publications, integrity generations, mapping/code and permissions remain version dependencies. Legacy source behavior is retained. This prevents perpetual SUPERSEDED while automatic backfill is fetching unrelated history. The display worker already recycles after one read job; no worker kill, queue purge or global cache flush is required.

Tren COA validation uses the same ClosingReport series as the display: native revenue credit-positive, expenses debit-positive, explicit closing basis only with complete history. Raw debit-minus-credit ledger diagnostics are separate. Unproven basis/sign/history remains unavailable and blocks an all-posted-account acceptance claim. Independent official evidence is rechecked against the locally expected source/report/period context, never against its own supplied context.

Measured local host capacity during this run: 8GB RAM and about 4.47GB free on C:. Automatic Closing checks publication-volume free space before further collection/checkpoint scheduling; default reserve 2GiB, configurable in closing.automatic_min_free_bytes with a 512MiB minimum. Unknown capacity or insufficient reserve fails closed with CLOSING_STORAGE_CAPACITY_UNPROVEN / CLOSING_STORAGE_RESERVE_REQUIRED, keeps the plan and retries with existing backoff. Already queued SAP jobs may finish within existing 256MiB publication limits. This guard does not delete evidence or control other modules, and is not a guarantee for a separate remote database volume.


## Native publication isolation design (before migration 000002)

closing_period is a publication purpose separate from native Bank/AR/AP/Working Capital evidence. SapSnapshot defaults to native publications; Closing opts in through a named purpose scope, retaining all workspace/company/source/environment and full proof checks. Mode plus the immutable automatic-window audit marker prevent a relabelled Closing run from becoming a native source. Native pending/current checks and display dependency digests exclude Closing reads.

New table closing_operational_generations: id BIGINT append-only PK, sap_data_source_id and sap_snapshot_id restricted FKs. It contains NO amounts or ledger; each native SAP-row insertion/storage update/deletion records the authoritative PARENT source/snapshot, including malformed child namespaces. Parallel AFTER triggers do not replace existing immutability/global-generation triggers. BEFORE update/delete guards protect the new generation stream. Migration installation flag gates its use; prior schemas retain the old generation fallback. Native SAP generation is combined with existing AR/AP generations; code/header/proof/permission fingerprints remain mandatory. This avoids both source contamination and per-poll payload scans.

```mermaid
erDiagram
 sap_snapshots ||--o{ closing_operational_generations : native_storage_changes
 sap_data_sources ||--o{ closing_operational_generations : parent_source
```

Down refuses populated generation evidence, removes only task-owned parallel triggers/table, and does not reset any finance/source/audit record.
