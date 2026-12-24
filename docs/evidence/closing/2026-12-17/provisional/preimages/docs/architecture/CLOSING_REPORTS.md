# Closing reports — implemented read architecture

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

Remaining acceptance boundary: real source-specific P&L template mapping, cash-flow method/assignment interpretation and official SAP report samples. Native custom UDF presence is not semantic proof. No legal consolidation or FX conversion. Fixtures demonstrate technical contracts only; canonical business UAT is unchanged.

User clarification received during implementation: TableID AACT and OACT, aliases AA_CF_OPERASIONAL / AA_CF_INVESTASI / AA_CF_PENDANAAN / AA_LB_PROFIT / AA_LB_COST. All five corresponding `U_` fields exist in retained COA from all four active sources, with Y/N values. `ClosingUdf` preserves true/false/unknown separately, rejects unexpected values, and exposes master classification facts in COA choices without assigning an unverified financial formula. AACT is recorded as user-provided provenance, not treated as a Service Layer endpoint. `U_AA_GROUP_CF` identifiers remain opaque until their report meaning is proved. Actual native revenue enum is `at_Revenues`, verified by inventory and used in reader/fixtures; the initial synthetic `at_Income` assumption was corrected. No business output from that initial assumption is certified.
