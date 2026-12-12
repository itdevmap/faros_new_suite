> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS New Suite — Konteks Aplikasi Berdasarkan Source

> **Cakupan dan metode.** Dokumen ini merangkum repository `faros_new_suite` pada branch `main`, commit `d72d9cdf805c769b8ebcb15568c91a6b531eb039`. Pemeriksaan bersifat statis terhadap source/configuration/dokumentasi yang tersedia; tidak menjalankan aplikasi, test, migration, seeder, job, SAP, Gmail, atau operasi yang mengubah data. `VERIFIED FROM SOURCE CODE` berarti jalur atau perilaku ditemukan pada kode, bukan klaim runtime atau produksi. Referensi baris memakai path relatif dari root repository `faros_new_suite`. Nilai rahasia dan data pribadi tidak disalin.

## 01. Executive Summary

**Pembaruan 9 Desember 2026.** Registry menambahkan Master Data dan mengganti label sidebar Rekening Koran menjadi Dokumen Bank. Master Bank, rekening existing, kartu kredit, parsing kartu, review dan approval kartu memakai tabel dan izin yang dijelaskan pada [implementasi Master Data dan Dokumen Kartu Kredit](faros-master-data-credit-card-implementation.md). Inventaris di bawah tetap mendokumentasikan baseline d72d9cd.

FAROS adalah aplikasi Laravel server-rendered untuk mengelola intake rekening koran dan bukti SAP, rekonsiliasi Bank terhadap GL, analisis settlement AR/AP, aktivitas Working Capital, otorisasi, audit, dan laporan. Aplikasi utama yang saat ini berisi implementasi berada di `faros-app/`; `demo/` adalah prototipe PHP/JSON/browser terpisah dan `laravel-starter/` adalah starter/artefak awal, bukan runtime utama. Bukti implementasi fase 02–10 berada dalam migrations, services, controllers, views, dan tests, meski sejumlah README/config masih menyebut Phase 1.

SAP diakses aplikasi melalui adapter internal yang berkomunikasi langsung dengan SAP Business One Service Layer. Kode membatasi operasi bisnis ke GET; POST hanya untuk Login/Logout sesi. Gmail API dipakai untuk intake attachment. Tidak ditemukan GateKeeper sebagai jalur integrasi aktif aplikasi ini. Rekonsiliasi dan approval menyimpan state/evidence FAROS; tidak melakukan posting/update dokumen SAP.

Rekonsiliasi Bank dan matching menggabungkan transaksi bank yang telah disetujui dengan snapshot JournalEntries/ChartOfAccounts SAP, pemetaan akun GL, cutoff, dan evidence audit. Kandidat diberi skor untuk ranking, tetapi eligibility berasal dari hard constraints. Otomatisasi dibatasi ke kandidat exact dan reference kuat; usulan grup tidak pernah auto-match. AR/AP memakai `DocumentSettlement` bersama untuk menghitung bukti aplikasi pembayaran, saldo terbuka yang dapat dibuktikan, aging, dan kelengkapan terhadap GL. Nilai yang tidak terbukti tetap `null`/unknown.

**Klaim runtime dibatasi:** Git awal bersih, tetapi working tree tidak diperiksa ulang setelah pembuatan dokumen. Source statis menemukan 112 deklarasi route web, 7 modul menu dengan 42 tab/submodul bernama, 33 migration, 71 tabel `Schema::create`, 51 model, 122 service, 12 job, 141 Blade view, dan 124 file test PHP. Tidak ada test atau runtime route list yang dijalankan untuk pekerjaan dokumentasi ini.

## 02. Application Identity & Repository State

| Item | Temuan |
|---|---|
| Nama/fungsi | FAROS, aplikasi rekonsiliasi bank dan working capital; fokus penggunaan pada Finance, Accounting, Supervisor, Manager, Business Control, Management, dan Administrator. `faros-app/config/faros.php:3-15`, `faros-app/config/security.php:26-33` |
| Git | `main`, commit `d72d9cdf805c769b8ebcb15568c91a6b531eb039`; awal pemeriksaan `## main...origin/main` tanpa perubahan lokal. |
| Aplikasi utama | `faros-app/` (Laravel). |
| Artefak lain | `demo/` (PHP + file JSON + HTML/CSS/JS statis), `laravel-starter/` (starter minimal), `docs/`, `assets/`, scripts peluncuran, `00_START_HERE/`. |
| Current status docs | `docs/CURRENT_PHASE.md` menyebut Phase 10 lokal selesai 17 Nov 2026; `README_CODEX.md` dan `faros-app/README.md` juga menyatakan beberapa pekerjaan sudah delivered, tetapi sebagian README aplikasi utama masih menggambarkan Phase 1. Status tersebut dokumentasi, bukan verifikasi runtime. |
| Instruksi repo | `AGENTS.md` meminta pemisahan Testing/Production, SAP business read-only, permission backend, bukti tes nyata, dan menjaga data. Instruksi rinci lama adalah kebijakan repo, bukan bukti kondisi eksekusi saat ini. |

## 03. Technology Stack

| Lapisan | Aktual dari source/config |
|---|---|
| Backend | PHP `^8.3`, Laravel Framework `^13.0` (README menyebut lock versi 13.42.0); Composer lock tersedia. `faros-app/composer.json:12-17` |
| UI | Blade server rendering, CSS dan JavaScript vanilla di `public/css`, `public/js`; tidak ditemukan `package.json` pada `faros-app`, sehingga tidak ada build Vite/npm untuk app utama. |
| Database | Default `mysql`; juga konfigurasi driver MariaDB, SQLite, PostgreSQL, SQL Server dalam konfigurasi Laravel umum. Aplikasi dan SQL trigger/migration mengandalkan fitur MySQL. `faros-app/config/database.php:...` |
| ORM/queue/cache | Eloquent; queue default `database`; cache dapat menggunakan database/file sesuai env/config. Beberapa cache/lock eksplisit memakai file driver. |
| Dependency domain | Laravel HTTP Client/Guzzle, Symfony/Laravel components, `brick/math`/BCMath untuk presisi jika tercantum Composer; parser dan OCR memanggil executable lokal sesuai konfigurasi. Verifikasi daftar lengkap di `faros-app/composer.json` dan lockfile. |
| Integrasi | SAP B1 Service Layer dan Gmail API; pemindai malware melalui ClamAV bila terpasang; parser/OCR native command menurut config. |
| Tests/style | PHPUnit/Pest dependency dan test suite tersedia. Tidak ada eksekusi test/Pint/static analysis pada analisis ini. |

## 04. Repository Structure

| Folder/file | Peran yang ditemukan |
|---|---|
| `faros-app/app/Http/Controllers` | Controller UI dan endpoint form/action: workspace, auth, bank, AR/AP, SAP, intake, Gmail, report, working capital, administration. |
| `faros-app/app/Http/Middleware` | Active-user check, global source context, request identifier, session recovery. |
| `faros-app/app/Http/Requests` | Validasi Form Request login; banyak aksi domain memvalidasi menggunakan Laravel Validator di service/controller. |
| `faros-app/app/Models` | Model Eloquent untuk user/security, import/statement, SAP snapshot, rekonsiliasi, matching, AR/AP, working capital, reports/audit. |
| `faros-app/app/Services` | Logika domain dan integrasi; subfolder `Reconciliation`, `Sap`, `Parsing`, `Intake`, `Gmail`, `Reporting`. |
| `faros-app/app/Jobs` | Pekerjaan SAP, intake/scan, parsing, matching, AR/AP analysis, batch, projection. |
| `faros-app/app/Support` | Decimal, dashboard/read model, presentation helpers, evidence utilities. |
| `faros-app/routes` | `web.php`, command/scheduler `console.php`, runtime command files untuk SAP/intake/reconciliation. Tidak tampak API REST terpisah. |
| `faros-app/database/migrations` | 33 migration, 71 deklarasi tabel unik langsung `Schema::create`, tambahan alter/index serta SQL triggers. |
| `faros-app/resources/views` | 141 Blade views; workspace canonical/premium, pages, auth, operational pages dan partials. |
| `faros-app/public/css`, `public/js` | 29 CSS dan 29 JS file (jumlah file langsung di direktori masing-masing yang terhitung); UI dikelola native tanpa bundler app. |
| `faros-app/tests` | 124 file test PHP terinventarisasi, mencakup banyak feature/domain area. |
| `docs/` | Arsitektur, phase plan/delivery, reviews, guides, UI specs, evidence dan UAT. Dokumen delivery bersifat histori; baca tanggal/phase dan cross-check kode. |
| `demo/` | Demo terpisah, bukan data/runtime Laravel: `demo/public/index.php`, `app.js`, `style.css`, `demo/data/*.json`. |
| `laravel-starter/` | Kerangka/arsip foundation dengan app/config/database; jangan disamakan dengan `faros-app`. |

Konvensi dominan: class PHP PascalCase, method camelCase, table snake_case plural, UUID untuk banyak bukti finansial, `company_id`/`sap_data_source_id`/`environment`/`company_db` untuk source scoping. Service domain mengandung logika; controller mengadaptasi HTTP/form; views dipilah per module/tab/partial. Beberapa file lama/minified/compact satu baris mengurangi konsistensi keterbacaan.

## 05. System Architecture

### Diagram sistem aktual

```mermaid
flowchart LR
  U[Browser user] -->|session + CSRF| L[Laravel faros-app]
  L --> R[Routes + middleware]
  R --> C[Controllers]
  C --> S[Domain services]
  S --> DB[(MySQL application database)]
  S --> Q[(database queue / jobs)]
  Q --> W[Queue workers / Artisan work commands]
  W --> SAP[SAP Business One Service Layer]
  W --> GM[Gmail API]
  W --> AV[Local scanner / OCR / parser executables]
  C --> V[Blade views]
  V --> U
  S --> AU[Audit events + hashes]
```

### Request lifecycle

```mermaid
sequenceDiagram
  actor User
  participant Route as web.php
  participant MW as auth, active, session/source middleware
  participant Controller
  participant Service
  participant DB as MySQL
  User->>Route: GET/POST
  Route->>MW: CSRF/session + route middleware
  MW->>Controller: authenticated request
  Controller->>Service: validate, authorize, execute
  Service->>DB: scoped reads / transaction / audit
  Service-->>Controller: view model or state
  Controller-->>User: Blade or redirect/JSON status
```

Route utama berada di `faros-app/routes/web.php:21-154`; middleware aliases di `faros-app/bootstrap/app.php`; service dipanggil langsung melalui container `app(...)`. Request ber-auth diblokir dengan session lock 120 detik dan wait 15 detik (`web.php:152-154`) untuk menghindari response lintas-tab memulihkan source context yang usang. Aksi login/source/dashboard/report mulai di `web.php:21-39`; route business modules berada di `web.php:40-146`.

### Integrasi dan background processing

```mermaid
flowchart LR
  Controller -->|dispatch afterCommit| Queue[(jobs table)]
  Queue --> SAPJob[SyncSapPeriod / PrepareBankGlOpening]
  Queue --> InJob[ScanStatement / ParseStatement]
  Queue --> MatchJob[MatchBankAccount / FinalizeBankMatchingRun]
  Queue --> DocJob[AnalyzeReceivables / AnalyzePayables]
  SAPJob -->|HTTPS; GET data, POST session| SAP[(SAP B1 Service Layer)]
  InJob --> CLAM[ClamAV / parser executable]
  InJob --> GmailJob[FetchGmail]
  GmailJob --> Gmail[(Google Gmail API)]
  MatchJob --> Snapshot[(immutable SAP snapshots)]
  DocJob --> Snapshot
```

### Intermodule architecture

```mermaid
flowchart TD
  SAP[SAP source + snapshots] --> BANK[Bank/GL reconciliation]
  SAP --> AR[AR analysis and settlements]
  SAP --> AP[AP analysis and settlements]
  Intake[Upload/Gmail intake] --> Parse[Scan, parse, validate, approve statement]
  Parse --> BANK
  BANK --> WC[Working Capital actual/funding/holding]
  AR --> WC
  AP --> WC
  BANK --> Report[Dashboard and report center]
  AR --> Report
  AP --> Report
  WC --> Report
  Security[RBAC + company/source context] -. scopes .-> BANK
  Security -. scopes .-> AR
  Security -. scopes .-> AP
  Audit[Audit chain/evidence] -. verifies .-> BANK
  Audit -. verifies .-> SAP
```

## 06. Complete Module Inventory

Tujuh modul menu dideklarasikan dalam `faros-app/config/faros.php:5-14`. Ada juga dashboard, context/source picker, Report Center dan Management Reports. Kategori status: `IMPLEMENTED` = jalur kode dan penyimpanan ditemukan; bukan jaminan aktif/teruji di runtime.

| Module/submodule | Purpose, input → process → output | Main components/data | Permission/status |
|---|---|---|---|
| **Rekening Koran / Statements**: Email Inbox, Upload Manual, PDF OCR Review, Spreadsheet Mapping, Review & Approval, Riwayat | Upload manual atau Gmail → quarantine/hash/scan → parse & normalize → koreksi/review/approve → immutable approved statement snapshot dan bank transactions. | `IntakeController`, `ParsingController`, `StatementIntake`, `StatementParsing`, `StatementWorkflow`, `CsvAutoMapper`; tables `bank_accounts`, `statement_imports`, `statement_origins`, `statement_parse_runs`, `bank_statements`, `statement_import_rows`, `bank_transactions`, `statement_approvals`, `approved_statement_snapshots`. | `bank.statement.*`, `admin.email`; `IMPLEMENTED`; Gmail/OCR/ClamAV actual use depends on configuration/worker. |
| **Rekonsiliasi Bank**: Matching, Command Center, Transfer, Selisih & Issue, Bank-to-GL, Laporan | Approved bank movement + SAP GL snapshot → match/allocate/transfer/compare → draft and reviewer/approver workflow with frozen snapshot. | `BankReconciliationController`, `BankMatchingController`, `BankReconciliation`, `SmartBankMatching`, `BankCandidateGraph`, `ReconciliationWorkflow`; `reconciliation_cases`, `reconciliation_snapshots`, `bank_allocations`, `bank_matching_*`, `reconciliation_tasks`. | `bank.match.*`, `bank.statement.view/approve`; `IMPLEMENTED`, but approval is FAROS evidence only; no SAP posting. |
| **Rekonsiliasi AR**: Invoice, Incoming Payment, Credit Memo, Alokasi, Aging & AR-to-GL | SAP snapshot invoices/payments/credits/internal reconciliation/JE → evidence-based balance & aging, recommendations, exception tasks and FAROS settlement case. | `ArWorkspaceController`, `ArAnalysis`, `ArReconciliation`, `ArPortfolio`, `ArRecommendations`; `ar_analysis_runs`, `ar_document_results`, `ar_allocation_claims`, `ar_exception_tasks`, `ar_settlements`. | `ar.view/reconcile/submit/review/approve`; `IMPLEMENTED`; evidence is source/cutoff scoped. |
| **Rekonsiliasi AP**: Tagihan, Outgoing Payment, Credit Memo, Alokasi, Aging & AP-to-GL | SAP snapshot purchase invoices/vendor payments/credits → settlement proof, due/aging, recommendation/task and review. | AP equivalents (`ApWorkspaceController`, `ApAnalysis`, `ApReconciliation`, `ApPortfolio`); AP tables mirroring AR plus `ap_settlements`. | `ap.*`; `IMPLEMENTED`; follows distinct supplier rules. |
| **Working Capital**: Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR/AP, Forecast, Funding Holding, Budget vs Actual, Laporan | Combines authorized bank cut-off and AR/AP evidence with plans/budgets/funding, workflow, report captures. | `WorkingCapitalController`, `WeeklyWorkspaceController`, `CashConsolidation`, `OperationalDashboard`; `cash_workflows`, `cash_snapshots`, `cash_plan_lines`, `cash_actual_classifications`, `cash_reports`, plus tables evolved by migrations. | `working_capital.*`; `IMPLEMENTED` from route/source. Data completeness depends on approved evidence and permitted companies. |
| **Koneksi SAP & Sync**: Data Source, Test Koneksi, Sync Periode, Riwayat | Manage company/source namespace and encrypted credentials; test; queue bounded read snapshot. | `SapController`, `SapRegistry`, `SapClient`, `SapPolicy`, `SapSync`; `sap_data_sources`, `sap_sync_runs`, `sap_snapshots`, `sap_snapshot_rows`, `sap_metadata_contracts`. | `sap.connection.manage`, `sap.sync.execute`, `sap.view`; `IMPLEMENTED`, live SAP outcome NOT VERIFIED here. Production blocked by policy. |
| **Administrasi**: Roles, Pengguna, Menu/Action Permissions, Company Access, Approval Matrix, Audit Trail | Provision users/roles/access, publish approval workflow, inspect/verify audit chain. | `AdministrationController`, `ApprovalPolicyController`, `AccessControl`, `SecurityCatalog`, `AuditTrailService`; users/roles/permissions/company-access/approval/audit tables. | Global admin permissions and company grants; `IMPLEMENTED`. |
| **Report Center & Management Reports** | Query authorized module views; capture versioned report state and export XLSX/PDF/print or CSV. | `ReportCenterController`, `ManagementReportController`, `ReportCenter`, `ManagementReports`, export services; `management_reports`, `cash_reports`. | `reports.*`, module view/export; `IMPLEMENTED`. |
| **Auth / Global Source Context / Dashboard** | Login/logout; choose source/company/environment; operational and finance dashboard. | `AuthenticatedSessionController`, `GlobalSourceController`, `ApplyGlobalSource`, `WorkspaceController`, support projections. | Auth + per action permission; `IMPLEMENTED`. |

`faros-app/config/faros.php` labels names/tabs but actual screen tabs are resolved by workspace definitions in `WorkspaceController`/support classes and `resources/views/workspace`; configured phase labels should not be read as current implementation status.

## 07. Route Inventory

`faros-app/routes/web.php` declares **112 route actions** (static count of `Route::get/post/put/patch/delete/match/any` calls). Route names are summarized by route family; the complete path/controller declarations are in the referenced lines.

| Family | URL/method coverage | Route names / handlers |
|---|---|---|
| Public/auth | `/`, GET/POST `/login`, POST `/logout` | `login`, `login.store`, `logout`; `AuthenticatedSessionController`. |
| Context | GET `/context`, POST `/context/source` | `context.index/update`; `GlobalSourceController`. |
| Dashboard/workspace | GET `/dashboard`, `/workspace/{module}`, `/workspace/{module}/inventory/{run}` | `dashboard`, `workspace.show`, `parsing.inventory`. |
| Reporting | GET/POST `/reports`, GET report/export; POST management capture, GET detail/export | `reports.*`, `management.*`; report controllers. |
| Working Capital | `/capital/ar-plans`, `/capital/weekly/*`, `/capital/cases/*`, `/capital/reports*` | `capital.*`; `WorkingCapitalController`, `WeeklyWorkspaceController`. |
| Holding | POST `/holding/cases`, transitions | `holding.*`; `HoldingReconciliationController`. |
| AR/AP documents | `/documents/{module}/cases*`; module-specific `/documents/ar/*`, `/documents/ap/*` analysis, refresh, search, proposal, activity, exception/task/attachment/download | `documents.*`, `ar.*`, `ap.*`; document and workspace controllers. |
| Bank/GL | `/bank/allocation-documents`, `/bank/gl-opening*`, `/bank/workspace-summary`, `/bank/cases*` | `bank.*`; `BankReconciliationController`. |
| Matching | `/bank/matching-runs*`, `/bank/automation/request`, `/bank/matching/*`, `/bank/matching-results/*`, `/bank/batches*`, `/bank/rules*`, `/bank/tasks*` | `bank.matching.*`, `bank.automation.*`, `bank.rules.*`, `bank.tasks.change`, etc.; `BankMatchingController`. |
| Statements | `/parsing/imports*`, `/parsing/runs*`; `/statements/{statement}/{correct,submit,review,return,approve}` | `parsing.*`, `statement.*`; `ParsingController`. |
| Intake | `/intake/sap-bank-gl`, `/intake/accounts*`, `/intake/imports*` | `intake.*`; `IntakeController`. `sap-bank-gl` rate limited. |
| Gmail | `/gmail/connections*`, callback, runs | `gmail.*`; `GmailController`. |
| SAP | `/sap/sources*`, credentials/TLS/test/sync, `/sap/runs/{run}` | `sap.*`; `SapController`. |
| Control | `/control/approval-policies*`, users/roles/companies/company-access/audit verify | `control.*`; administration and approval policy controllers. |

Semua route bisnis terdaftar dalam group middleware `auth` + `active` (`web.php:26-146`); CSRF mengikuti web middleware. Route-level menu permission saja bukan satu-satunya guard: controllers/services memanggil `AccessControl` dan memfilter company/source. Tidak ditemukan `routes/api.php` yang menyediakan API FAROS terpisah.

## 08. Business Process & Workflow

### Intake rekening koran

1. User memilih bank account scoped dan mengunggah file, atau Gmail OAuth mailbox mengambil attachment.
2. `StatementIntake` membatasi tipe/ukuran, menyimpan berkas private, checksum, provenance; scan job berjalan melalui queue dan berkas tetap quarantine sampai clean.
3. `StatementParsing` dispatch parser job. CSV auto-mapping, PDF extraction/OCR, validasi angka/tanggal/rekonsiliasi total dijalankan; preview dan correction dikelola sebelum workflow maker-review-approve.
4. `StatementWorkflow` menyimpan versi approved immutable, transaksi normalisasi/fingerprint, dan audit. Scan clean bukan bukti persetujuan finansial.

Entry: `faros-app/routes/web.php:93-121`; `IntakeController::upload/retry/download` (`faros-app/app/Http/Controllers/IntakeController.php:139-201`); `StatementIntake` (`faros-app/app/Services/Intake/StatementIntake.php`); `StatementParsing` (`faros-app/app/Services/Parsing/StatementParsing.php`); `ParsingController` transitions (`faros-app/app/Http/Controllers/ParsingController.php:109-156`). Status internal mencakup quarantine/ready/rejected, pending/scanning/clean/failure dan parse/workflow state; cek service/migrations sebelum mengubah lifecycle.

### Rekonsiliasi dan approval

```mermaid
flowchart LR
  A[File/Gmail attachment] --> B[Validate + hash + quarantine]
  B --> C[Malware scan]
  C --> D[Parse + normalize + review]
  D --> E[Approve statement snapshot]
  E --> F[Select company/source/account/cutoff]
  F --> G[Read immutable SAP snapshot]
  G --> H[Bank vs GL and candidate matching]
  H --> I[Draft case + allocations]
  I --> J[Submit / review / approve]
  J --> K[Immutable reconciliation snapshot]
```

`ReconciliationWorkflow::createBank/createDocument/createHolding` validates request, authorizes company, applies idempotency key, checks source namespace and creates draft with content hash (`faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php:110-171`). `transition` requires configured approval workflow, maker-checker guard and locks (`ReconciliationWorkflow.php:172+`); approved case/snapshot/allocation history is protected by DB triggers in migrations. FAROS approval does not post to SAP.

## 09. Bank Reconciliation Deep Dive

### Bank accounts, statement inputs, normalization

`bank_accounts` maps a company+environment to one `sap_data_source_id`, account currency, optional `gl_account`, encrypted account number and account version. A selector pulls the SAP ChartOfAccounts mapping; source/company/environment and active status are checked. Account number is not plain view data. See `2026_11_17_000005_create_statement_intake_tables.php`, `IntakeController`, `SapBankAccountCatalog` and `BankAccount` model.

Inputs: manual upload, Google Gmail attachment, and SAP bank-GL selection. File intake records SHA-256 and independent statement origins; deduplication is account+checksum and provenance key; unchanged file identity is immutable. Parser formats/configuration include CSV/XLSX/PDF pathways, row inventory, CSV record-kind inference, native OCR/PDF preview, and `CsvAutoMapper`. Parsed data is normalized to date, debit/credit, running balance/reference/description. Validation and statement approval precede use by bank analysis. Opening/closing balances are retained; valid opening/closing proof and row totals are checked by statement validation/workflow logic.

### GL and bank-vs-SAP comparison

`BankReconciliation::lines()` selects JournalEntries lines matching the mapped `AccountCode`, correct source namespace/date/currency (`faros-app/app/Services/Reconciliation/BankReconciliation.php:33-90`); signed GL movement is debit minus credit as normalized by the engine. Bank signed value is credit minus debit (`BankReconciliation::bank`, around lines 91-118). Thus inflow is positive on both normalized sides. `compare()` (`BankReconciliation.php:324-359`) calculates:

```text
bank_movement = bank_closing_balance - bank_opening_balance
gl_movement   = sum(normalized signed GL lines over statement period through cutoff)
movement_difference = bank_movement - gl_movement
gl_closing    = evidenced GL opening + GL movement (only if opening evidence exists)
closing_difference = bank_closing - gl_closing
```

Actual code returns `baseline_missing` if GL closing cannot be evidenced; it does not report a balanced closing from an incomplete history. Window uses statement period and requested cutoff. Journal line allocations are checked against source snapshot and previously consumed allocation amounts, reservations and exact currency/amount. A zero net difference cannot by itself prove completeness if gross opposing movements differ.

GL beginning balance can be derived only when snapshot proves journal collection from the first journal, or through separately collected encrypted opening evidence. `BankGlOpeningEvidence` queues/archives the proof and verifies audit/hash/source identity; `BankGlAnalysis` presents movement and evidence gaps. A partial JournalEntries period is not assumed complete.

### Lifecycle, storage, side effects

Bank case payloads include source/snapshot/cutoff/account/currency/maker/allocations, content hash and request hash. Idempotency is actor+module+request key; mismatched replay is rejected. Draft → submit → review → approve, with return/reject paths. Final `ReconciliationSnapshot`, `bank_allocations`, optional transfer legs are immutable; current matching projection is separately versioned and can be rematched before finalization. No direct SAP write.

## 10. Matching Engine Deep Dive

Two distinct concepts exist: (a) user-driven Bank case allocation and (b) `SmartBankMatching` candidate generation plus guarded exact automation. `BankCandidateGraph` indexes normalized SAP GL lines and relationship metadata (payment link, account, source and cancellation evidence). `SmartBankMatching::request()` requires a `Testing` bank account, matching active source/company/environment, matching snapshot, valid cutoff, complete journal/COA context and unique request key; it dispatches `MatchBankAccount` (`faros-app/app/Services/Reconciliation/SmartBankMatching.php:27-64`). Candidate scoring/constraints are in `BankCandidateGraph::evaluate` (`faros-app/app/Services/Reconciliation/BankCandidateGraph.php:66-93`); group proposal is at `:95-102`.

For each bank transaction it computes unconsumed bank amount and GL capacity, then indexes by sign/date/reference/amount. Candidate evaluation hard constraints:

- same currency/namespace;
- same direction;
- bank and candidate dates within 7 days and at/before cutoff;
- positive remaining capacity on both sides;
- exact residual amount;
- strong exact reference unless a separately published temporary reference exception;
- verified relationship;
- search coverage complete.

Candidate confidence score is a **ranking**, not a probability:

```text
score = amount_exact ? 30 : 0
      + reference_exact_or_authorized_exception ? 30 : 0
      + relationship_proven ? 20 : 0
      + date_allowed ? floor(10 * (8 - date_distance_days) / 8) : 0
      + business_partner_points (currently always 0; bank-side BP is unproven)
```

Default weights are `[amount 30, reference 30, relationship 20, date 10, business_partner 10]`, sum 100. A draft rule validates integer weights 0–100, sum exactly 100 and minimum 1 for amount/reference/relationship; rule publish is independent maker-checker and signed. Date tolerance is fixed at seven days in current source. Candidate ranking is eligible-first, then descending score, then economic key. Candidate search/display is bounded; incomplete/truncated search is marked review, never treated as safe automation. A group proposal only when 2–10 residual candidates sum exactly and requires manual review (`BankCandidateGraph::groupProposal`).

Unique exact candidates can be provisionally marked `READY_FOR_REVIEW`; auto selection is constrained by policy `auto_exact_only`, hard constraints, current source/snapshot/rule and reservations. User accept creates a normal reconciliation case; manual candidate selection/dismiss/reopen flows validate stale version and current source. Final allocation reservation prevents double consumption. Ambiguous, partial, duplicate/conflicting, incomplete-window, mismatch or prior human rejection outcomes require review. There is no many-to-many finalization bypass; group proposal is not auto-match. Run/result/candidate hashes and audit events authenticate the evidence. See `SmartBankMatching.php`, `BankCandidateGraph.php`, `BankMatchingAutomation.php`, `BankReservations.php`, `BankMatchingState.php`, `BankMatchingRules.php`.

Matching is triggered by user route and queued job, not import parser or scheduler. Matching is per bank account/snapshot/cutoff; `ProcessBankAutomationPublication` can be triggered by publication/service provider. Bank↔GL uses same core bank engine; AR/AP uses separate source-settlement graph/recommendation rules and is not the same scorer. Unmatch/rematch is limited by finalized allocation and workflow state; earlier immutable evidence remains retained.

## 11. AR/AP Reconciliation Deep Dive

`ArReconciliation` and `ApReconciliation` subclass `DocumentSettlement`, sharing snapshot verification, source collection, payment application and GL-control reconciliation. AR uses `Invoices`, `IncomingPayments`, `CreditNotes` (doc types 13/24/14); AP uses `PurchaseInvoices`, `VendorPayments`, `PurchaseCreditNotes` (18/46/19), with different direction and payment validation. Down-payment objects, journal entries, payment invoices, internal reconciliation rows and currency objects may be required by coverage.

Per invoice, source `DocTotal`, payment applications, credit notes, internal reconciliation history, canceled status, currency and posting/due date are assembled (`faros-app/app/Services/Reconciliation/DocumentSettlement.php:33-56, 96-145`). The engine derives a proven `open_amount` only with complete history/capacity evidence; otherwise `open_amount=null`, while it may expose known applied subtotal or a residual upper bound with reason (`DocumentSettlement.php:406-454`). Aging uses due date relative to cutoff; buckets are computed in `ArAnalysis`/`ApAnalysis`. GL control-account amount is compared to subledger only if required object/time window is present (`DocumentSettlement.php:474`). Unknown balances do not silently become zero.

`ApReconciliation::policy()` identifies supplier-direction objects and `ArReconciliation::policy()` customer-direction objects. AR adds payment capacity checks: payments cannot exceed total instrument capacity; invoice link must be in analysis scope; application date uses `ArApplicationDates`. AP has its own policy in `ApReconciliation`. `ArRecommendations`/`ApRecommendations` produce explanations/scores; results are suggestions, not SAP posting. Analysis runs are background jobs and document result payloads immutable; exception tasks/claims support ownership and review. `ar_settlements`/`ap_settlements` persist approved evidence snapshots. Current-vs-old SAP status changes should trigger fresh analysis; snapshot runs preserve the prior view. Open item list is a SAP-derived analysis path, not independent GL master truth.

## 12. Database Architecture & ERD

Migrations define **71 unique tables** using `Schema::create` and **33 migration files**. There are later `Schema::table` indexes/columns and SQL integrity triggers. This count describes repository declarations, not a live database catalog; runtime table state is `NOT VERIFIED`.

### Table inventory by domain (71)

| Domain | Tables |
|---|---|
| Framework/auth | `users`, `password_reset_tokens`, `sessions`, `cache`, `cache_locks`, `jobs`, `job_batches`, `failed_jobs`, `auth_events` (tabel repository migration Laravel dibuat saat artisan migrate dan tidak termasuk 71 pemanggilan `Schema::create`). |
| Company/security/audit/approval | `companies`, `roles`, `permissions`, `role_permissions`, `user_roles`, `user_company_access`, `audit_streams`, `audit_events`, `approval_workflows`, `approval_workflow_versions`, `approval_steps`, `approval_policy_bindings` |
| SAP | `sap_data_sources`, `sap_sync_runs`, `sap_snapshots`, `sap_snapshot_rows`, `sap_metadata_contracts` |
| Bank intake/statements | `bank_accounts`, `mailbox_connections`, `oauth_challenges`, `mail_fetch_runs`, `statement_imports`, `statement_origins`, `statement_parse_runs`, `bank_statements`, `statement_corrections`, `statement_approvals`, `approved_statement_snapshots`, `bank_transactions`, `statement_transaction_links`, `statement_import_rows`, `statement_expectation_rules` |
| Bank reconciliation/matching | `reconciliation_cases`, `reconciliation_snapshots`, `bank_allocations`, `bank_transfer_legs`, `bank_matching_runs`, `bank_match_results`, `bank_match_candidates`, `bank_match_current`, `bank_allocation_reservations`, `bank_matching_rule_versions`, `reconciliation_tasks`, `reconciliation_batches`, `reconciliation_batch_items` |
| AR | `ar_settlements`, `ar_analysis_runs`, `ar_document_results`, `ar_allocation_claims`, `ar_exception_tasks` |
| AP/holding | `ap_settlements`, `holding_payment_links`, `ap_analysis_runs`, `ap_document_results`, `ap_allocation_claims`, `ap_exception_tasks` |
| Working Capital/report | `cash_workflows`, `cash_snapshots`, `cash_plan_lines`, `cash_actual_classifications`, `cash_reports`, `management_reports` |

### ERD (core relations)

```mermaid
erDiagram
  companies ||--o{ sap_data_sources : has
  companies ||--o{ bank_accounts : owns
  sap_data_sources ||--o{ sap_sync_runs : fetches
  sap_sync_runs ||--o| sap_snapshots : completes_as
  sap_snapshots ||--o{ sap_snapshot_rows : contains
  bank_accounts ||--o{ statement_imports : receives
  statement_imports ||--o{ statement_origins : provenance
  bank_accounts ||--o{ bank_statements : scopes
  bank_statements ||--o{ bank_transactions : contains
  sap_snapshots ||--o{ reconciliation_cases : evidence_for
  reconciliation_cases ||--o| reconciliation_snapshots : approved_as
  reconciliation_snapshots ||--o{ bank_allocations : allocates
  bank_transactions ||--o{ bank_allocations : consumed_by
  bank_matching_runs ||--o{ bank_match_results : evaluates
  bank_match_results ||--o{ bank_match_candidates : ranks
  bank_transactions ||--o| bank_match_current : current_projection
  sap_snapshots ||--o{ ar_analysis_runs : AR_analysis
  ar_analysis_runs ||--o{ ar_document_results : contains
  sap_snapshots ||--o{ ap_analysis_runs : AP_analysis
  ap_analysis_runs ||--o{ ap_document_results : contains
  users ||--o{ audit_events : acts
  companies ||--o{ user_company_access : scopes
```

Many key evidence relations use restrictive foreign keys; SQL triggers forbid UPDATE/DELETE on approved evidence, matching results and published rules. Financial fields use `DECIMAL(20,4)` and `App\Support\Decimal` BCMath/string arithmetic rejects float (`faros-app/app/Support/Decimal.php:8-40`). No cross-schema SAP database query is present; source rows are saved as snapshots. No runtime database was inspected, so table counts, data retention and trigger installation at runtime remain unverified. Migration reversals sometimes deliberately refuse populated history.

## 13. SAP & External Integrations

| Integration | Caller/use | Methods/auth/data | Safety/verification |
|---|---|---|---|
| SAP Business One Service Layer | `SapClient` from sync/connection-test/GL opening collectors. Reads configured object collections, metadata, AR/AP documents, payments, COA and JE. | HTTPS; service-layer Login/Logout POST session, business reads GET; encrypted source credential JSON and session cookies kept server-side. Pagination validates same origin/path/query. | `SapPolicy::request` rejects business POST/PUT/PATCH/DELETE; Production is blocked in `SapClient::session`; endpoint HTTPS/host checks, redirect disabled, bounded response, GET retry limited. No business document posting. Runtime SAP availability/credentials NOT VERIFIED. |
| Google Gmail API | `GmailApi`, `GmailOAuth`, `GmailFetch` for authorized mailbox import. | OAuth2 code/token exchange; Gmail API GET message/list/attachment; tokens encrypted, state/session-bound, attachment enters private intake path. | Email fetch may run hourly for active scheduled mailbox. No email sending. Actual OAuth configuration/runtime not verified. |
| ClamAV | `MalwareScanner`/`ScannerHealth`, invoked on quarantine uploads. | Local scanner process/protocol, config paths/timeout; no remote business API. | If missing/unhealthy, file should fail/quarantine per intake logic; install script/documentation exists. |
| OCR/PDF/CSV parsing tools | `NativeOcr`, `PdfPreview`, source extractors, `CsvAutoMapper`. | Local executables/library parsing of private uploaded file. | Availability/configuration varies; no command executed in this review. |

SAP object allowlist is in `faros-app/config/sap.php`: JournalEntries, IncomingPayments, VendorPayments, Invoices, CreditNotes, PurchaseInvoices, PurchaseCreditNotes, DownPayments, PurchaseDownPayments, Deposits, InternalReconciliations, ChartOfAccounts. Selection/filter schemas are code-owned/bounded, not arbitrary request proxy. Existing app is directly SAP-coupled; documentation references to future generic gateway do not alter this. External API live sync was not invoked.

## 14. Background Jobs & Automation

12 job classes: `AnalyzePayables`, `AnalyzeReceivables`, `FetchGmail`, `FinalizeBankMatchingRun`, `MatchBankAccount`, `ParseStatement`, `PrepareBankGlOpening`, `ProcessBankAutomationPublication`, `ProcessReconciliationBatch`, `ScanStatement`, `SyncSapPeriod`, `WarmBankWorkspaceProjection`.

| Process | Trigger/schedule | Input → output/side effects | Source |
|---|---|---|---|
| SAP sync | User action; queue `sap` | Source/run → immutable snapshot rows, status and audit | `SapSync`, `SyncSapPeriod` |
| GL opening evidence | User request; queue `sap` | Snapshot/source → encrypted private proof, progress/audit | `BankGlOpeningEvidence`, `PrepareBankGlOpening` |
| Intake scan | Upload/retry; queue `intake` | Import path/checksum → clean/rejected/quarantined status | `StatementIntake`, `ScanStatement` |
| Parse | User parse request; queue `parsing` | Import ID → statement/rows/validation result | `StatementParsing`, `ParseStatement` |
| Bank matching | User request; queue `bank_matching` | Run/snapshot/account → result/candidates/current projection | `SmartBankMatching`, `MatchBankAccount`, `FinalizeBankMatchingRun` |
| AR/AP analysis | User action; reconciliation queue | Snapshot/cutoff → immutable analysis run and document results | `ArAnalysis`/`ApAnalysis`, jobs |
| Batch processing | User/system resume command | Batch → process pending items with persisted status | `ReconciliationBatches`, `ProcessReconciliationBatch` |
| Projection warming | request/provider | source/account/snapshot/cutoff → cached read projection | `BankWorkspaceProjection`, `WarmBankWorkspaceProjection` |
| Gmail scheduled fetch | hourly Laravel Scheduler, `withoutOverlapping` | enabled scheduled mailboxes + last 7 days → queued fetch run/imports | `routes/console.php:101-118`, `GmailFetch` |
| Stale recovery | every 5 minutes for SAP, intake, parsing; no claim worker is running | stale queued/running/pending records → fail/recover status + audit, retain evidence | `routes/console.php:95-124` |

Queue config defaults to database; actual worker/scheduler process status NOT VERIFIED. Runtime commands include `faros:sap:work`, `faros:intake:work`, `faros:reconciliation:work`, health/stop/resume commands. User-triggered queue is not the same as an automatically scheduled recurring match. No scheduler is shown for matching itself.

## 15. Frontend, UI/UX & Navigation

Blade views are server-rendered and use files in `resources/views/workspace/{premium,pages,operations}` plus layouts/components/partials. Global module shell and navigation are based on definitions, permission catalog and global source state. Style is mint/green enterprise palette, with progressively refreshed V3 pages and older/canonical fallback pages; CSS in `public/css` and interaction scripts in `public/js`. `docs/ui/*`, reference images and comparison reports are design evidence/specs, not proof the production UI was visited.

Primary page inventory follows the seven configured modules and tabs listed in §06. Additional pages: login, dashboard (financial/operational variants), global source selector, report center/detail/export/print, management report, SAP source/edit/connection/sync, exception details/attachments, parsing run/inventory/statement review, weekly workflow editor/cutoff/actual/funding/forecast/comments/reports/print, administration/access matrix/approval policy/audit. 141 Blade files includes partials; file list gives precise view locations. Responsive CSS/JS exists, but this analysis did not render pages or verify interactions.

Tables/filtering/pagination/export and polling are per view/controller; JavaScript files include `bank-v3.js`, `ar-v3.js`, `ap-v3.js`, `statements-v3.js`, `weekly-workspace.js`, `report-center.js`, `sap-v3.js`, `session-recovery.js` among others. Buttons should be traced through corresponding route; static controls in design docs are not evidence of functional behavior. No SPA framework or Node build was found in `faros-app`.

## 16. Authentication & Authorization

Web session auth uses Laravel `Auth`, hashed passwords, CSRF, session regeneration/invalidation, active-user middleware and login rate limit 5 attempts/60 sec. Account provisioning is Artisan interactive (`faros:user:create`) and creates no finance permission by itself (`routes/console.php:24-47`). Auth events are recorded without raw passwords (`AuthenticatedSessionController`, `LoginRequest`, `AuthEventRecorder`).

`AccessControl` loads active role-permission membership, checks global vs company permission and `user_company_access.can_view`; approval permissions also need `can_approve` (`faros-app/app/Services/AccessControl.php:14-34`). `lockForMutation()` locks user/roles/company grant inside the write transaction and rechecks access (`AccessControl.php:60-78`). Global Source Context is owner/revision bound and carries company/source/environment/version; `ApplyGlobalSource` enforces scoped reads. Company/source IDs and snapshot namespace are repeatedly revalidated in finance services. Route group includes `auth` and `active`; UI menu hiding is supplementary only.

| Role seed | Intended baseline from `config/security.php` |
|---|---|
| `system_admin` | Global user/role/company/access/audit/email/SAP connection administration. |
| `finance_staff` | View finance domains, upload bank statement, create/submit matching, WC plan/classification/funding request. |
| `accounting_staff` | Review statement; create/reconcile/submit AR/AP and WC work. |
| `finance_supervisor` / `accounting_supervisor` | Review bank/AR/AP/WC; finance supervisor can SAP sync and audit view. |
| `finance_accounting_manager` | Approval across bank/AR/AP/WC/funding plus exports, SAP sync and audit. |
| `business_control` | View, export and audit-oriented oversight. |
| `management` | Read dashboards/reports and exports. |

Exact codes are config-driven; roles can be modified. `system_admin` is a configuration role, not necessarily finance approver. Audit chain uses append service with sequence/hash/authentication. Security model is source-verifiable, but penetration testing/production secrets, backup key handling and deployment TLS were not reviewed.

## 17. Reporting, Dashboard & Notifications

Dashboard support files include `DashboardPage`, `OperationalDashboard`, `DashboardDocumentPortfolio`, `DashboardBankDifference`; metrics are read from company/source scoped evidence. Bank movement/balance, AR/AP open/overdue portfolio and WC indicators are evidence-aware, with null/incomplete rather than invented zeros. Report Center has dynamic registry, captures, scoped exports (XLSX/PDF/print where configured); Management Reports store captured payload/schema version. WC exports include CSV/print/report routes. Formula details are in relevant services, especially `BankReconciliation`, `DocumentSettlement`, `OperationalDashboard`, `ManagementReports`.

Notification evidence found: user-visible session busy/recovery and workflow flash/status responses; no general outbound email notification engine was confirmed. Gmail is input-only. Runtime refresh cadence/cache values depend on configuration. Reports should be treated as snapshot/capture data where captured, not live guaranteed SAP values.

## 18. Intermodule Dependencies

| Producer → consumer | Dependency/evidence |
|---|---|
| SAP source/snapshot → Bank/AR/AP | All financial analysis consumes authenticated immutable snapshot rows and source namespace. |
| Bank Account → bank statement/GL | Account maps bank identifier/currency to `ChartOfAccounts.Code`; mapping and active state guard. |
| Intake → Parsing/Statement → Bank | Private imports and parse output only enter reconciliation after validation/review/approval. |
| Bank + AP → Holding | Holding reconciliation uses AP snapshot invoice/application evidence and bank transaction; cross-company/company permission checks. |
| Bank + AR/AP + WC → dashboards/reports | Read model projections require scoped access and evidence freshness/completeness. |
| RBAC + Global Source → all domains | Company/source/environment context enforced in controllers/services/queries. |
| Audit service → security/SAP/finance workflows | Hash-linked audit events support provenance and integrity verification. |

No evidence located for modules writing SAP transactions, payment processing outside FAROS case/planning, or direct database sharing with SAP. Module services are tightly linked through common `SnapshotEvidence`, `AccessControl`, `ReconciliationWorkflow`, `Decimal`, audit and source context. This is intentional shared core, but changes must preserve namespace/version locks and immutability.

## 19. Business Rules Registry

| Rule ID | Domain | Rule/condition → result | Source |
|---|---|---|---|
| BR-01 | Source isolation | Company, source, environment, company DB and source version must agree; otherwise reject/fail closed. | `GlobalSourceContext`, `SnapshotEvidence`, finance services |
| BR-02 | Financial precision | Accept numeric string/int only; normalize to 4 decimals; reject float/overflow/unsupported precision. | `Support/Decimal.php:8-40` |
| BR-03 | Import duplicate | Same account/checksum is unique; provenance of repeated arrivals retained; file identity immutable. | statement intake migration/service |
| BR-04 | Import safety | Store private/quarantined, re-hash/check scan, reject unsafe/malware/unhealthy states; clean scan does not equal approval. | `Intake/StatementIntake`, `MalwareScanner` |
| BR-05 | Idempotency | Run/case actor+scope+request key replays existing result only if normalized request hash matches; conflicting replay errors. | `SapSync`, `SmartBankMatching`, `ReconciliationWorkflow` |
| BR-06 | Approved evidence | Approved statement/reconciliation snapshots and allocations immutable; populated rollback refused. | migrations 000007/000008 and matching/settlement migrations |
| BR-07 | Bank/GL mapping | Active same-company/source/environment account and mapped GL account required. | `BankReconciliation::account`, `SapRegistry` |
| BR-08 | Bank movement | Bank signed amount is credit − debit; GL movement normalized to same inflow/outflow sign before comparison. | `BankReconciliation::bank/lines/compare` |
| BR-09 | Period completeness | GL closing balance is null/baseline missing unless opening/full-history proof exists. | `BankGlOpeningEvidence::closing`, `BankReconciliation::comparison` |
| BR-10 | Exact candidate | Same currency/direction, exact remaining amount, reference, verified relationship, complete search; dates within 7 days and cutoff. | `BankCandidateGraph::evaluate` |
| BR-11 | Candidate score | Weighted 100-point ranking; date weight decays by distance; BP points zero; score does not itself authorize. | `BankCandidateGraph::evaluate`, `BankMatchingRules::DEFAULT_WEIGHTS` |
| BR-12 | Auto match | Only unique exact strong-reference eligible proposal can proceed to review; group/ambiguous/truncated/human-rejected candidates cannot auto-match. | `BankMatchingAutomation`, `SmartBankMatching` |
| BR-13 | Allocation capacity | Reserved/final bank and GL residual capacity cannot be overallocated; lock and version guard. | `BankReservations`, `BankReconciliation`, workflow |
| BR-14 | Approval separation | Maker cannot publish their own matching rule/approve own document when policy requires independent role. | `BankMatchingRules::publish`, `ApprovalPolicy`, `ReconciliationWorkflow` |
| BR-15 | AR/AP open amount | Remaining balance is `null` unless source settlement/history and capacity proof are complete; known applied amount alone does not prove open balance. | `DocumentSettlement` |
| BR-16 | Payment capacity | AR payment application sum cannot exceed verified cash/payment instrument total; payment must belong in invoice scope. | `ArReconciliation::validatePaymentTotal/paymentCapacityInScope` |
| BR-17 | SAP writes | SAP business operations are GET-only; Login/Logout POST are session operations. Production source rejected. | `SapPolicy::request`, `SapClient::session` |
| BR-18 | Report export | Export permission requires same report view permission; permission codes role-validated. | `PermissionCatalog::validate`, `AccessControl` |
| BR-19 | WC consolidation | Aggregate only authorized active companies and evidence; incomplete values remain null and are labeled, no implicit zero. | `CashConsolidation`, `OperationalDashboard`, global source context |
| BR-20 | Financial state | Reconciliation approval affects FAROS only; no external ERP posting. | `ReconciliationWorkflow`, repo `AGENTS.md` |

## 20. Operational Architecture

Root scripts `START_FAROS_APP.ps1`, `START_FAROS.ps1`, `START_FAROS.sh` and docs describe local Laravel setup; app README states local MySQL loopback port 3307 and app port 8871 (historical local setup, not guaranteed runtime). Required environment names include `APP_*`, `DB_*`, `QUEUE_CONNECTION`, cache/session settings, `FAROS_SAP_*`, `GMAIL_*`, scanner/parser settings; secret values intentionally omitted. Build step: none for app’s in-place public assets. Setup uses Composer; migrations are explicit. User is created via interactive command; default seeder empty per README.

Deployment design requires PHP, Composer dependencies, MySQL, private storage, queue workers for `sap`, `intake`, `parsing`, `bank_matching`/reconciliation, Laravel scheduler (cron invoking `schedule:run`), network egress to SAP/Gmail and local scanning/OCR binaries. Production deployment environment, process supervisor, HTTPS, backups/restore and monitoring readiness are NOT VERIFIED. Root `SETUP_FAROS_CLAMAV.ps1` and docs are setup instructions, not evidence the tool is installed.

## 21. Testing & Verification Coverage

124 PHP files exist under `faros-app/tests`, with coverage-oriented suites for Foundation/Auth, SAP, statements/intake, Bank, Smart matching, AR, AP, Holding, Working Capital, reports, dashboard, RBAC, audit, source selection and session recovery. Test filenames are explicitly inventoried in repository; representative tests include `SmartBankMatchingV2Test`, `BankCandidateGraphV2Test`, `BankGlAnalysisTest`, `ArPhase07Test`, `ApPhase08Test`, `WorkingCapitalPhase09Test`, `ReportCenterRbacTest`, `SapEndpointPolicyTest`, `TestDatabaseGuardTest`.

Some tests use isolated MySQL schema guards and fixture/mocked integrations according to repo docs. This documentation task did **not run** any test, inspect coverage reports, access database, or call SAP/Gmail; therefore pass/fail, coverage percentages and current data state are **NOT VERIFIED**. Prior phase delivery docs report test numbers for their dated runs; those are historical evidence, not rerun results.

## 22. Technical Findings & Risks

Static findings grounded in source; severity denotes potential impact, not a live incident.

| ID | Finding | Module | Evidence | Impact | Severity | Verification |
|---|---|---|---|---|---|---|
| F-01 | App README describes only Phase 1 while source/config contains Phase 02–10 modules; `config/faros.php` still reports `phase => 1`. | Docs/config | `faros-app/README.md`, `faros-app/config/faros.php:3`, `docs/CURRENT_PHASE.md` | Can mislead setup/AI on actual source status; source wins. | Medium | Verified static inconsistency |
| F-02 | Project mixes explicit migration history and numerous SQL triggers/immutable records; rollback intentionally refuses populated evidence. | Database/operations | `faros-app/database/migrations/2026_11_17_000008_create_bank_reconciliation_tables.php:15-100`, `faros-app/database/migrations/2026_11_18_000018_create_smart_bank_matching_tables.php:12-130`, AR/AP migrations | Any casual down migration or old migration rewrite can damage/reject historical financial data. | High | Verified from migration source |
| F-03 | Large number of domain responsibilities in 122 services and extensive cross-dependencies around snapshot/evidence/access/transactions. | Architecture | `app/Services/Reconciliation/*`, `ReconciliationWorkflow`, `SnapshotEvidence` | Changes may alter shared Bank/AR/AP/WC scope or financial proofs. | Medium | Verified source shape; no runtime performance claim |
| F-04 | Several files use compressed/minified one-line implementation patterns. | Maintainability | e.g. `BankMatchingRules.php`, `ApReconciliation.php`, compact controller/service code | Harder review, diff attribution and audit of edge cases. | Low | Verified static |
| F-05 | Worker and scheduler correctness depends on external process startup; code schedules tasks but repo scan cannot prove these run. | Operations | `routes/console.php`, runtime command files | Stale queues, delayed sync/import/analysis if worker/scheduler absent. | Medium | Runtime NOT VERIFIED |
| F-06 | SAP and Gmail integrations require real endpoint/network/credential configuration and external evidence. | Integration | `SapClient`, `GmailApi`, `.env.example` keys | Source support does not imply live connectivity or completeness. | High | Runtime NOT VERIFIED |
| F-07 | No `package.json`/Vite build in `faros-app`; frontend is direct public CSS/JS despite generic Laravel Vite assumptions in some historical materials. | Frontend/ops | app root listing; `public/css`, `public/js` | Build/deploy docs must match direct static asset workflow. | Informational | Verified static |
| F-08 | `faros-app/config/database.php` includes general Laravel drivers, while current source uses MySQL-specific migrations/triggers and docs target MySQL. | Database | `config/database.php`, migrations using `DB::unprepared` triggers | Non-MySQL support should not be inferred from available config stubs. | Medium | Verified static |
| F-09 | Module inventory/status in historical docs and `README_CODEX.md` can be stale relative to code/current phase. | Docs | root `README_CODEX.md`, `docs/CURRENT_PHASE.md`, current app source | A phase-specific change needs source-first validation and date-aware docs. | Medium | Verified static |

No static finding here claims exploitable vulnerability, N+1 query, crash, or actual production outage without direct evidence.

## 23. Current Implementation Status

**Source inventory indicates broad local implementation:** authentication/RBAC, SAP snapshot-read boundary, bank statement intake, parser/approval, Bank reconciliation and matching, AR/AP analyses, Holding, Working Capital, dashboards, report capture/export, audit and job pipelines have code, routes/models/migrations/views/tests. The module routes and action services connect those layers. Product-module count is 7; named submodule/tab count is 42 (`faros-app/config/faros.php:5-14`).

**Partial/config-dependent:** Gmail OAuth/fetch, ClamAV, PDF/OCR, SAP synchronization, recurring scheduler, database queue workers, report export libraries, complete source coverage, every browser interaction. Their source paths exist; availability and live data are not confirmed.

**Not found as active scope:** SAP business document writes; GateKeeper middleware API; two-app API communication; unrestricted transaction posting; verified production rollout. Demo and starter do not constitute app modules.

No implementation completion percentage assigned. Config phase label/README phase description is stale when compared with later code and dated phase docs.

## 24. Known Limitations & Unverified Areas

- No current runtime boot, route resolution, browser rendering, database introspection, migration status or current data counts were checked.
- No automated tests or Pint/static analysis were run in this review.
- SAP connection/source data, true completeness of snapshots and SAP user privileges are not verified.
- Gmail OAuth registration/consent/token and scheduled worker are not verified.
- ClamAV/OCR/parser binaries and operational private storage are not verified.
- Approval policy configuration and role assignments in a live database are unknown; defaults/config only describe seed/catalog intent.
- Production web server, HTTPS, firewalls, backup, restore, scheduler, workers and secrets management need separate operational verification.
- Number of Blade files is static inventory; source did not receive visual/browser inspection.
- Database ERD depicts key implemented relationships; consult migrations for exact constraints/triggers. Runtime DB may differ.
- Historical test/delivery evidence predates this analysis and may have changed.

## 25. Source Code Reference Index

| Topic | Primary files |
|---|---|
| Route/auth/request guard | `faros-app/routes/web.php:21-154`; `faros-app/bootstrap/app.php`; `faros-app/app/Http/Middleware/EnsureActiveUser.php`; `.../RecoverableStartSession.php`; `.../ApplyGlobalSource.php` |
| Application module registry | `faros-app/config/faros.php:3-15`; `faros-app/app/Http/Controllers/WorkspaceController.php`; `faros-app/resources/views/workspace/` |
| Security/RBAC | `faros-app/config/security.php`; `faros-app/app/Services/AccessControl.php`; `PermissionCatalog.php`; `SecurityCatalog.php`; `AuditTrailService.php` |
| SAP boundary | `faros-app/config/sap.php`; `faros-app/app/Services/Sap/SapClient.php`; `SapPolicy.php`; `SapSync.php`; `SapRegistry.php`; `SnapshotEvidence.php` |
| Intake/parser | `faros-app/app/Services/Intake/StatementIntake.php`; `FileValidator.php`; `MalwareScanner.php`; `app/Services/Parsing/StatementParsing.php`; `StatementParser.php`; `StatementWorkflow.php`; `CsvAutoMapper.php` |
| Bank accounting | `faros-app/app/Services/Reconciliation/BankReconciliation.php`; `BankGlAnalysis.php`; `BankGlOpeningEvidence.php`; `StatementCoverage.php` |
| Bank matching | `SmartBankMatching.php`; `BankCandidateGraph.php`; `BankMatchingAutomation.php`; `BankMatchingRules.php`; `BankReservations.php`; `ReconciliationWorkflow.php` in `faros-app/app/Services/Reconciliation/` |
| AR/AP | `DocumentSettlement.php`; `ArReconciliation.php`; `ApReconciliation.php`; `ArAnalysis.php`; `ApAnalysis.php`; `ArRecommendations.php`; `ApRecommendations.php`; workspace controllers |
| Working capital/report | `WorkingCapitalController.php`; `WeeklyWorkspaceController.php`; `CashConsolidation.php`; `Reporting/ReportCenter.php`; `Reporting/ManagementReports.php`; `Support/OperationalDashboard.php` |
| Schema | `faros-app/database/migrations/*.php`; model files in `faros-app/app/Models/` |
| Test reference | `faros-app/tests/Feature/*`, `faros-app/tests/Unit/*`, `faros-app/phpunit.xml` |
| Repo truth/docs | `AGENTS.md`; `docs/CURRENT_PHASE.md`; `docs/DECISION_LOG.md`; `docs/architecture/*`; `docs/reviews/PHASE_*_DELIVERY.md`; `faros-app/README.md` (note staleness) |

## 26. Glossary

| Term | Meaning in FAROS |
|---|---|
| SAP Data Source | Configured SAP connection belonging to one company/environment/company DB namespace. |
| Snapshot | Immutable, hashed copy of bounded SAP object rows and coverage metadata. |
| Cutoff | Business as-of date applied to bank/AR/AP/WC calculation. |
| GL | SAP general ledger journal lines; bank account maps to Chart of Accounts code. |
| Statement | Imported, normalized and reviewed bank statement with opening/closing proof. |
| Reconciliation case | FAROS draft/review/approval object; does not write back to SAP. |
| Allocation | Amount linking bank transaction to SAP journal line or payment/document evidence. |
| Reservation | Concurrency-safe hold on remaining bank/GL allocation capacity. |
| Confidence score | Explainable ranking points; not probability and not approval. |
| Evidence completeness | Whether required SAP rows/history/period are proven; incomplete facts stay unknown. |
| Global source context | Session-selected company/source/environment/version for consistent queries. |
| Holding | FAROS reconciliation of cross-company/funding evidence, linked to AP/bank cases. |

## 27. AI Context Handoff

FAROS is an existing Laravel 13/PHP application under `faros-app/` for bank reconciliation and working capital, using Blade, MySQL, Eloquent, queue jobs and direct read-only SAP Business One Service Layer plus Gmail intake. Use source code as current truth; several README/config/history docs still describe Phase 1 or earlier states. Never infer live connectivity from code or historical delivery notes.

Core processing path is: company/source/environment selection → authorized SAP sync snapshot or approved bank statement → source/currency/date/cutoff normalization → evidence and validation checks → Bank/GL or AR/AP settlement analysis → proposals/allocations → independent review/approval → immutable FAROS snapshot and audit. Financial arithmetic is decimal-string/BCMath; unknown evidence must remain unknown/null. Bank matching confidence only ranks candidates; eligibility is hard-constraint based, and automatic match is limited to unique exact strong-reference cases. SAP policy permits business GET and session Login/Logout POST only; no posting to SAP.

Modules include statements/intake, bank/GL reconciliation, bank matching, AR, AP, Holding, Working Capital (weekly budget, forecast, funding and actual), SAP sync, administration/RBAC, dashboard and reports. Work is source-scoped through `company_id`, `sap_data_source_id`, `environment`, `company_db`, source version and snapshot/cutoff. Queue jobs and Laravel Scheduler are implemented in source but process health is operationally unverified.

Before any change, inspect current git status and `AGENTS.md`; read `docs/CURRENT_PHASE.md`, the matching dated delivery/design, corresponding migrations/tests, and preserved repository evidence. Do not rewrite migrations or restore whole historical files over newer work. Preserve encrypted payloads, immutable statements/snapshots, audit hashes, idempotency and row-lock reauthorization. Read-only review is safe; finance changes need tests against isolated testing schema and focused impact checks. Avoid direct SAP writes and never expose credentials/PII.

Key starting points: Bank reconciliation/matching → `BankReconciliation.php`, `SmartBankMatching.php`, `BankCandidateGraph.php`, `ReconciliationWorkflow.php`; AR/AP → `DocumentSettlement.php`, `ArAnalysis.php`, `ApAnalysis.php`; source boundary → `SapClient.php`, `SapPolicy.php`, `SapSync.php`, `SnapshotEvidence.php`; intake → `StatementIntake.php`, `StatementParsing.php`, `StatementWorkflow.php`; permissions → `AccessControl.php`, `config/security.php`; Working Capital → `WorkingCapitalController.php`, `WeeklyWorkspaceController.php`, `CashConsolidation.php`. Any feature involving real SAP/Gmail, populated database, workers or production must be explicitly scoped and verified with evidence appropriate to that environment.

## Stabilisasi 10 Desember 2026

Rujukan pekerjaan terbaru adalah [Laporan Stabilisasi](faros-new-suite-stabilization-report.md) dan [panduan runtime QA](../stabilization/runtime.md). Pada Dashboard, cutoff historis kini menentukan awal bulan ketika pengguna hanya mengirim cutoff. Portofolio tanpa bukti pada cutoff tersebut tetap unknown. Parsing CSV menolak periode ambigu melalui kode bisnis. Rencana AR/AP menampilkan kondisi rekening belum terhubung dengan akses Master Data yang mengikuti izin.

Setup MySQL 3306 membedakan runtime CRUD dan koneksi migrator. Penyesuaian grant instalasi lama memerlukan pemindahan definer trigger yang terverifikasi. Worker intake juga melayani antrean email. Catat hasil scanner, runtime dan integrasi mock pada bukti stabilisasi. Ekspor PDF ditangguhkan sesuai arahan pengguna.
