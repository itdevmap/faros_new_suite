> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Regresi per berkas dan provenance delta tersedia; business UAT tidak diubah. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 15 — Focused regression and final acceptance plan

PHASE A: no application runtime changes, no feature suite/full-app sweep or real financial UAT executed. [Catalogue](../../faros-v2/evidence/phpunit-test-catalog.txt) enumerates458 names/variants, not458 passes. Parser diagnostic is6 limited observations, with the auto invalid-date behavior recorded as a V2 gap. Do not update canonical UAT JSON from technical fixtures.

Each approved B slice tests changed menu and direct dependencies from [impact matrix](02-dependency-impact-matrix.md), with unit/service/HTTP/DB/UI negatives appropriate to that slice. Full final30-topic regression below is required when all V2 slices have actually been authorized/implemented, not as a default nightly sweep for documentation. Every result needs command/exit/log/time/source hash/expected/actual/PASS-FAIL-BLOCKED and screenshots where relevant.

## Master prompt30-topic mapping

| ID | Required topic | Existing family to reuse / delta to add |
|---|---|---|
| V2-T01 | Existing Dashboard | DashboardOperationalControls/CanonicalDashboard/OperationalDashboard; six-KPI vs old data, nulls, KPI routes |
| V2-T02 | Bank | BankPhase06/BankHttp/BankV3; current result + safe reservations |
| V2-T03 | AR | ArPhase07/ArHttp/ArV3; source applications/as-of |
| V2-T04 | AP | ApPhase08/ApHttp/ApV3; DP/credit contract and overapply negative |
| V2-T05 | OCR | ParserPhase05/StatementWorkflow/ParsingHttp; actual host OCR availability separate |
| V2-T06 | Email | GmailPhase04/IntakePhase04; readonly, sender/OAuth/attachment guard, unavailable provider BLOCKED |
| V2-T07 | SAP Sync | SapPhase03/SapTlsTesting/SapFrontendCredentials; bounded period, page/cancel/incremental delta |
| V2-T08 | Working Capital | WorkingCapitalPhase09/Integrity/Http/Funding/V3 only as affected; distinct approved plan/actual/funding |
| V2-T09 | Snapshot | SnapshotReadBudget/IntakeIntegrity/ReportCenterEvidence; full unused-field tamper, stale/source/window |
| V2-T10 | Approvals | ApprovalPolicyCr/TestingSingleActor*/SecurityPhase02; current policy, no score bypass |
| V2-T11 | Reports | ReportCenterRbac/ExportCr/ManagementReportsPhase10; immutable exports/rights and new metric provenance |
| V2-T12 | Multi-company | GlobalSource/CanonicalConfiguration; same-session source revision409, cross-source negative |
| V2-T13 | Multi-bank | MultiBankAccountAudit/SapBankGl/BankAccountStatus; >60 accounts with server paging, no hardcoded source |
| V2-T14 | CSV traceability | CsvAutoMapping/ParserPhase05/CanonicalStatement; new durable disposition/invariant tests1k/990+10 |
| V2-T15 | Duplicate upload | IntakePhase04/StatementWorkflow; exact retry/native collision/legitimate same amount/period overlap |
| V2-T16 | Incoming payment | Bank/AR fixtures; new metadata-confirmed payment→JE graph and economic dedupe |
| V2-T17 | Outgoing payment | Bank/AP fixtures; same, correct GL/direction/currency/remaining |
| V2-T18 | Down payment | **NEW contract tests required**: advance vs draw/cash, journal/payment linkage, net-zero and cancellation |
| V2-T19 | Credit memo | DocumentSettlement families + source-contract delta; base targets/refund/netting without false cash |
| V2-T20 | Journal | BankPhase06/BankTransfer; real Line_ID/economic keys survive resync |
| V2-T21 | Partial allocation | BankPhase06/AR/AP; exact residual and consumed + reserved capacity |
| V2-T22 | Complex allocation | Existing group/transfer tests + bounded many-to-many/fee/split tests; no balancing fake entry |
| V2-T23 | Company isolation | GlobalSource/Security/ReportCenter; route/service/query and revoked actor/source at execution |
| V2-T24 | Concurrent matching | **NEW multi-process MySQL test required**:10 actors same/different resource, retries/leases/reservations |
| V2-T25 | Missing statements | **NEW expectation tests required**: daily/monthly union, calendar/deadline/unconfigured/no-movement |
| V2-T26 | SAP unavailable | SapPhase03/provider fake + controlled actual read if authorized; no provider credentials in errors |
| V2-T27 | Approval policy | ApprovalPolicyCr + per-item batch; thresholds, actor independence, no self escalation |
| V2-T28 | Immutability | Existing SQL/model tests plus new sidecars/results; update/delete denial verified in guarded Testing, not actual finance |
| V2-T29 | SAP readonly | SapEndpointPolicy/SapPhase03; exact method/path including nested/batch/action/business writes forbidden |
| V2-T30 | Visual regression | Canonical pages/UiReverification + actual screenshots; reference size, loading/error/403/empty/responsive/long values |

## Explicit boundary negatives

Date7days eligible-search boundary versus8days excluded, both directions; ±7 does not override after-cutoff, source period or date type. Exact same amount/reference two economic candidates stays ambiguous. Unsupported/missing BP/reference/link/history cannot be compensated by score. Payment and JE aliases cannot allocate twice. Same transaction+amount may be valid distinct occurrences without native-id proof. Pending approval reservations excluded from official actual/finalized totals. Source switch/revoked grant/stale result/reviewer/policy invalidates pending action. Wrong source/CompanyDB/env/currency/control/account and hash tampering refuse.

Batch tests include mixed eligible/ineligible/unauthorized/stale, permission revoked mid-run, repeated request/item, failure after some committed items, one-item rollback and truthful summary/retry. Existing three-stage identity semantics and opted-in Testing exception tested separately from Production denial.

## Test environments and evidence

Synthetic contracts must be labeled and never inserted into Production/local operational business tables. Read latest test schema guard, evidence/data sources and concurrent tester ownership before preparing fixtures; no migrate:fresh. Test catalogue/historical merged-case reports do not imply a clean full invocation. Preserve initial failures and skipped/blocked runtime reasons. Actual SMA Testing UAT requires user-authorized business actions/source verification; PHASE A read-only audit does not provide it. Production/Staging/other real companies remain NOT TESTED until configured and authorized.
