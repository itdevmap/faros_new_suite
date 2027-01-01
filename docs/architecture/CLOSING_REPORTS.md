# Closing reports — implemented read architecture

<!-- CLOSING_DISPLAY_RECOVERY_20261221 -->
21December2026 display maintenance: native control shell loads Closing directly from its versioned `data-closing-module` asset. Other operational pages retain their original operations-module path. Closing readiness no longer depends on unrelated Bank/Weekly module imports. Its GET-only observer runs for at most600seconds visible time/60polls, at5second intervals initially and15seconds after120seconds; READY preserves exact prepared filters, terminal worker failures disclose sanitized codes, context changes/three transport failures stop explicitly. This supersedes the earlier120second browser limit only. Worker timeouts, encrypted display/source caches, permissions, original publication integrity, decimal calculations and schema are unchanged.

```mermaid
flowchart LR
    Shell[Existing premium/control shell] --> Module[Versioned Closing module]
    Module --> Status[Authorized Closing GET status]
    Status --> Queue[Existing managed display worker]
    Queue --> Proof[Existing immutable SAP source verification]
    Proof --> Cache[Existing encrypted prepared report]
    Cache --> Status
    Status -->|READY| Filters[Reload same report filters]
```

No table, column, index or entity relationship changed. Impact/evidence/rollback: [display recovery](../reviews/CLOSING_DISPLAY_RECOVERY_20261221.md).
<!-- /CLOSING_DISPLAY_RECOVERY_20261221 -->

User-authorized new Closing menu, 17 December 2026. Existing Laravel/Blade/mint sidebar and read-only SAP publication are retained. No new table, column, index or relationship; 38 migrations remain the baseline. Five additive company-scoped permission definitions, no automatic user/role grants. See [manual](../guides/CLOSING.md) and [scope](../reviews/CLOSING_SCOPE_20261217.md).

```mermaid
flowchart LR
  S[SAP Service Layer existing GET-only sync] --> R[SapSyncRun completed]
  R --> P[SapSnapshot + immutable SapSnapshotRows]
  A[Signed sync.completed / sync.coverage] --> P
  UI[Closing filters and tab] --> ACL[ClosingAccess + global source + company grants]
  ACL --> V[ClosingDisplay dependency version]
  V --> C[Actor/filter/source bound encrypted file cache]
  C -->|cold| Q[Unique WarmClosingDisplay / existing display queue]
  Q --> ACL2[Fresh permissions and namespace]
  ACL2 --> E[Original SnapshotEvidence readIntegrity]
  P --> E
  E --> L[Stream exact journal lines / verified COA and report profiles]
  L --> M[Exact decimal statements / margins / COA series]
  M --> C
  C --> UI
  M --> D[Server-paged detail / whole search total / page subtotal]
  D --> J[Read-only source journal]
  UI --> AUD[Sanitized signed access/denial audit]
```

Existing data relationships: Company 1:N SapDataSource; source 1:N SapSyncRun and SapSnapshot; snapshot 1:N SapSnapshotRow; signed publication/coverage AuditEvent references snapshot. User/Role/Permission plus user_company_access enforce each company. Existing evidence_read_generations tracks original source/storage transitions for display invalidation; no new business entity. There is no Closing-to-SAP business write route.

`ClosingSource` refuses ambiguous source, partial period/collection coverage, source version drift, unknown report currency, row hash/namespace mismatch, duplicate journals/line IDs, invalid dates and missing account identities. It authenticates the complete original publication before streaming only COA and JE payloads. Negative debit/credit reversals retain original signs. No invoice/payment join adds a second journal contribution.

`ClosingReport` uses declared P&L groups and source-qualified CF assignment items. Consolidation keys are explicit; native identities never merge from matching names. Account hierarchy totals include children once, while group totals aggregate direct postings once. An incomplete selected member prevents an all-scope statement/total from becoming a misleading zero. Balance-account series require complete history; P&L series use period movements. Missing denominator stays null.

`ClosingDetail` rebuilds the same report context, authenticates source, validates selected COA/month/company, and checks full detail sum against report/group/account/point before returning any page. Search does not change report total. Page size20, max20selectedCOA, max24months. Native journal view rechecks company/source/environment and detail permission. No raw payload/PII is placed in audit or browser state; authorized detail alone receives relevant partner/reference fields.

`ClosingDisplay` uses the existing installed immutable schema and storage-transition guard contract from DashboardVersionGuards; older schemas use full BankDisplayReadScope fingerprints. Each read rechecks current access before cache lookup. Source/run/publication identities, generation, company master, exact filters, profile and source-currency config, implementation/reader hashes and runtime database identity bind encrypted cached output. Worker rechecks version and permission before publication; superseded output is discarded. 8MiB JSON maximum,900second TTL,60second failure TTL,570second build lock,540second job timeout,600second uniqueness. Existing worker queue timeout/retry policy must remain larger than job timeout. No long transaction/audit lock is held throughout calculation.

Cold HTTP GET never performs the full data scan when async is enabled. Report polling returns status only. Detail/journal returns202 until verified output is ready. Browser has bounded GET-only polling and loading/error/empty states. No POST/reconciliation/approval/source-sync action is replayed.

Remaining acceptance boundary: complete source-specific P&L template mapping, direct cash-flow assignment interpretation and official SAP report samples. The latest user instruction supplies provisional Profit=Revenue, Cost=COGS and direct method; it does not establish the remaining accounts or assignments. Native custom UDF presence is not semantic proof. No legal consolidation or FX conversion. Fixtures demonstrate technical contracts only; canonical business UAT is unchanged.

User clarification received during implementation: TableID AACT and OACT, aliases AA_CF_OPERASIONAL / AA_CF_INVESTASI / AA_CF_PENDANAAN / AA_LB_PROFIT / AA_LB_COST. All five corresponding `U_` fields exist in retained COA from all four active sources, with Y/N values. `ClosingUdf` preserves true/false/unknown separately, rejects unexpected values, and exposes master classification facts in COA choices without assigning an unverified financial formula. AACT is recorded as user-provided provenance, not treated as a Service Layer endpoint. `U_AA_GROUP_CF` identifiers remain opaque until their report meaning is proved. Actual native revenue enum is `at_Revenues`, verified by inventory and used in reader/fixtures; the initial synthetic `at_Income` assumption was corrected. No business output from that initial assumption is certified.


## Provisional configurable definition ? 17 December 2026 follow-up

`ClosingDefinition` resolves deployment `closing.defaults` and whole source-specific overrides. Stored override identity is validated before merging; source version/environment/CompanyDB drift cannot be repaired by defaults. User-confirmed rules map `pl_profit=true` to revenue and `pl_cost=true` to COGS, credit-minus-debit contribution, movement basis. Rules can be replaced or disabled per source; explicit account mappings take priority. Both Y flags without explicit resolution fail with `REPORT_UDF_PNL_CONFLICT`; N/missing never imply an operating/tax group. Unclassified posted native P&L accounts keep the statement incomplete. The resolved account mapping is materialized once for report and detail parity.

No relationship or schema change. Revised dependency: `closing.defaults + exact-source profile -> ClosingDefinition -> ClosingSource.accounts/profile -> ClosingReport/ClosingDetail`. Cash Flow dictionary separates `method=direct` from `allocation=native_assignments`, method-reference from assignment-evidence-reference. A method choice alone cannot identify cash accounts or establish allocation fields/IDs. Legacy native_assignments method normalizes to direct for compatibility; unsupported method/allocation and invalid duplicate cash-account/sign/item definitions fail closed. No new SAP query or inferred allocation.

Definition dictionary: `revision` nonempty change identifier; `status` provisional/configured (not approval); `pl_rules[flag]` exact master fact => group/sign; `accounts[Code]` explicit override including null pl_group to keep an account unclassified. `sources.definition_checksum` binds the full resolved profile (including account signs) in existing access audit checksums, while UI shows revision/status/rules. Display versions already bind all configuration; resolver code hash is now included. Configuration management remains the application's deployment process, not a new finance entity or permission bypass. Initial sealed evidence and finance/UAT state are preserved.


## Readiness repair ? 17 December 2026

New `ClosingSelection` centralizes the original company/source/environment/CompanyDB/version/profile/currency/period checks. It reads metadata only and is reused by both `ClosingSource.load` and the pre-queue check in `ClosingDisplay.read`. After fresh authorization, a blocked statement returns an incomplete report with null figures and explicit per-company issues without payload reads, queue dispatch or worker ensure. Partial trends retain original async behavior while any member is eligible; an entirely blocked trend returns its reasons immediately. Detail/journal do not enqueue a known unavailable statement; existing controllers map the domain error to409/404. Cached results cannot bypass this fresh metadata check; authorization still precedes it. Source evidence is never marked verified by this path.

Relationship extension (no schema change): `ClosingAccess -> ClosingSelection -> incomplete reasons/UI`, or, when eligible, `versioned encrypted async preparation -> ClosingSource -> same ClosingSelection -> original SnapshotEvidence + exact lines -> financial engine`. Resolver code is included in the display dependency hash. No finance/role/company grants, worker/supervisor, lease or SAP query policy was changed. Original worker recycles its display child after each job; no busy process needs killing or queue purging.

UI dictionary: `display.prerequisites_incomplete=true` means a metadata blocker was found, while `display.status=READY` means the UI response is available, not that a financial report is accepted; report.plReady/cfReady remain false. `issues[].company/code` retain machine facts, translated by ClosingSelection.message. Error/worker-unavailable/poll-limit outcomes stop the skeleton and expose retry guidance. Readiness adds no persistent record/table; existing viewed/detail_unavailable audit and signed engineering completion cover this change.


## Actual metadata and validation ? 17 December 2026

No schema/migration or relationship changes. New service dictionary: ClosingMetadataAudit parses safe EDMX (no DTD/entities/network) and records entity/type/default/enum availability; ClosingSapMetadataReader performs bounded GET-only UDF/item reads after global SAP-manage and company Closing rights, repeating authorization/identity checks. SapPolicy adds exactly UserFieldsMD/CashFlowLineItems collection GET, outside sap.objects sync registry. No arbitrary SQLQueries/action or business write capability.

ClosingActualAudit authenticates full retained publication and each namespace/hash, then produces exact per-account ledger and separate P&L ledger with confirmed journal policy. P&L nonzero posting counts are retained even if monthly net cancels; closing/reversal cancellation cannot hide an unmapped account. Code fallback for null/empty COA Name records name_missing without changing identity or amounts. ClosingCashTransfers recognizes only complete balanced journals wholly between explicitly configured distinct cash accounts. Report/detail share the same exclusion; mixed or unproven transfers remain subject to assignment validation. Display dependency code includes this helper.

Definition dictionary extension: pl_journals.excluded_original_types is an explicit list of OriginalJournal enum strings; evidence_reference is mandatory when excluding types. User confirmed ttClosingBalance exclusion and SBU per CompanyDB. P&L current/prior/groups/KPI/detail share includePnlLine; relevant unknown OriginalJournal fails P&L readiness. GL trends and CF do not inherit the P&L exclusion. Every config change invalidates existing display dependency versions.

ClosingReportComparison dictionary: context binds company/source/version/environment/CompanyDB, currency, period, report/template, date/amount/sign basis, closing/reversal/dimensions/precision, definition checksum and snapshot/capture. Original export bytes must hash to provenance.original_sha256; report name/export date/file name/Finance reference required. Monetary differences use exact 4 decimals, percent 8, zero tolerance. Five statuses only: MATCHED/MISMATCH/UNMAPPED/DATA NOT AVAILABLE/NEED CONFIRMATION. Missing or provisional evidence cannot certify a match. Comparison and configuration status do not confer finance approval. No external-export import UI/schema is introduced.

```mermaid
flowchart LR
  SL[SAP existing Service Layer] -->|GET schema/UDF/items| MA[Authorized metadata audit]
  P[Signed retained snapshot + coverage] --> A[ClosingActualAudit]
  J[Confirmed P&L journal policy] --> A
  J --> R[ClosingReport and ClosingDetail]
  P --> R
  A --> V[Source-bound audit evidence]
  R --> V
  X[Official SAP export + identical parameters] --> C[ClosingReportComparison]
  V --> C
  C --> S[Five reconciliation statuses]
  MA --> V
```

Evidence artifact relationships: encrypted private UUID -> authenticated append-only audit checksum -> sanitized diagnostics/CSV manifest. No new persistent tables; no finance/source/role mutations. See actual validation handover for unavailable AACT history/templates, unfilled assignments, incomplete opening history and external-report requirements.

<!-- CLOSING_ALL_COMPANIES_20261222 -->
## Publication preparation and bounded reads - 22 December 2026

No migration or database relationship change. `ClosingDisplay` schedules missing original publications through `PrepareClosingPublication` on the existing display queue. Up to eight originals form one batch, ordered round robin by source. A batch yields between complete originals after 45 seconds; each original retains the existing worker deadline and exact integrity/coverage/journal validation. Fresh actor, tab, company, detail and source authorization precedes original reads. One failed source does not certify or suppress another source's preparation. Final statement selection still requires every selected company.

`ClosingPublicationPreparation` stores encrypted advisory scheduling markers: task key binds original snapshot attributes, exact source namespace/active version, cutoff, ledger requirement, resolved journal-balance rule, runtime database, key-set revision and validating code hashes. READY expires after four hours; sanitized FAILED after 60 seconds. These records contain no amounts and confer no approval or source authenticity. Original integrity and ledger caches last 24 hours, renewed only after their existing successful authentication; every final report still authenticates original identity, row payload hashes, signed evidence and coverage. A marker alone cannot authorize publication, and an unsigned appended row fails closed. Source/code/key changes invalidate the relevant task. No additional worker, memory ceiling, queue purge or global cache flush.

P&L projection and versioning select current and preceding month publications instead of opening history. The immutable-storage mutation fence and selected original authentication remain. Cash Flow and COA Trend can share authenticated all-COA monthly ledger prefixes; remaining selected movements still read original rows. A journal drawer first validates the entire selected source ledger and duplicate/COA coverage, then locates its journal only within the selected projection segments and reads that original publication. It does not expose journals outside the selected period or source.

UI status adds `phase=SOURCE_PREPARATION` and `progress={ready,total}` without amounts. No-progress observation ends after 600 seconds; only genuinely increasing positive original counts permit observation up to 1,800 seconds, with a 600-second idle limit. These are active-page observation bounds, not processing SLAs. Existing hidden-page, context, permission, worker and network termination behavior remains. No CSS/layout change.

```mermaid
flowchart LR
  A[Authorized Closing request] --> S[Exact source and period selection]
  S --> M[Encrypted advisory progress]
  M --> Q[Existing display queue / bounded original batches]
  Q --> I[Original integrity + signed coverage + journal checks]
  I --> L[Authenticated all-COA monthly ledger]
  I --> F[Final original authentication]
  L --> F
  F --> R[Report / selected detail / journal]
  R --> V[Final version check + encrypted display]
  V --> U[Existing Green Premium UI]
```

Audit additions: `closing.publication_prepared` records source/task/status without amounts; signed engineering reads, mapping inventory and detail checks bind artifact checksums. Finance mapping, official SAP comparison and financial approval remain distinct. See [all-company recovery evidence](../reviews/CLOSING_ALL_COMPANIES_20261222.md).
<!-- /CLOSING_ALL_COMPANIES_20261222 -->

<!-- CLOSING_DETAIL_TIMEOUT_20261222 -->
## Transaction drawer transport - 22 December 2026

No schema, financial formula, source validation or permission change. Detail and journal GETs use a request-local AbortController with a 25-second timeout. The drawer's parent controller is reserved for context replacement/close and forwards cancellation to its active GET or polling wait. At most three consecutive network/timeouts or 502/503/504 failures are retried; a valid 202 clears that failure count. Context/permission/session/worker/malformed responses stop directly. Every retry is the same GET; no POST replay. Replacing detail also cancels its old journal and clears previous detail state. Existing exact financial totals remain server-generated.

Pending detail/journal JSON now carries the existing advisory `phase` and `progress` fields without amounts. Positive increasing source counts alone permit the existing 1,800-second observation bound; default/idle is 600 seconds. Hidden-page polling pauses. Active request latency may add at most the bounded in-flight GET; neither window is a server processing SLA. No CSS or layout modification.

Closing version metadata now groups exact COUNT/MAX once per parent snapshot over all selected automatic sources, deriving both all-source row count and relevant-period count/MAX from that same query. It preserves `generation_count - all_parent_rows` storage-mutation invalidation, selected-snapshot count/MAX and original proof checks. It does not trust child namespace columns, approximate table statistics or a cross-request count cache. Future normal inserts still cancel out of the mutation fence, while relevant inserts and registered storage transitions invalidate the display. Existing immutable-schema fallback retains original row fingerprints.

```mermaid
flowchart LR
  C[COA/item click] --> P[Drawer parent cancellation]
  P --> G[Bounded request-local GET]
  G --> V[Fresh rights + exact version metadata]
  V --> W[Existing worker or verified result]
  W -->|202 + advisory progress| G
  W -->|200 + exact totals| D[Current drawer only]
  C -->|replace or close| X[Cancel previous GET/wait/journal]
```

Evidence: [detail timeout recovery](../reviews/CLOSING_DETAIL_TIMEOUT_20261222.md). The signed engineering receipt does not certify official SAP report matching or Finance approval.
<!-- /CLOSING_DETAIL_TIMEOUT_20261222 -->


<!-- CLOSING_DETAIL_FAST_20261223 -->
## Closing movement detail performance ? 23 December 2026

A local FAROS-only additive migration installs `closing_snapshot_read_generations`. AFTER INSERT/UPDATE/DELETE triggers on existing snapshot rows append the parent snapshot/source identity and a storage-mutation flag. UPDATE/DELETE of the generation log are rejected. Reader installation is gated by the completed migration plus the original immutable/storage schema contract. Relevant publication event COUNT/MAX and all-source storage-mutation COUNT/MAX replace repeated historical row/generation scans. COUNT is deliberate: a lower auto-ID transaction can commit after a higher one. Future-period INSERT events do not invalidate an earlier month; storage transitions still invalidate conservatively. Parent binding catches malformed child namespaces. No historical payload backfill is needed: the new code/version invalidates old displays and the original complete signed verification still runs before publication. A schema without the new contract retains the previous exact row-scan path.

The existing managed report worker prepares an encrypted movement-detail projection with a successful Cash Flow report. The report and projection share the actor, normalized filter, complete current dependency version, namespace, financial rules and implementation hashes. Both are published only after the final fresh version/permission check. A ready item/group click, search, page or current-month original journal reads that projection, avoiding separate full-ledger jobs for every target/filter. Existing ClosingDetail arithmetic checks whole detail against report, filtered totals and page subtotals; internal transfers/Unallocated rules remain canonical. Original journal chunks include all current-month journal lines, including noncash counterparts, under the selected source.

Chunks contain at most2MiB plaintext JSON each, a manifest at most8MiB and the complete projection at most64MiB; all are encrypted/authenticated with per-chunk SHA256 binding. A random build namespace and manifest-last publication prevent partial/chunk substitution reuse. Projection lifetime is4hours with a full fresh dependency/permission read before every request; the existing aggregate display lifetime remains15minutes. No version is cached across requests. Missing, corrupt, expired or superseded pieces return to canonical managed preparation without stale amounts. Oversized scopes retain the canonical path and do not make a valid report unavailable. Historical opening/closing-balance detail, P&L and Trend retain canonical detail preparation; this optimisation covers Cash Flow movement items/groups and their current-month journals.

ClosingFactStore reuses one authenticated fact model only within BankDisplayReadScope's short repeatable-read metadata transaction. Source identity, runtime database and signing keys bind the memo; every write/connection/transaction change invalidates it. The transaction ends before financial scans/worker preparation. There is no cross-request/job facts memo. Composite selection fetches completed eligible runs once rather than finding the same run separately for every snapshot. Current ACL checks remain before any cached amount.

```mermaid
flowchart LR
  Rows[Existing immutable snapshot rows] -->|parent-bound local triggers| G[Append-only Closing generations]
  Actor[Fresh Closing and company rights] --> V[Current metadata and COUNT/MAX generation version]
  G --> V
  Original[Full original signed verification] --> Report[Existing managed report calculation]
  Report --> Build[Encrypted monthly movement and journal chunks]
  Build --> Final[Fresh final version check]
  Final --> Manifest[Publish bound manifest and report]
  V --> Detail[Item / group / search / page / journal GET]
  Manifest --> Detail
  Detail --> Math[Canonical exact totals and page arithmetic]
```

Migration42 affects only local FAROS read invalidation; it never changes SAP or journal values. Existing source/audit/business tables and unrelated display readers remain unchanged. Rollback reader hunks first; retain populated generation guards/history and use forward repair. The migration rejects dropping a populated generation log. Operational cold source authentication is distinct from ready-detail click latency. See `docs/reviews/CLOSING_DETAIL_FAST_20261223.md` and dated evidence for measured results and limits; no network SLA, official SAP matching or Finance approval follows from engineering latency tests.
<!-- /CLOSING_DETAIL_FAST_20261223 -->


### Successful read audit contention follow-up

Native end-to-end retest identified a second independent delay: SMA journal HTTP11.898seconds with database10.503seconds overlapped a SAP publication holding the same actor row. SapSync's required actor lock and AuditTrailService's shared actor lock caused the successful read audit to wait; calculation and source verification were already ready. Neither financial publication locking nor the global signed audit service was changed.

For asynchronous Closing reads with the existing database queue, ClosingController now persists a `RecordClosingReadAudit` job before returning successful view/detail/journal data. The job implements Laravel ShouldBeEncrypted, retains original request UUID/actor, an individual receipt UUID, observation time and the same allowlisted environment/checksum/counts. No transaction rows, partner, amount or credential enter its payload. Existing display worker appends to the same authenticated immutable audit chain. Per-receipt lock and authenticated replay check prevent duplicate append; five bounded attempts/backoff and existing failed_jobs retain failures. A revoked permission after the read does not erase legitimate past access. Event occurred_at remains append time, with original observed time in description. No best-effort afterResponse callback or skipped audit is used. A failed queue insertion prevents successful response. Synchronous mode and negative access/source/financial audits retain their original path.

```mermaid
flowchart LR
  Allowed[Freshly authorized successful Closing read] --> Receipt[Encrypted durable existing jobs row]
  Receipt --> Response[Return verified detail]
  Receipt --> Worker[Existing display worker / bounded retries]
  Worker --> Locks[Original actor and audit-head lock order]
  Locks --> Audit[Original signed AuditEvent / original request UUID]
```

No additional table or worker/resource ceiling change accompanies this follow-up. Audit entity_type closing_read/entity_id receipt UUID distinguishes queued successful reads. The real controlled actor-row lock test is recorded separately from ordinary native browser timings. Initial5.758second MAP search and11.898second SMA journal failed observations are retained; they are not counted as passes. The application fix addresses actor/audit contention, while an arbitrary single-process development-server traffic queue is not a hard network SLA.


<!-- CLOSING_COMPANY_SWITCH_20261223 -->
## Company switch reuse, 23 December 2026
Supersedes repeated raw-row SHA scans in original-integrity cache lookup and the900second READY report lifetime above. `ClosingPublicationIntegrity` still authenticates a full original publication through SnapshotEvidence on every first cache miss. Under installed immutable source/audit guards plus the existing Closing generation migration, subsequent reads bind that proof to fresh complete snapshot/run/source/publication-audit metadata, reader/key/runtime identity and parent-bound append-only generation MAX+COUNT for all original rows, plus source storage mutations. No generation alone certifies content. Unsigned noncash rows, wrong child namespaces and legitimate storage transitions invalidate the proof; missing generation contract falls back to full raw storage identities, missing immutable/audit contract to canonical full reading. All reads occur in a consistent transaction; lower-ID late commits change COUNT.

READY report cache lasts at most14400seconds, matching CF projection retention. Nonreport display900seconds/failure60seconds remain unchanged. Exact fresh dependency versions and authorization still precede every read; no source identity/fingerprint is cached by a timer. First/new publications, changes and missing prerequisites retain original preparation/blocking behavior. No new table/column/index/trigger or SAP write; existing42 migrations and generation relationships remain unchanged.

```mermaid
flowchart LR
  Apply[Global company apply] --> ACL[Fresh Closing scope and permissions]
  ACL --> Version[Fresh metadata and exact generation fence]
  Version --> Report[Encrypted version-bound prepared report]
  Version -->|missing or changed| Queue[Existing bounded display worker]
  Queue --> Original[Full original authentication on proof miss]
  Original --> Fence[Encrypted proof bound to exact original state]
  Fence --> Report
```

See company-switch review for actual ready-render timings, first-preparation observations and rollback. Server socket recovery is operational maintenance; it does not certify Finance or SAP official report matching.
Closing-only operational GlobalSourceController apply now commits an encrypted ShouldBeEncrypted/ShouldBeUnique RecordClosingSourceAudit receipt to the existing database/display queue before the session change/redirect. It retains the original workspace module/source_context.changed action, company and request ID, an observed timestamp and context checksum. A per-receipt lock plus authenticated idempotent replay prevents duplicates; failed jobs/retries retain durable evidence. Permission checks still occur synchronously before queuing, and a later revocation cannot erase a past context event. Other menu apply and all rejections retain synchronous audit. No new relation/schema: existing jobs -> existing actor/company/audit_events only.
<!-- /CLOSING_COMPANY_SWITCH_20261223 -->


<!-- CLOSING_TREND_FAST_20261223 -->
## Verified monthly Trend consumer - 23 December 2026

ClosingTrendSeries reuses existing authenticated whole-month ledger sums, with prefix duplicate/segment/account guards and canonical journal fallback. ClosingReport skips unrelated P&L/CF arithmetic for Trend. ClosingDisplay stores every permitted catalog series under the existing exact actor/source/currency/period proof; only COA choice and chart mode are independent of that report identity. Selected series/matrix are projected for response; detail keeps its selection binding. Fresh authorization/publication/source/mutation/config/code checks and encrypted cache limits remain. Applied COA code/name stays visible and pending choices persist without inventing metadata. Original ledger writer, source evidence, JS/CSS, finance and schema are unchanged. Existing Company -> source -> publication -> authenticated monthly proof -> disposable series -> selected chart/table; no new ERD edge or persistent business entity. Initial changed-publication preparation remains separately required. See [review](../reviews/CLOSING_TREND_FAST_20261223.md) and [manual](../guides/CLOSING_TREN_COA.md).
<!-- /CLOSING_TREND_FAST_20261223 -->


<!-- CLOSING_TREND_CHART_20261223 -->
Trend-only parent aggregation follows source COA parent identities, preserves direct postings and deduplicates ancestor keys. Unmapped report basis uses explicitly labeled gl_closing (raw debit-credit), with full history required and Finance mapping still UNMAPPED. Partial scopes expose company components while total remains N/A; complete mappings unchanged. Search catalog retains all authorized choices with100option DOM bound. Index async metadata shares request-only evidence memo; no source/ledger/schema change. Detail uses the same descendants/sign and exact report-total guard. Review ../reviews/CLOSING_TREND_CHART_20261223.md; manual ../guides/CLOSING_TREN_COA_GRAFIK.md.
<!-- /CLOSING_TREND_CHART_20261223 -->


<!-- CLOSING_COA_CATALOG_20261224 -->
ClosingCoaCatalog provides authorized source-version/currency-qualified master identities independently of financial-history preparation. Complete original publication authentication and fresh mutation fences precede each encrypted bounded master-cache lookup; shared ClosingSource.accounts normalization retains exact report keys/policies. Pending/incomplete Trend index uses this catalog without adding financial sources/series or changing readiness. Existing Company -> SapDataSource -> completed SapSnapshot/rows/audit -> disposable catalog; separate full history -> financial report. No schema/ERD relation change. Review ../reviews/CLOSING_COA_CATALOG_20261224.md.
<!-- /CLOSING_COA_CATALOG_20261224 -->
