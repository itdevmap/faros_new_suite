> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase 00 — Hasil review FAROS, 16 November 2026

**Keputusan gate: belum diterima; tetap `PHASE_0_DESIGN_REVIEW`.** Tema mint sudah tampak pada modul yang diuji dan sembilan tab Working Capital tersedia. Ada temuan UI, kontrak data dan policy referensi yang belum ditutup. Dokumen ini bukan persetujuan pengguna atau bukti integrasi produksi.

Scope/ownership/rollback ditulis sebelum perubahan pada [rencana review](phase-00-review-plan-2026-11-16.md). Semua data pengujian sintetis. Tidak ada perubahan kode aplikasi, fixture, aset referensi, tabel, migrasi, atau SAP.

## Inventori dan cara verifikasi

Sudah dibaca: AGENTS, README awal, CODEX_READ_FIRST, CURRENT_PHASE, UI_DESIGN_TOKENS, seluruh sembilan dokumen architecture, DECISION_LOG, HANDOVER_LOG, MASTER_CODEX_PROMPT, phase card/prompt 00, seluruh enam manual modul, UI_REFERENCE_URLS, sembilan gambar, kedua fixture JSON, demo dan seluruh file PHP referensi. Phase 01 dibaca untuk memeriksa batas gate, bukan dieksekusi.

Tidak ada `.git` pada root paket; git tidak ditemukan di PATH atau dua lokasi standar yang diperiksa. Tidak ada commit/diff git yang dapat diklaim. Inventori SHA-256 sebelum/sesudah disimpan sebagai bukti. `tests/` kosong saat awal. `laravel-starter/` berisi satu migrasi referensi, config SAP dan policy read-only; bukan Laravel terpasang.

Browser Chrome headless memakai profil sementara dan viewport desktop 1672×1050 serta mobile 390×844. Server PHP hanya pada `127.0.0.1:8765`, router demo existing. Interaksi dilakukan dengan DOM/Chrome DevTools; screenshot diambil langsung dari halaman yang dirender. Request aplikasi yang diamati hanya loopback. Server dan browser milik sesi dihentikan setelah run. Tidak ada MySQL, SAP, mailbox atau OCR worker yang dihubungkan.

Pemeriksaan akhir menemukan listener PHP lain pada port 8765 (PID 26976, parent PowerShell, dibuat sebelum helper review). Proses tersebut dibiarkan, karena bukan milik helper sesi. PID server/browser yang diluncurkan review (26392/12208) sudah berhenti. Karena port memiliki listener lain, bukti tidak menentukan listener mana yang menerima setiap request; isi fixture/gambar yang diminta dan inline week parity diverifikasi. Lihat `verification-notes.json`. Jangan menghentikan server pengguna hanya untuk membersihkan sesi agen.

## Matriks acceptance Phase 00

PASS di tabel ini terbatas pada aspek yang disebut; PARTIAL berarti ada desain/prototipe tetapi persyaratan belum penuh. NOT IMPLEMENTED bukan pass atau kegagalan integrasi yang sudah berjalan.

| Kriteria | Hasil | Bukti / batas |
|---|---|---|
| Tema mint seluruh delapan area utama, termasuk OCR | PASS visual dasar | 17 screenshot; body `rgb(241,250,244)`, primary yang tersedia `rgb(21,132,84)`, sidebar forest-green; belum audit kontras/keyboard penuh |
| Referensi gambar 08/09 sebagai visual terbaru | PARTIAL | Dipakai untuk tema/layout; angka actual masa depan, tanggal dan badge Connected pada gambar adalah ilustrasi, perlu pengecualian tertulis di bawah |
| Sembilan tab Working Capital | PASS keberadaan | Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR, Rencana AP, Forecast, Funding Holding, Budget vs Actual, Laporan |
| Budget / plan / actual terpisah | PARTIAL | Field dan layar terpisah, tetapi budget tidak dapat diedit; baseline/version/approval belum ada |
| Actual/variance W47–W50 null | PASS fixture/display | “Belum tersedia”; W46 synthetic historical actual; bukan hasil SAP |
| Saldo verified / provisional / missing | PARTIAL | PMO 8,45 miliar fixture; provisional/missing bukan nol; INVALID_MASTER belum ada di layar |
| Funding draft tidak masuk base forecast | PASS contoh fixture | Proposal 500 juta W48 draft; funding base semua minggu 0; tidak membuktikan engine approval |
| Status budget dan approval terpisah dari matching | FAIL | Approved ditampilkan Matched; Draft ditampilkan Review |
| Aksesibilitas dan pencarian | FAIL pemeriksaan terbatas | Input file tanpa accessible label; pencarian kehilangan fokus setelah render |
| Relasi/naming/normalisasi data | PARTIAL | ERD tersedia; konflik nama FK, identitas versi dan lineage actual masih perlu keputusan |
| SAP business-write guard | FAIL reference unit check | 7/8 case benar; POST nested path berakhiran Login diterima policy stub |
| RBAC route/service/query, maker-checker, approval lock | NOT IMPLEMENTED | Checkbox dan toast demo bukan enforcement |
| Double counting, cutoff/as-of, overlap, alokasi atomik, eliminasi konsolidasi | NOT IMPLEMENTED | Belum ada engine/DB, tidak ada negative financial test yang dinyatakan lulus |
| Audit append-only dan snapshot immutable | NOT IMPLEMENTED | Desain ada; tabel audit demo hardcoded |
| Katalog 150 skenario | PASS struktur | 45 bank, 45 AR, 45 AP, 15 integration; expected masih MUST_BE_COMPUTED_BY_TEST_ENGINE |
| Integrasi Laravel/MySQL/SAP/email/OCR | NOT IMPLEMENTED | Paket Phase 0 saja |
| Performance P95 / 1k–100k data | NOT IMPLEMENTED | Tidak ada baseline load test backend; screenshot bukan benchmark |
| Dokumentasi, manual, bukti dan handover sesi | Disediakan | Tautan dan daftar file di bawah |
| Approval tertulis Phase 0 → Phase 1 | PENDING USER | Tidak diberikan atau disimpulkan oleh agen |

## Temuan dan usulan koreksi

| ID | Temuan dan akibat | Rekomendasi / fase |
|---|---|---|
| P0-01 | `renderWC()` memetakan Approved→Matched, semua lainnya→Review. Menyamarkan Draft dan mencampurkan approval anggaran dengan matching bank. | Pertahankan Draft/Review/Approved sebagai budget approval status tersendiri. Perbaikan prototype membutuhkan scope kode terpisah dari review design-only ini; kontrak wajib Phase 09. |
| P0-02 | Saldo Cut-off hanya menampilkan VERIFIED/PROVISIONAL/MISSING; tidak ada contoh INVALID_MASTER. | Rancang state invalid rekening/company/GL mapping dengan alasan, evidence dan larangan eligibility; uji pada Phase 09. |
| P0-03 | Input `samplefile` tidak punya label programatis; pencarian AR/AP mengganti elemen aktif pada setiap input. | Tambahkan label, pertahankan fokus dan navigasi keyboard; validasi ulang saat scope UI diizinkan. |
| P0-04 | Topbar bertanggal Oktober sementara WC W47 November. Gambar 09 menyebut 16–22 Nov sebagai W46 (seharusnya ISO W47), dan gambar 08/09 berisi actual minggu berjalan/masa depan serta status Connected. | Visual 08/09 tetap kanonik untuk warna/layout. Pakai tanggal ISO fixture dan actual null saat belum tersedia; badge koneksi/progress/verified memerlukan bukti nyata. Jangan menyalin isi numerik gambar sebagai aturan bisnis. |
| P0-05 | `wcWeeks` dan tabel cutoff/plan/funding disalin di app.js; tidak membaca fixture sebagai satu sumber runtime. Minggu inline cocok dengan JSON saat run ini, tetapi dapat divergen. | Satu sumber fixture pada prototype bila scope perubahan diizinkan; satu service/query terkontrol untuk backend. |
| P0-06 | `future_not_available` dipakai juga untuk W47 yang sedang berjalan pada 16 Nov; coverage actual hanya label, tanpa evidence/ref/as-of per rollup. | Bedakan in_progress_unavailable/partial/complete dan future_unavailable; versi actual serta coverage eksplisit sebelum perbandingan approved budget. |
| P0-07 | Fixture plan rinci hanya W47; satu company budget IDR, empat contoh cutoff di tiga company. Belum 13 company, multicurrency, minimum reserve, reforecast atau eliminasi funding. | Tetapkan 13-company coverage matrix, bank/currency master, FX/as-of rule, reserve unknown dan eliminasi intercompany sebelum Phase 09. Jangan menyebut contoh ini konsolidasi lengkap. |
| P0-08 | Policy referensi mengizinkan POST apa pun dengan akhiran `/Login` atau `/Logout`, termasuk `/b1s/v2/Invoices(1)/Login`. | Allowlist exact endpoint autentikasi setelah normalisasi base path dan validasi host/source pada Phase 03. Negative test tersimpan; tidak ada request jaringan yang dijalankan dan tidak terbukti ada SAP mutation yang mungkin dari path tersebut. |
| P0-09 | Phase card/prompt 00 awal memerintahkan minimal vertical slice/migrasi meskipun objective no-code dan master prompt design-only. | Dikoreksi pada sesi ini menjadi review-only. Tidak mengubah aturan implementasi fase lain. |
| P0-10 | Tab AR/AP mengganti judul tab tetapi body tetap invoice/allocation; beberapa tab SAP/access juga hanya layout generik. Explainable confidence, retry/error, pagination server-side masih belum ada. | Manual harus membedakan navigasi mockup dari fungsi selesai; lengkapi pada fase masing-masing. |
| P0-11 | CSS memakai alias `--navy`, `--blue`, `--bg` dengan nilai hijau, bukan nama `--color-*` kanonik; override sidebar memakai gradient. | Saat foundation disetujui, satu definisi token kanonik dan alias kompatibilitas bila perlu. Hasil warna dasar lulus, keseragaman token literal belum penuh. |

## Relasi data yang direview — desain, tidak dimigrasikan

```mermaid
erDiagram
    companies ||--o{ sap_data_sources : source_identity
    sap_data_sources ||--o{ sap_documents : snapshot
    companies ||--o{ bank_accounts : owns
    bank_accounts ||--o{ bank_statements : evidence
    bank_statements ||--o{ bank_transactions : movements
    bank_accounts ||--o{ bank_cutoff_balances : cutoff
    companies ||--o{ cash_plan_weeks : plans
    cash_plan_weeks ||--o{ cash_weekly_budgets : budget_versions
    cash_weekly_budgets ||--o{ cash_weekly_budget_lines : baseline
    cash_plan_weeks ||--o{ cash_plan_lines : operational_plan
    cash_plan_weeks ||--o{ cash_weekly_actuals : realized
    cash_weekly_budgets ||--o{ cash_weekly_budget_comparisons : baseline_reference
    cash_weekly_budgets ||--o{ cash_budget_approval_events : approval_history
    cash_plan_weeks ||--o{ intercompany_funding_requests : funding
```

Diagram di atas merangkum hubungan yang sudah diusulkan; bukan skema final. Lineage actual ke transaksi bank/evidence, versi rollup comparison, dan peran company sumber/tujuan funding perlu FK eksplisit setelah normalisasi. Menggambar panah baru tidak sama dengan memasang constraint.

| Gap dictionary | Kontrak yang perlu difinalkan sebelum migrasi modul terkait |
|---|---|
| `source_id` vs `sap_data_source_id`, `account_id` vs `bank_account_id`, `match_id` vs `reconciliation_match_id`, `statement_id` vs `bank_statement_id` | Gunakan nama FK eksplisit konsisten pada field, unique/index, query, policy dan audit; sumber harus cocok dengan company/environment/company_db. |
| `cash_plan_weeks` version pada weekly design, sementara budget juga versioned; dictionary header belum mencantumkan version | Putuskan identitas period/company/currency yang stabil dan pemilik versi budget vs reforecast; comparison mengunci original approved baseline dan actual as-of version. |
| `cash_weekly_actuals` boleh transaksi atau agregat | Pilih grain terdefinisi dan tabel evidence-link yang mencegah bank transaction masuk dua kali; klasifikasi/coverage dan tanggal cutoff terpisah dari approval. |
| Funding dalam kategori `cash_plan_lines` lama dan `intercompany_funding_requests` baru | Tetapkan satu sumber eligible funding dan pasangan eliminasi; jangan menjumlahkan request dan salinannya di plan. |
| SAP doc tunggal di budget/plan vs alokasi lintas minggu | Definisikan FK/source namespace, outstanding lock dan unique/idempotency untuk alokasi parsial; penjumlahan alokasi tidak boleh melewati available amount. |
| Field-level definition belum lengkap di weekly design | Tambahkan tipe/null/default, timestamp as-of, actor, version, approval status, evidence ID/hash, FK delete rule, indexes dan up/down pada fase implementasi; DECIMAL(20,4), bukan float backend. |

Migrasi existing hanya reference `companies` lalu `sap_data_sources`, unique `(company_id, environment, company_db)`; down menghapus child lalu parent. Tidak dijalankan atau diuji terhadap MySQL. Tidak ada perubahan tabel, sehingga ERD/dictionary existing tidak ditulis ulang sebagai seolah sudah final. Working Capital table migration tetap Phase 09 setelah audit reuse.

## User journey dan kontrak implementasi lanjutan

```mermaid
flowchart TD
    A[Company, source, currency, periode, cut-off] --> B[Review evidence per rekening]
    B --> C{Quality dan akses memadai?}
    C -->|Missing atau invalid| D[Perbaiki master atau minta evidence]
    C -->|Provisional dipilih eksplisit| E[Scenario provisional berlabel]
    C -->|Verified| F[Budget AR dan AP draft]
    E --> F
    F --> G[Pilih rencana AR/AP tanpa double count]
    G --> H[Submit, independent review dan approve baseline]
    H --> I[Baseline terkunci dan revisi terpisah]
    I --> J[Actual tervalidasi dengan as-of dan coverage]
    J --> K[Budget vs Actual, variance AR dan AP]
    G --> L[Forecast dari eligible opening dan plan]
    L --> M[Funding Holding request dan approval terpisah]
    M --> N[Recalculate sekali, eliminasi saat konsolidasi]
    K --> O[Laporan dan snapshot berprovenance]
    N --> O
```

Intake: Email/Upload → parser sesuai format → normalisasi → saldo/dedupe/completeness → independent review → eligible matching. Bank: pilih company/source/rekening/periode → kandidat + evidence → alokasi → issue bila berbeda → koreksi eksternal oleh pengguna SAP → read-only resync → independent approval → snapshot. AR/AP: dokumen + payment/credit memo/internal reconciliation pada cutoff → alokasi outstanding → settlement tersendiri → review/snapshot. Matched bank tidak otomatis settled AR/AP atau balanced GL.

Berikut kandidat kontrak route/controller/service/policy, **belum terimplementasi dan belum disetujui sebagai API final**. Semua route berada di auth middleware; policy dan query harus company/source scoped. SAP credential dan data sensitif tidak boleh dibawa ke browser.

| Fase | Route contoh yang diusulkan | Controller / service / job | Permission |
|---|---|---|---|
| 02 | `GET /administration/audit-events` | AuditEventController, AuditTrailService | audit.view + company scope |
| 03 | `POST /sap-sources/{source}/sync-runs` (FAROS), `GET /sap-sync-runs/{run}` | SapSyncRunController, SapSyncCoordinator, SapSyncJob | sap.sync.execute; source registry mengikat company/environment/company_db |
| 04–05 | `POST /statement-imports`, `GET /statement-imports/{import}` | StatementImportController, StatementIntakeService, ParseStatementJob | bank.statement.upload/review |
| 06–08 | `POST /reconciliation-matches/{match}/submit`, `POST /reconciliation-matches/{match}/approve` | ReconciliationApprovalController, ApprovalService + BankMatch/ArSettlement/ApSettlementService | permission approve spesifik modul, maker-checker dan current version |
| 09 | `GET /working-capital/weeks`, `POST /working-capital/budgets`, `PATCH /working-capital/budgets/{budget}` | WeeklyBudgetController, WorkingCapitalService | working_capital.view/draft; edit hanya draft dan scoped company |
| 09 | `POST /working-capital/budgets/{budget}/submit`, `/approve`, `/revisions` | WeeklyBudgetApprovalController, ApprovalService | submit/review/approve terpisah; tidak self-approve |
| 09 | `GET /working-capital/budget-comparisons`, `/forecasts` | BudgetComparisonController, CashForecastService | view; as-of/currency/source provenance required |
| 09 | `POST /working-capital/funding-requests`, `POST /working-capital/funding-requests/{funding}/approve` | FundingRequestController, FundingService | request_funding/approve_funding, source dan target company scoped |

Permission string existing belum seragam (`sap.sync` vs `sap.sync.execute`, bank.import vs bank.statement.upload). Canonical registry harus diputuskan pada Phase 02; jangan otomatis memberi alias yang memperluas hak. Admin tidak otomatis menjadi approver keuangan.

Referensi workflow: [Odoo bank reconciliation](https://www.odoo.com/documentation/19.0/applications/finance/accounting/bank/reconciliation.html) menginformasikan pencarian/matching existing documents dan payments; [customer invoices](https://www.odoo.com/documentation/19.0/applications/finance/accounting/customer_invoices.html) dan [vendor bills](https://www.odoo.com/documentation/19.0/applications/finance/accounting/vendor_bills.html) menjadi referensi perjalanan invoice/payment. Akses halaman langsung sempat timeout; hasil pencarian pada domain resmi berhasil. FAROS mengambil inspirasi pemilihan evidence dan grouped tabs; fitur posting/write-off Odoo tidak menjadi otorisasi SAP write.

## Audit coverage yang wajib dibangun

| Event / tindakan | Data audit dan kontrol | Status sesi |
|---|---|---|
| budget.create/edit/submit/revise | before/after nominal, baseline/revision, reason, actor, company/week/currency | Spec; demo tidak persist |
| budget.review/approve/reject | preparer/reviewer/approver berbeda, version, decision/reason, evidence hash, snapshot reference | Spec; maker-checker negative belum executable |
| plan.allocate/remove | source identity/document, amount/remainder, week, allocation version; atomic lock | Spec; duplicate/over-allocation belum executable |
| cutoff.override | quality lama/baru, last-known/evidence/as-of, pilihan provisional eksplisit dan reason | Spec; bukan verified otomatis |
| actual.classify/rollup | transaction/evidence ID, dedupe key, cutoff/coverage, calculation version | Spec; overlap/cross-period belum executable |
| forecast.recalculate | eligible opening, plan/funding refs, currency, provenance per anggota grup | Spec; draft funding exclusion hanya contoh fixture |
| funding.request/approve | source/target company, amount/currency/week, approval/evidence terpisah | Spec; no SAP posting |
| access.denied/export/view-sensitive | request ID, permission/scope, redacted entity/evidence references | Spec; tidak ada backend route enforcement |
| sap.sync/failure/write-denied | source namespace, period, counts, correlation ID, sanitized reason | Reference guard diuji offline; audit persistence belum ada |

Seluruh event harus append-only, UTC timestamp (display Asia/Jakarta), actor/role pada saat tindakan, company/source, request ID, sanitized before/after dan hash linkage. State dan audit harus atomik/outbox; approval tidak menggantikan bukti eksternal atau snapshot yang selesai. Dokumen dan hash sesi adalah audit pekerjaan review, bukan implementasi audit aplikasi.

## Bukti pengujian nyata

Direktori bukti: [2026-11-16](../../evidence/phase-00/2026-11-16).

- [package-validation.txt](../../evidence/phase-00/2026-11-16/package-validation.txt): `py scripts/validate_package.py`; dua pesan PASS (struktur/katalog dan tema/fixture/roll-forward).
- [php-lint.txt](../../evidence/phase-00/2026-11-16/php-lint.txt): `php -l` untuk router, migrasi, config dan policy; empat file valid secara sintaks.
- [review-results.json](../../evidence/phase-00/2026-11-16/review-results.json): 47 pemeriksaan browser/fixture/HTTP, **43 PASS dan 4 FAIL**. Tidak ada runtime JavaScript exception yang tertangkap pada interaksi yang diuji. Viewport WC mobile tidak overflow halaman; tabel menggunakan scroll container. Ini bukan sertifikasi aksesibilitas semua layar.
- [sap-reference-policy-checks.json](../../evidence/phase-00/2026-11-16/sap-reference-policy-checks.json): 8 offline unit cases, **7 PASS dan 1 FAIL**, tanpa client/HTTP. GET invoices dan auth exact diterima; POST invoices, PATCH, PUT, DELETE ditolak; nested auth suffix keliru diterima.
- [browser-attempt-01.json](../../evidence/phase-00/2026-11-16/browser-attempt-01.json): percobaan browser awal berhenti pada helper yang mengharuskan reason phrase WebSocket tertentu meskipun status HTTP 101 valid. Helper sementara diperbaiki untuk memeriksa status code; run final selesai. Kegagalan ini bukan error aplikasi dan tidak disembunyikan.
- [inventory-before.json](../../evidence/phase-00/2026-11-16/inventory-before.json), `inventory-after.json`, `inventory-diff.json`: integritas file dan scope perubahan; bukan git history.
- `verification-notes.json`: hasil pertama pemeriksaan dokumen berhenti karena file hasil PowerShell memakai UTF-16; hasil tekstual dinormalisasi ke UTF-8 lalu pemeriksaan dokumen diulang. Juga mencatat listener demo lain yang tetap dibiarkan berjalan.

Screenshot desktop: [Dashboard](../../evidence/phase-00/2026-11-16/01-dashboard.png), [Rekening Koran](../../evidence/phase-00/2026-11-16/02-rekening-koran.png), [OCR](../../evidence/phase-00/2026-11-16/03-ocr-review.png), [Bank](../../evidence/phase-00/2026-11-16/04-bank.png), [AR](../../evidence/phase-00/2026-11-16/05-ar.png), [AP](../../evidence/phase-00/2026-11-16/06-ap.png), [Budget](../../evidence/phase-00/2026-11-16/07-wc-budget.png), [Budget vs Actual](../../evidence/phase-00/2026-11-16/08-wc-budget-actual.png), [Cut-off](../../evidence/phase-00/2026-11-16/09-wc-cutoff.png), [Rencana AR](../../evidence/phase-00/2026-11-16/10-wc-plan-ar.png), [Rencana AP](../../evidence/phase-00/2026-11-16/11-wc-plan-ap.png), [Forecast](../../evidence/phase-00/2026-11-16/12-wc-forecast.png), [Funding](../../evidence/phase-00/2026-11-16/13-wc-funding.png), [SAP](../../evidence/phase-00/2026-11-16/14-sap.png), [Administrasi](../../evidence/phase-00/2026-11-16/15-administration.png), [Audit](../../evidence/phase-00/2026-11-16/16-audit.png). Tambahan [WC mobile](../../evidence/phase-00/2026-11-16/17-wc-mobile.png) menampilkan toast simulasi dari klik approval; bukan bukti approval tersimpan.

## Changed files, rollback dan gate

Baru: rencana dan laporan review ini, [manual evaluasi](../guides/phase-00-demo-review.md), serta bukti pada direktori di atas. Update: phase card 00, prompt phase 00, CURRENT_PHASE, DECISION_LOG dan HANDOVER_LOG. File aplikasi/migrasi/aset/fixture tetap sama menurut perbandingan hash akhir.

Rollback hanya perubahan dokumen/bukti sesi ini; salinan awal dokumen existing dan lokasi helper/profil tercatat di `session.json` dan hasil run. Jangan reset workspace atau menghapus file di luar ownership. Tidak ada DB rollback.

**Permintaan review:** pengguna menilai tema/layout dan matriks temuan, lalu menyatakan temuan mana harus ditutup sebelum acceptance dan mana boleh didefer secara eksplisit. Rekomendasi saat ini: belum menyatakan Phase 00 lulus penuh. Jika perbaikan prototype diminta, tetap lakukan di Phase 0 dengan scope baru. Phase 01 hanya dimulai setelah penerimaan Phase 0 dan otorisasi implementasi Phase 01 tertulis; sesi ini tidak memberi approval itu.
