> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [delivery](../reviews/phase-10-delivery.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/phase-09-architecture.md), [manual](../guides/user-manual-working-capital.md), [delivery/evidence](../reviews/phase-09-delivery.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

# FAROS SYSTEM ARCHITECTURE

## Actual Phase 01 boundary — 2026-11-16

`faros-app/` runs Laravel 13.42.0/PHP 8.5 with Blade, local CSS/JavaScript, session authentication and MySQL 8.4.3. No Node build is required. Dependencies are locked in composer.lock. The existing `demo/` is a separate synthetic prototype and is not mounted inside Laravel.

Only login/logout, account provisioning, authentication events and empty authenticated workspaces run today. Modules expose no business records or mutation actions. Authentication is enforced in route middleware; inactive users are revoked by middleware. Company data access and financial permissions are not opened before Phase 02 policies exist. SAP HTTP clients, source registration, email/OCR/matching/forecast services and business jobs below are future architecture, not delivered functionality.

```mermaid
flowchart LR
 Browser[Browser mint UI] --> Web[Laravel web routes and CSRF]
 Web --> Auth[Session auth and active-user middleware]
 Auth --> Shell[Empty module workspaces]
 Auth --> Events[Sanitized authentication events]
 Auth --> DevDB[(FAROS local MySQL 8 schema)]
 CLI[Hidden-password account CLI] --> DevDB
 CLI --> Events
 Tests[PHPUnit and browser QA] --> Guard[Exact testing target guard]
 Guard --> TestDB[(Separate MySQL testing schema/account)]
```

See `USER_MANUAL_FOUNDATION.md` under docs/guides for startup and `PHASE_01_DELIVERY.md` under docs/reviews for test evidence, migration impact and limitations. The diagrams below describe the intended complete product.

```mermaid
flowchart LR
  U[Users/Roles] --> APP[Laravel Web UI + API]
  APP --> RBAC[Policies + RBAC + SoD]
  APP --> Q[Jobs/Queue]
  Q --> E[Email Connector: Gmail/IMAP via permitted APIs]
  Q --> P[PDF Text / OCR / CSV XLSX Parsers]
  P --> ST[(Statement + Transactions MySQL)]
  Q --> SAP[Read-only Service Layer Adapter]
  SAP --> ERP[SAP Business One Companies]
  SAP --> SNAP[(SAP Source Snapshots MySQL)]
  ST --> M[Reconciliation Engine]
  SNAP --> M
  M --> W[Review/Approval/Issue]
  W --> FINAL[(Immutable Approved Snapshots)]
  SNAP --> WC[Weekly Working Capital]
  ST --> WC
  APP --> AUDIT[(Append-only Audit Events)]
```

## Boundaries
- `Bank Statement Intake`: sources are manual PDF, CSV/XLS/XLSX, email attachments; email is transport, not parser.
- `SAP Adapter`: GET entity reads, $metadata and allowed session authentication; no business writes. Production company credentials must be read-only in SAP authorizations.
- `Bank Engine`: compare bank transactions with bank GL journal lines and supporting payments, avoid double counting same payment+JE.
- `AR Engine`: BP subledger/invoices vs incoming payments/credit memos/internal reconciliations, open amounts as-of cutoff.
- `AP Engine`: BP subledger/vendor invoices vs outgoing payments/credit memos/internal reconciliation.
- `Working Capital`: bank cutoff evidence + AR/AP planned cash flows per company/week, holding transfers tracked, no false certainty when balances unverified.
- `Reporting`: separate operational snapshot, SAP snapshots, approved immutable match snapshots.

## Service Separation
Services: `SapSourceRegistry`, `SapServiceLayerClient`, `SapSyncCoordinator`, `StatementIntakeService`, `StatementParserRouter`, `BankMatchService`, `ArSettlementService`, `ApSettlementService`, `WorkingCapitalService`, `ApprovalService`, `AuditTrailService`.

## Runtime
Laravel 12 or supported secure release validated by Codex at actual bootstrap, MySQL 8/InnoDB, Redis queue when available. Background jobs: email polling, parse, SAP pagination, matching. Use cache for master dimensions and read dashboards; never cache approvals without invalidation.
