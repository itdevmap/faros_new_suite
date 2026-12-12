> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Audit historis A; hasil implementasi dan batas SAP ada pada delivery. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 01 — Existing system audit

Status: PHASE A selesai sebagai audit/rancangan, bukan FAROS V2 implemented. Tanggal 18 November 2026 WIB. Baca [keputusan pengguna](00-user-decisions.md), [hasil verifikasi](17-test-execution-report.md) dan [scope/gate](16-implementation-scope.md).

## Evidence boundary

Audit mencakup inventaris first-party runtime, routes, controllers, services, models, migrations, canonical views/assets dan katalog tests; membaca alur kritis serta dependensi langsung. Vendor/generated storage/private business files dikecualikan dari audit source. Ini bukan review keamanan setiap baris vendor atau bukti semua kontrol telah dijalankan. Source manifest awal berisi 397 file dan symbol index 1.112 fungsi; [inventory](../../faros-v2/evidence/source-inventory-before.json), [symbols](../../faros-v2/evidence/source-symbols.json). Tanpa executable Git/.git, tidak ada klaim git clean/commit; [comparison akhir](../../faros-v2/evidence/source-comparison.json) menjadi evidence perubahan di jendela pengukuran.

Stack executable existing di `faros-app/`: Laravel13.42.0 menurut composer.lock, PHP CLI8.5.10, MySQL8.4.3. Backend Blade + local CSS/JS; `demo/` dan `laravel-starter/` bukan runtime pengganti. [Dependency versions](../../faros-v2/evidence/dependency-versions.json), [routes runtime](../../faros-v2/evidence/routes.json): 71 route; [test catalog](../../faros-v2/evidence/phpunit-test-catalog.txt): 458 named cases/variants, 63 Test files. Angka katalog bukan hasil execution.

## Database observed, SELECT-only

| Fakta | Local | Testing |
|---|---:|---:|
| Tabel / migrasi applied | 52 / 18 | 52 / 18 |
| Perusahaan aktif | 1 | 1 |
| Source SAP aktif | 1 | 0 |
| Rekening aktif | 2 | 1 |
| Mailbox aktif | 0 | 0 |
| Approved statement snapshot | 1 | 139 |
| Canonical bank transactions | 259 | 118 |
| SAP snapshot / rows | 2 / 19.492 | 98 / 1.098 |
| Reconciliation cases / snapshots | 0 / 0 | 101 / 95 |
| Bank allocations | 0 | 52 |

Testing mencakup retained synthetic history; tidak mewakili UAT nyata atau 13 perusahaan. Data lokal tidak dimodifikasi. [Local metadata/counts](../../faros-v2/evidence/database-local.json), [Testing metadata/counts](../../faros-v2/evidence/database-testing.json). Dua read-only audit-chain checks valid, masing-masing 1.149 dan 7.275 event pada snapshot pembacaan. Runtime hanya SELECT/INSERT/UPDATE/DELETE menurut metadata privileges; 0 trigger terlihat dengan akun runtime **tidak berarti trigger tidak ada**. Definisi trigger ada di migrations; verifikasi eksistensi lewat principal berhak TRIGGER belum dilakukan.

## Classification per component

| Komponen | Keputusan | Bukti kode aktual / gap |
|---|---|---|
| Arsitektur Laravel/MySQL/auth | REUSE | `composer.lock`, `bootstrap/app.php`, `Auth/AuthenticatedSessionController.php`; tidak rebuild |
| Web/API routes | EXTEND SAFELY | `routes/web.php`: authenticated web routes/CSRF; tidak ada dedicated V2 API/auto-match/job endpoints |
| Navigation/tabs | EXTEND SAFELY | `config/faros.php`, `layouts/dashboard-v3.blade.php`; reuse satu menu/tab, jangan duplikasi |
| Controllers/page providers | EXTEND SAFELY | `WorkspaceController`, `BankReconciliationController`, `DocumentReconciliationController`, `Support/*Page`; canonical `workspace.pages.*` |
| Company/source/CompanyDB | REUSE | `GlobalSourceContext`, `ApplyGlobalSource`, `SapRegistry`; selected source global, version/revision guards |
| Bank master → GL | REUSE | `StatementIntake::account`, `SapBankGl::verify`; source-scoped internal GL Code, account identity encrypted |
| Period SAP sync | EXTEND SAFELY | `SapSync`, `SapClient`, `SapSnapshotBuffer`; queued bounded period, no incremental checkpoint; Production blocked |
| SAP HTTP policy | NO CHANGE | `SapPolicy::request`: exact business GET + Login/Logout POST; preserve DNS/TLS/redirect guards |
| SAP evidence reader | EXTEND SAFELY | `SnapshotEvidence::readFinancial`, `FinancialEvidenceProjection`: bounded authenticated projection; raw consumer budgets retained |
| CSV/XLSX parser | EXTEND SAFELY | `SourceExtractor`, `CsvAutoMapper`, `StatementParser`; UTF-8 CSV/XLSX supported, `.xls` unsupported; auto parse can abort entire run |
| PDF/OCR | REUSE | `SourceExtractor::pdf`, `NativeOcr`, `PdfPreview`; native tool/runtime depends on host; no new live scan/OCR claim |
| Email transport | EXTEND SAFELY | Gmail readonly OAuth/fetch/attachment intake; no general email-body parser/IMAP; pre-import selection missing |
| Import idempotency/private quarantine | REUSE | `StatementIntake::upload`, `assertCleanEvidence`; account+checksum dedupe, signed clean evidence |
| Row-level completeness ledger | ADD NEW | No normalized durable Accepted/Rejected/Duplicate/Unresolved row ledger; result encrypted per parse run |
| Statement review/approval | REUSE | `StatementWorkflow`, `StatementAutoSubmit`; auto-submit is not approval; canonical transactions created at approval |
| Matching/allocation core | EXTEND SAFELY | `BankReconciliation::prepare`, `ReconciliationWorkflow`: GL-line allocations/capacity and atomic approved publication |
| Candidate discovery/ranking | EXTEND SAFELY | Current controller computes same-direction GL candidates for selected transaction; weights 40/30/30 hardcoded; no ±7-day filter |
| Payment/document recommendation graph | ADD NEW | Current bank candidate identity JE/line only; IP/OP/DP/credits relation evidence not full V2 graph |
| Per-transaction matching state/auto-match | ADD NEW | No durable current state for every canonical transaction; no automatic all-account matching job |
| Command Center/exception assignment | ADD NEW | Existing report exceptions are read aggregates; no persistent assignment/SLA task queue or full account matrix |
| AR/AP shared settlement | EXTEND SAFELY | `DocumentSettlement`, AR/AP policy subclasses; real source allocations, missing proof → unknown; DP/net credit gaps |
| Approval policies/RBAC | REUSE | `ApprovalPolicy`, `AccessControl`, `TestingWorkflowAccess`; independent Production actors, explicitly opt-in Testing exception |
| Business batch orchestration | ADD NEW | Multi-allocation case exists; per-item bulk eligibility/result ledger for many cases absent; policy publish batch is unrelated |
| Snapshot/cut-off/audit | REUSE | Immutable source/statement/recon/cash/report families; hash/audit/version guards; history gaps stay unknown |
| Working Capital | NO CHANGE | `CashEvidence`, `CashWorkflowService`, `CashReportService`; preserve nine tabs, baseline vs plan/actual/funding |
| Reporting | EXTEND SAFELY | `ReportCenter`, `ReportRegistry`, `ManagementReports`, `ReportExport`; reuse entitlements, private immutable exports |
| Scheduler/jobs | EXTEND SAFELY | `routes/console.php`, four existing Jobs; add V2 jobs only after scope gate, preserve leases/retries |
| Frontend/design system | EXTEND SAFELY | Forest/mint V3 local assets/Blade; new master contains six KPI versus existing four-card dashboard composition |
| Migrations/tests | REUSE | 18 applied additive historical migrations; catalogue tests mapped in [15](15-regression-test-plan.md); no migration/test rewrite now |

## Highest-priority findings

| ID | Severity / status | Finding |
|---|---|---|
| V2-01 | P0 GAP | CSV auto invalid date/shape may fail whole run without row disposition inventory; [6 diagnostic probes](../../faros-v2/evidence/parser-diagnostic.json) reproduce behavior |
| V2-02 | P0 GAP | All accepted rows not durably assigned one active matching state; visibility depends on statement approval/source/window filters |
| V2-03 | P0 GAP | Bank payment/JE economic dedupe and metadata-confirmed relationship graph required before auto-match |
| V2-04 | P0 DESIGN | Provisional auto-match before approval requires reservation protection; finalized allocations currently consume only after approval |
| V2-05 | P1 GAP | No configured statement obligations/missing detection with daily+monthly overlap semantics |
| V2-06 | P1 GAP | Candidate pagination slices an in-memory full list; repeated full integrity reads and per-line capacity queries threaten responsiveness |
| V2-07 | P1 BLOCKED-SOURCE | DP/credit netting and complete historical/as-of evidence remain incomplete in SMA; no capacity guard relaxation |
| V2-08 | P1 GAP | 13-company/60-account/10-user benchmark not executed; current configured scope is smaller |
| V2-09 | P1 VISUAL-DELTA | Six-KPI master versus existing four-card UI; preserve existing information while adding targeted V2 composition |
| V2-10 | LIMITATION | Trigger visibility, no configured live Gmail, no Production/Staging source verification, missing secondary `FAROS_V2_UI_Reference.png` |

Latest historical functional context: [SMA readiness delivery](../reviews/sma-reconciliation-delivery.md) and [verification](../../evidence/sma-reconciliation/2026-11-18/verification-summary.json). Memory repair already exists; do not restart that repair or call all data ready. This audit does not rerun its historical 75-case result or actual Bank/AR/AP probes.
