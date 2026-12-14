# 02 — Slow endpoint inventory

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

| Endpoint / flow | Hasil sesudah perbaikan | Batas bukti |
| --- | --- | --- |
| Exact account3/source2/snapshot3841020c/cutoff12Dec controller+Blade | 30 ready reads; p95 1.124s; 298SQL/read; 1full metadata scan; 0raw payload queries | Local actual retained data, bukan authenticated HTTP server Production |
| Authenticated Bank-to-GL GET | 30 HTTP200 ready; p95 526.4ms | Synthetic Testing native Chrome / satu pengguna |
| GET refresh / filters / pagination | Native pending→ready, failure/retry, duplicate GET guard, old revision discard PASS; scale 30 repeated paging reads PASS | Bukan latency certificate untuk setiap endpoint summary/opening |
| GET /sap/worker/status | Authorized admin200, unauthorized403; infrastructure allowlist PASS | Panel read-only; tidak memicu SAP atau matching |
| SAP sync/business endpoints | Focused fake transport/namespace/atomicity regression PASS | Tidak mengirim actual SAP sync dari diagnostic/benchmark task |

Shared summary/company movement changes dari pekerjaan paralel dipertahankan. Angka Phase A di bawah adalah baseline sebelum perbaikan, bukan hasil terbaru.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Durasi berikut bukan p95 dan bukan seluruh middleware/HTTP kecuali dinyatakan. Angka dari kode adalah konfigurasi, bukan pengukuran latensi. Route: `routes/web.php`; dispatch workspace melalui WorkspaceController ke BankReconciliationController.

| Endpoint | Duration | Bottleneck | Evidence | Root cause | Recommended fix |
|---|---|---|---|---|---|
| GET /workspace/bank?tab=Bank-to-GL, account3/source2/snapshot3841020c/cutoff2026-12-12 |29.040s lalu28.716s controller+Blade | Tujuh scan metadata34268rows, full analysis/proofs/render | profile-154056.json dan profil ulang; EXPLAIN | Repeated display verification/aggregation dalam request | B1consistent read reuse; B2worker-prepared read model jika target belum tercapai |
| GET /bank/workspace-summary | Belum diprofil sendiri | Shared displayComparison kembali memanggil projection | BankWorkspaceSummary, BankReconciliationController::summary | Potensi scan berulang terkonfirmasi sebagai bagian request utama; durasi endpoint tersendiri belum diketahui | Summary dari basis sama, refresh hanya pending, benchmark endpoint sendiri |
| GET /bank/gl-opening/{snapshot} | Belum diprofil | publishedContext/signature + state cache; tidak collect SAP | Controller::glOpeningStatus | Tidak ada bottleneck yang sudah terukur | Pertahankan ringan; observability dan polling lifecycle |
| POST /bank/gl-opening | Belum diprofil; tidak dipanggil audit | Source/permission/request lock/audit/dispatch | Controller::prepareGlOpening, BankGlOpeningEvidence::request | Tidak terbukti lambat; harus tetap antrekan existing job | Pertahankan idempotency/CSRF; jangan replay POST |
| POST /sap/sources/{source}/sync | Belum diprofil; tidak dipanggil audit | Request validation/locks/dispatch saja | SapSync::request | Durasi1101/1696s milik background run, bukan POST endpoint | Pertahankan queue; perbaiki bounded execution worker |
| Bank Matching/workspace/catalog endpoints | Tidak dibenchmark Phase A | Shared BankWorkspaceProjection | Controller/service dependency | Risiko regresi dari shared display optimization | Focused tests sebelum/sesudah Phase B |
| GET /up | HTTP200,0.656s, satu sampel | Health bootstrap | health-http.json | Tidak menunjukkan bottleneck saat sampel | Bukan substitusi benchmark authenticated Bank-to-GL |
| Fatal historis dari laravel.log | Limit30/60s; actual completion duration unknown | Stack DB/Eloquent/Application beragam | runtime JSON timeout_entries | URL/request ID tidak tercatat memadai | Tambah structured request timing/fatal correlation sebelum atribusi |

Tidak membuat inventaris fiktif untuk13perusahaan/60rekening. Database lokal aktual4companies,15bank_accounts,4sources,12snapshots,245366snapshot_rows,435bank_transactions. Target skala lebih besar memerlukan isolated Testing dataset. Tidak menjalankan load serentak pada pengguna aktif.

Concurrent revision note: sesudah baseline, BankWorkspaceSummary mendapat movementOverview dan Controller memakai deferOtherAccounts pada page; summary endpoint versi baru dapat membaca rekening tambahan. Jadi dampak summary harus direbaseline, bukan diasumsikan identik dengan inventory awal. Dua file tidak diedit oleh task ini; lihat manifest delta dan root-cause report.
