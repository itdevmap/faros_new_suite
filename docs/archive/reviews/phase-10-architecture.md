> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase10 — Reporting architecture, ERD and data dictionary

Implemented on existing Laravel13/PHP8.5/MySQL8.4/Blade/local JS stack. No SAP network request, business posting, approval transition or changed reconciliation engine. Existing Dashboard gains explicit operational mode (automatic Production), while accepted local/testing fixture Dashboard remains separate. User accepts09 and authorizes10 only; hardening11/UAT12/deployment remain gated.

## Journey and contracts

Open existing Dashboard → choose permitted companies/environment/currency/period and AR/AP control accounts → inspect Ringkasan/Bank/AR/AP/Exceptions/SLA/Closing Readiness → drill into existing guarded workspace → capture immutable report → reopen historical capture/private CSV. Capture is not financial approval or global closing certification. Dynamic filter/drilldown/export pattern informed by [official Odoo reporting](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting.html); FAROS mint theme/branding/code retained. Visual references assets/ui08/09 and V3Dashboard01; do not copy illustrative connected/progress/numbers.

Existing GET /dashboard?mode=operational; POST /management/reports; GET /management/reports/{report}; GET /management/reports/{report}/export. Web session/active-user/CSRF and repeated service permissions. New ManagementReportController → Reporting/ManagementReports → existing CashEvidence/ReconciliationWorkflow/SnapshotEvidence → existing MySQL immutable source records. No new queues/network adapter; bounded synchronous read/capture shows actual pending state. Shared navigation uses existing partial navigation. Error/empty/success/manual retry without timed fake progress.

```mermaid
flowchart TD
 A[Authenticated report viewer] --> B[Company and underlying module rights]
 B --> C[Explicit period currency source scope]
 C --> D[Bank cutoff canonical matched transactions]
 C --> E[Latest whole-control approved AR and AP reviews]
 C --> F[Signed workflow timestamps and exceptions]
 D --> G[Nullable scoped consolidation and readiness]
 E --> G
 F --> G
 G --> H[Immutable encrypted report plus signed audit]
 H --> I[Recheck every member and peer before read or private CSV]
```

## Data model

Additive migration000012 creates exactly one table; original14 migrations and financial schemas preserved. Two UPDATE/DELETE SQL guards. Down refuses any populated report, including synthetic Testing history. Empty guarded Testing down/up exercised only before browser captures. Runtime remains CRUD-only; dedicated loopback migrator owns DDL. No local financial fixture seeding/password reset.

```mermaid
erDiagram
 users ||--o{ management_reports : creator_retained
 companies }o--o{ management_reports : JSON_authorized_members
 sap_snapshots }o--o{ management_reports : immutable_payload_provenance
 reconciliation_snapshots }o--o{ management_reports : whole_control_review_provenance
 approved_statement_snapshots }o--o{ management_reports : bank_coverage_provenance
 audit_events }o--|| management_reports : authenticated_capture_event
```

JSON/provenance relationships are logical references, not SQL FKs; header creator is a restrictive SQLFK. Snapshot source records/audit already immutable; originals retained. This report adds no financial settlement/allocation rows.

| Column/index | Type and behavior |
|---|---|
|id|UUID primary key|
|creator_id|unsigned bigint restrictive usersFK, no audit actor deletion|
|environment/currency_code|varchar16/3, exact Testing vs Production and one currency|
|period_start/cutoff|DATE, inclusive financial period; cutoff<=today in Asia/Jakarta (including00:00–06:59 before UTC date changes), max366days|
|member_company_ids|JSON numeric sorted unique access-member IDs, includes selected companies and related transfer peers whose workflow evidence used|
|payload|encrypted longtext array: MGMT10.1, validated parameters, access members, UTC capture time, company/bank/control/exception/SLA rows and nullable group totals|
|content_hash/request_key|SHA256 char64 payload hash/hashed UUID request key; unique creator+request prevents duplicate capture|
|captured_at|UTC datetime(6); bound to payload; workflow state is captured now, not historical time travel|
|scope index|environment+currency_code+cutoff; history further JSON subset-filtered by currently permitted members|
|immutability|management_report_u/d reject all UPDATE/DELETE; model hides encrypted payload/request key from serialization|

## Evidence and aggregation

Every selected company requires reports.view AND bank.match.view, bank.statement.view, ar.view, ap.view with active company view grant. System Admin has none implicitly. Empty/inaccessible scopes refused, selectors cannot override service authorization. Export additionally reports.export for every selected/related member. Seven existing finance/read roles retain reports.view; only Manager, Business Control and Management receive additive reports.export metadata; no existing user role or financial approval assignment. Underlying rights also filter history before decrypt; reopen/export checks full stored member list including revoked peers.

Bank: active same-currency accounts and current active source namespace; invalid company/source/env mapping refuses rather than discloses foreign metadata. Existing CashEvidence cutoff authenticates statement/file/approval/current SAP/GL history; VERIFIED vs provisional/missing/invalid remains distinct. Approved statement intervals must cover full selected period. Canonical transaction table scanned once, overlapping statement links not summed. Exact fully matched movement is known subset; final receipts/payments null unless cutoffVERIFIED+full period coverage+all canonical transactions fully matched. Genuine completed empty period0 allowed. Closing bank-vs-GL difference uses comparison.closing_difference. All balance/flow arithmetic Decimal20,4, UI string formatting (no binary float money). Transfers are bank movement, never AR/AP settlement or added a second time to group cash.

AR/AP: per active source and explicitly selected control account, exact cutoff/currency/current namespace. Choose latest signed approval sequence among whole-control (card_code=null) snapshots only; BP-specific reviews cannot establish whole-control totals. Snapshot hash/current case namespace/three actors/signed completion/current source coverage authenticate evidence. New sync/source version makes prior review stale for current report; immutable historical report remains readable with current rights. Open amounts/unknown/GL difference/aging upper bounds retain source semantics; approval alone does not resolve unknown. Approved revisions never summed together. Internal review result needs_evidence stays incomplete.

Each company readiness covers active same-currency banks and selected AR/AP controls per active source ONLY. Requires nonempty bank/source scope, every bank/control evidence complete/balanced and no applicable unresolved workflow/exception. Old open workflows carry forward even before report period; completed SLA workflows selected within period. No records, missing selected controls/source/history/coverage, stale reviews or unclassified uncertainty cannot become0/100%ready. READY_IN_SELECTED_SCOPE is not legal/statutory/global company closing approval. Group currency totals null if any member value unknown; known subset explicitly separate. Different currencies not converted or combined. Holding/funding not added to financial totals again.

SLA: signed created/submitted/reviewed/returned/approved event timestamps, current captured workflow status; end-to-end elapsed from creation to approval or capture, not unsupported stage business-day SLA. User selects1–8760hour analysis threshold; breached flag is a comparison, not a contractual SLA policy. Workflow state tampering/authentication failure refuses report. Timestamps available in immutable payload; UI shows elapsed/status/threshold and reference. Report captured_at indicates snapshot of current workflow, even if financial cutoff historical.

## Integrity, audit and limits

Capture locks fresh selected-user/grants, verifies full audit chain, computes coherent database-read snapshot, persists report+reports.captured atomically. Request replay returns same report only if parameters identical; changed request conflict refuses. Open verifies payload hash/header scope/currency/period/time and authenticated capture event before rendering. reports.viewed/captured/opened/exported/rejected/catalog_extended audit metadata contains IDs/hash/counts/reason only, no raw PII/credentials. Capture failure rolls back report; rejection appended after rollback. CSV authenticated/no-store/formula-neutralized. No actual env/key/password in evidence/source archives.

Bounds:100companies/accounts/active sources,100statements per bank,1000review versions per source/module and1000applicable workflows,10000canonical transactions total,366inclusive financial days. Oversize rejects rather than truncating into a supposedly complete total;1k/10k/100kcompany selections rejected before wildcard validation expansion. Main rows15/history10 server pagination; calculations necessarily process full bounded scope before slicing display. Large-scale P95/100k source throughput and optimization remain Phase11; single local benchmark is not production load proof. SAP history/metadata identities, Gmail OAuth, real scanner/workers and bank UAT remain external; positive fixtures are explicitly isolated Testing contracts.

## Rollback and continuation

Restore only owned source changes after comparing before/current hashes. Keep shared signed-audit current locking-read fix and separately delivered SAP credentials amendment. Do not drop populated management_reports/snapshot/audit tables; use forward repair, preserve captures/history and revoke own QA scope. Phase10 delivery supplies observed tests/screenshots/performance/manual/source index. Stop for user review before Phase11.

Control-selection limit: one AR code and one AP code per request, applied to each selected active source. Different company account coding/multiple controls require separate scoped captures; no automatic consolidation account mapping or claim that all company controls were covered.
