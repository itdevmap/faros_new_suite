> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [delivery](../reviews/phase-10-delivery.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/phase-09-architecture.md), [manual](../guides/user-manual-working-capital.md), [delivery/evidence](../reviews/phase-09-delivery.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

## Implemented through Phase08 — 2026-11-17

Canonical implementation detail: [Phase08 AP/Holding ERD, dictionary, locks and audit](../reviews/phase-08-architecture.md), [final cross-phase report](../reviews/phase-02-08-final-delivery.md). AP uses the shared AR document-evidence workflow with AP policy; immutable ap_settlements and holding_payment_links add four triggers. Holding requires both company AP grants plus Holding bank.match.view/bank.statement.view, three independent actors and fresh two-source evidence; attribution cannot alter AP/bank balances. Parser/download now authenticates signed scan events, not mutable clean flags. Production/live evidence unavailable. Historical blueprint sections below are not claims of completed later-phase features.


# MODULAR SYSTEM FLOWS (Mermaid)

## Implemented Phase 01 — login and shell

```mermaid
flowchart TD
 A[Open local Laravel app] --> B[Login form and CSRF token]
 B --> C[Normalize and validate credentials]
 C --> D{Rate limit and active user valid?}
 D -->|No| E[Generic error and sanitized auth event]
 D -->|Yes| F[Record login and regenerate session]
 F --> G[Dashboard with unavailable financial metrics]
 G --> H[Authenticated module tabs and empty states]
 H --> I[POST Logout with CSRF]
 I --> J[Audit logout, invalidate session and rotate token]
```

Routes: GET `/`, GET/POST `/login`, POST `/logout`, GET `/dashboard`, GET `/workspace/{module}` with server-side module/tab allowlists, and standard liveness GET `/up`. Only GET workspaces exist; there are no reconcile/approve/sync endpoints. JS tab loading reflects an actual HTTP request and falls back to regular navigation. Forms show pending only while submitting; no timed simulated success. All business flows below remain proposed.

## Bank Statement Intake
```mermaid
flowchart TD
 A[Manual Upload PDF/CSV/Excel] --> C[File Intake + Virus/Hash Check]
 B[Scheduled Email/Manual Fetch] --> C
 C --> D{File type}
 D -->|Text PDF| E[PDF Text/Table Extraction]
 D -->|Scanned PDF| F[OCR Worker]
 D -->|CSV/XLSX| G[Column Mapping]
 E --> H[Normalize Bank Transactions]
 F --> H
 G --> H
 H --> I{Balance/Duplicate/Completeness}
 I -->|Needs Fix| J[Review/Corrrection History]
 J --> I
 I -->|Valid| K[Review & Independent Approval]
 K --> L[Eligible for Bank Matching]
```

## Bank Reconciliation
```mermaid
flowchart TD
 A[Validated Bank Transactions] --> M[Matching Candidates]
 B[Period SAP GET to MySQL Snapshot] --> M
 M --> D{Exact / Group / Partial / Transfer?}
 D -->|Evidence sufficient| E[Review]
 D -->|Difference| F[Investigation + Proposed SAP Correction]
 F --> G[Manual Correction in SAP by Authorized User]
 G --> H[SAP Read-only Resync]
 H --> M
 E --> I[Independent Approval]
 I --> J[Immutable Bank Match Snapshot]
 J --> K[Bank-to-GL Cutoff Report]
```

## AR Reconciliation
```mermaid
flowchart TD
 A[AR Invoice SAP Snapshots] --> E[AR Allocation Engine]
 B[Incoming Payments/Credit Memos/Internal Reconciliations] --> E
 E --> F{As-of Cutoff Status}
 F --> G[Open / Partial / Settled]
 F --> H[Unapplied / Wrong BP / AR-to-GL Difference]
 H --> I[Review + External SAP Correction + Resync]
 I --> E
 G --> J[Approve Resolution & Versioned AR Snapshot]
```

## AP Reconciliation
```mermaid
flowchart TD
 A[AP Bills SAP Snapshot] --> E[AP Allocation Engine]
 B[Vendor Payments/Credit Memos/Internal Recon] --> E
 C[Holding Payments + Intercompany Clearing] --> E
 E --> F{Settlement Verification}
 F --> G[Open / Partial / Paid]
 F --> H[Unapplied / Wrong Supplier / AP-to-GL / Intercompany Issue]
 H --> I[Review + External SAP Correction + Resync]
 I --> E
 G --> J[Approve Resolution & Versioned AP Snapshot]
```

## Working Capital
```mermaid
flowchart TD
 A[Verified or Provisional Bank Cutoff] --> E[Weekly Cash Forecast]
 B[AR Collection Planning] --> E
 C[AP Payment Planning] --> E
 E --> F{Shortfall?}
 F -->|Yes| G[Holding Funding Proposal]
 G --> H[Finance Review & Approval]
 H --> I[Plan Snapshot, No SAP Posting]
 F -->|No| I
 I --> J[Management Report per Company and Account]
```

## Access & Audits
```mermaid
flowchart TD
 A[User Login] --> B[Role + Permission + Company Scope]
 B --> C{Authorized?}
 C -->|No| D[403 + Security Audit Event]
 C -->|Yes| E[Menu/Tab/Action]
 E --> F[Transactional State Change + Audit Outbox]
 F --> G[Independent Approval / SoD if financial]
 G --> H[Immutable Snapshot + Audit Evidence]
```

## Working Capital — Budget Mingguan and Budget vs Actual
```mermaid
flowchart TD
 A[Select Company, Bank, Week, Cut-off] --> B{Cut-off Evidence Complete?}
 B -->|Yes| C[Verified Opening Balance]
 B -->|No| D[Provisional or Missing: Require Review]
 C --> E[Prepare Weekly AR/AP Budget]
 D --> E
 E --> F[Select SAP Snapshot AR/AP for Weekly Plan]
 F --> G[Manager Budget Approval and Locked Baseline]
 G --> H[Validated Bank Actual and Classification]
 H --> I[Budget vs Actual and Variance]
 I --> J[Forecast Ending Cash]
 J --> K{Cash Shortfall?}
 K -->|Yes| L[Holding Funding Request and Approval]
 K -->|No| M[Weekly Report and Audit Snapshot]
 L --> M
```
SARIF-like status errors are not required. SAP remains read-only. Budget and funding approvals apply to FAROS only; no direct SAP transfers/journal posting.

## Phase02 real administration flow

```mermaid
flowchart LR
 A[Active session] --> B[Permission check]
 B -->|deny| C[Signed denial and 403]
 B --> D[Server filtered/paged records]
 D --> E[CSRF or same-origin protected form]
 E --> F[Locked permission and policy recheck]
 F --> G[Transaction mutation plus signed audit]
 G --> H[Redirect success or truthful validation error]
```

Admin tabs: Roles & Permissions, Pengguna, Company Access, Approval Workflow, Audit Trail. Sensitive audit view records audit.viewed. POST audit verification authenticates chain/head and records check. Native form pending prevents double submission; partial GET tabs preserve shell with loading/error/retry. No business finance or SAP mutation route in Phase02.

## Phase03 actual SAP flow

```mermaid
flowchart LR
 A[Admin registers allowlisted Testing source] --> B[Hidden CLI encrypted secret]
 B --> C[POST Login then GET metadata then POST Logout]
 C --> D[Independent scoped sync actor requests window]
 D --> E[Queued run with idempotency key]
 E --> F[Worker rechecks active permission and source version]
 F --> G[GET bounded pages in same namespace/window]
 G --> H[Atomic encrypted immutable snapshot plus signed audit]
 F --> I[Sanitized failed state]
 G --> I
```

Read-only policy resolves earlier Phase00 nested auth-suffix finding: exact resource and method enforcement now tested. SAP real connectivity still unavailable.

## Phase04 actual intake journey

```mermaid
flowchart LR
 A[Scoped manual upload] --> D[Type size active-content validation]
 B[Admin registers Gmail + independent owner consent] --> C[Scoped manual or enabled scheduled fetch]
 C --> E[Read-only Gmail and sender/window checks]
 E --> D
 D --> F[Private generated file + immutable source checksum]
 F --> G{Same account and checksum?}
 G -->|Yes| H[Reuse import + retain every origin]
 G -->|No| I[Quarantined import + signed audit]
 I --> J[Queue scanner]
 J -->|Not configured / error| K[Blocked quarantine + retry]
 J -->|Malware| L[Rejected]
 J -->|Clean matching checksum| M[Ready for Phase05 parsing]
```

Upload XHR uses actual byte progress, single-flight, HTTP success/error/duplicate feedback. Polling uses real DB states, no simulated completion. Existing local premium preview unchanged; operational mode on same route is explicit and production default. Scope/namespace controls apply at routes/services/queries, not only menu.

## Phase05 implemented flow

Clean private source → queued bounded exact parser/native OCR → source/row validation → PDF transcription correction with signed replay → maker submit → independent review → third approver immutable snapshot/canonical transactions. Structured files require mapping/source replacement. See ../guides/USER_MANUAL_PARSING_APPROVAL.md.

## Phase06 implemented

Approved canonical bank source + complete scoped SAP snapshot → exact partial/group GL-only draft → independent submit/review/approval → immutable allocation snapshot. Two fully matched opposite bank legs → transfer linking without new money. Bank-to-GL historical closing only complete earliest-JE history; unknown stays null. No AR/AP settlement or SAP posting.

## Phase07 implemented

Scoped completed SAP snapshot → exact dated source applications + economic dedupe/capacity → final Open/Partial only with complete ledger proof, otherwise Unknown → independent review snapshot. Source monetary/aging gaps null. Approval review never invents settlement or writes SAP.


## Bank master GL from SAP - 2026-11-17

Upload Manual -> bank registry form -> scoped company/environment/source/currency -> POST intake/sap-bank-gl -> authenticated/active/CSRF/throttle + admin.companies/sap.connection.manage -> bounded minimal readonly ChartOfAccounts -> search/select displayed FormatCode/name -> POST intake/accounts -> fresh exact internal Code verification -> locked source/version/permission/company recheck -> encrypted account + signed bank_gl.validated/bank_account.registered. Loading/empty/error/retry/stale responses cannot establish a valid selection. Source-free account remains explicitly unmapped. Catalog success does not mean bank statement imported, balance verified or approval granted. No SAP business mutation, new schema or phase transition. Details reviews/SAP_BANK_GL_DELIVERY.md and guides/USER_MANUAL_INTAKE_GMAIL.md.


## Approved CR A?E ? Report Center and Admin

Sidebar Laporan ? permitted kind ? authorize exact selected/peer scope ? reuse scoped evidence service ? preview ? capture immutable MGMTCR1 + signed header ? reauthorize before payload/export and after export generation. Legacy MGMT10.1 remains full-scope. Administration metadata/action/menu rights use existing RBAC; own net-new rights denied, effective last Admin protected. Approval Matrix draft ? independent publish ? frozen typed per-company binding ? canonical financial hard-policy checks plus current role restriction. See [contracts/ERD](../reviews/report-center-rbac-architecture.md) and [user manual](../guides/user-manual-report-center-roles.md).


## Global source switching ? 2026-11-17

Shared picker -> authenticated CSRF selection -> actor-bound session revision -> per-request permission/source-version revalidation -> financial query scopes and namespace inputs -> original module services/approval controls. Source change calls no SAP sync/provider. Conflicting module namespace or stale financial form revision returns409. Invalid/revoked source requires reselection without simulation fallback. Configuration-only users keep a safe source overview/403 shell. All-source context supports authorized consolidation; explicit SAP source limits one namespace. Existing cut-off/snapshot analysis remains module-specific. Authenticated same-session requests serialize via existing cache locks, preventing an older response from restoring a previous source. User guide: guides/USER_MANUAL_GLOBAL_SOURCE.md.


## Dashboard overview structural parity - 2026-11-17

Default operational Dashboard Ringkasan renders the accepted V3 overview, not Management Report filters. ManagementReports still enforces scope/evidence and records reports.viewed; OperationalDashboard presents its immutable evidence and authenticated SLA timestamps. Optional5-week CashReportService calculation requires working_capital.view on every selected company; uses previous/same Sunday cutoff, management date as-of, provisional=false. Missing rights/evidence leave optional series unknown; no alternate finance/approval engine. Filter & laporan rinci opens details=1; existing report tabs/capture/export/history retained. No relational changes. See reviews/DASHBOARD_LAYOUT_DELIVERY.md for evidence/limits.


## Canonical UI reverification - 18 November 2026

Dashboard details/non-summary and saved Management snapshots use ManagementPage/workspace.pages.management-report, same structure for empty fixture and authorized evidence. Fixture provider queries no finance/history and cannot capture/export; operations retain existing services. Payment/Credit, parsing table and Aging/GL frames remain present with unknown values on missing evidence; WC-report KPI selection depends on report kind, not data presence. No relational or business-rule change. Source/CSRF/revision/RBAC/approval/audit guards retained. See reviews/UI_REVERIFICATION_RESULT.md for route/dependency proof and real SMA UI evidence.


## Final Premium acceptance checkpoint - 18 November 2026

Global context -> unchanged authorized controller/service -> canonical page provider/view, for every available source. Inbox server filters select only permitted imported evidence; admin account pagination and financial upload selector are independent queries, grants precede selector cap. Master status POST -> locked admin/source/expected-state checks -> existing is_active -> signed metadata audit, financial history preserved. Oversized SAP snapshot read -> preflight budget refusal -> explicit canonical error, no partial totals or legacy fallback. See UI_FUNCTIONAL_TEST_REPORT.md for button/endpoint/controller/service/permission/tests and reviews/FINAL_PREMIUM_DELIVERY.md for relationships/remaining gates.
