# 01 — Timeout root cause analysis

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Akar lambat yang terbukti ialah tujuh full ordered metadata scans atas 34.268 row snapshot dalam satu request, ditambah validasi publikasi/proof berulang. Index sebelumnya membutuhkan payload/table lookup dan filesort. Worker aktif dan antrean awal kosong; tidak ada bukti SAP dipanggil saat render. Fatal historis 30/60 detik tetap tidak dapat seluruhnya diatribusikan ke URL tertentu karena tidak memiliki correlation ID.

Perbaikan: covering index, full digest sekali dalam consistent display scope, reuse publication/opening-proof hanya selama scope, serta penguatan job display existing. Semua source/permission/cutoff/hash/finance checks tetap; next request menghitung full digest lagi. Cold web read tidak membangun raw source; job existing menyiapkan cache terverifikasi. Tidak menaikkan PHP/web/proxy timeout. Risiko lifecycle Windows ditangani terpisah dengan penjaga dan owner-bound lease, dengan batas hard-timeout/reboot yang masih menjadi gate Production.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

12 Desember 2026 WIB. **Phase A selesai: diagnosis dan rencana; belum ada perbaikan runtime.** Gate implementasi mengikuti [09](09-implementation-plan.md). Semua temuan berlaku pada aplikasi lokal yang memakai sumber berlabel Production, bukan sertifikasi deployment Production.

## Kesimpulan dan tingkat bukti

| Temuan | Tingkat bukti | Implikasi |
|---|---|---|
| Satu GET Bank-to-GL memindai metadata snapshot34268baris tujuh kali: detail, comparison, empat rekening overview, header | Profil aktual + call stack/query hash | Bottleneck utama terukur;239876row visits/request walaupun cache siap |
| Dua sampel controller+Blade28.716s dan29.040s, bukan p95 | Profil exact account3/source2/snapshot3841020c/cutoff12Des | Sudah mendekati batas30s sebelum tambahan middleware/network/contention |
| Query metadata memakai index snapshot/object/source-key dan filesort | EXPLAIN aktual | Index hint saja tidak menyelesaikan pengulangan |
| Rekonsiliasi/SAP/intake aktif; queue kosong | Beberapa runtime observations | Tidak ada bukti backlog menjadi penyebab halaman pada waktu observasi |
| Normal sync historis1101s/1696s, retry_after900s, Windows tanpa pcntl | DB history + runtime/framework code | Batas600s deklaratif tidak menjamin runtime/lease; risiko lifecycle terpisah |
| Satu PHP development server melayani port8871 | Process inventory | Slow request dapat menahan request lain; saturasi HTTP serentak belum diukur |
| Log fatal30/60s tanpa URL/request ID/duration lengkap | Log tersanitasi | Tidak bisa mengatribusikan setiap fatal ke URL Bank-to-GL |
| Slow query log OFF; rincian lock wait/transaction tidak dapat diakses | MySQL variables + denied diagnostic views | Lock historis tidak dapat direkonstruksi lengkap |

Root cause **latensi Bank-to-GL** tervalidasi. Root cause setiap **fatal historis** belum terikat endpoint; jangan menyamakan dua klaim ini. Belum ada bukti panggilan SAP saat render, queue macet, atau Nginx/PHP-FPM sebagai penyebab lokal ini.

## Environment aktual

PHP8.5.10 Windows; CLI max_execution_time0/memory128M, base php.ini max_execution_time30, default_socket_timeout60. Ada fatal60s tetapi nilai efektif web untuk setiap request historis tidak tersedia;60s socket timeout bukan bukti batas request60s. Hanya ManagementReportController ditemukan memakai set_time_limit60, tanpa bukti bahwa ia menghasilkan fatal terkait. Tidak ada nginx/httpd/php-fpm yang teramati atau konfigurasi proxy/FPM di repo; host deployment lain belum diaudit.

MySQL8.4.3, REPEATABLE-READ, max_execution_time0, innodb_lock_wait_timeout50, slow_query_log0/long_query_time10. Status sampel: current row-lock waits0; cumulative154waits/828243ms adalah seluruh uptime dan bukan biaya URL ini. Detail performance_schema.data_lock_waits/information_schema.innodb_trx tidak tersedia untuk akun runtime. Tidak mengubah logging/grants/config.

## Evidence

- [Profil awal dan EXPLAIN](../../evidence/bank-gl-slow-request/2026-12-12/): profile-154056.json,plan.json,scans.json, tiga state observations.
- Profil ulang pada direktori sama: profile-154715.json (timestamp hasil akhir); lihat file aktual untuk provenance. Hash analisis dan overview sama antar dua sampel; jumlah SQL407vs515 berbeda. Ini baseline variasi environment, **bukan before/after fix**.
- [Runtime/host Phase A](../../evidence/faros-v2-performance/2026-12-12/): runtime-154559.json,host.json,health-http.json,runtime-manifest.json. host-first-partial.json dipertahankan karena satu process metadata tidak dapat dibaca pada upaya pertama; host.json hasil koreksi, tanpa command line/secret.

Source code dan rencana rinci: [DB](05-database-query-analysis.md), [queue](03-queue-worker-audit.md), [SAP](06-sap-service-layer-analysis.md), [usulan](07-proposed-fixes.md). Aplikasi, timeout, worker, finance, approval dan snapshot tidak diubah. Tidak ada klaim masalah selesai.

## Perubahan paralel selama audit

Pemeriksaan penutup mendeteksi hash BankReconciliationController.php dan BankWorkspaceSummary.php berubah sesudah manifest15:48UTC;mtime controller15:52:39UTC. Task ini tidak mengedit keduanya. Versi terbaru menambah company movement overview dan deferOtherAccounts pada page; endpoint summary dapat memproses rekening tambahan. Perubahan tersebut dipertahankan. Manifest/delta ada di concurrent-runtime-changes.json. Baseline28–29s berlaku pada versi sebelum perubahan paralel ini; lakukan rebaseline/rebase sebelum implementasi, jangan memakai angka tadi sebagai benchmark versi terbaru.

Observasi15:54UTC juga melihat satu WarmBankWorkspaceProjection reserved (job275,attempt1), worker rekonsiliasi busy, bukan queue kosong lagi. Dibanding emptyqueue15:45UTC, ini menunjukkan state berubah selama penggunaan bersama; asal dispatch tidak dibuktikan. Helper audit baru tidak dispatch. Dua profile yang kami jalankan berakhir ready, tanpa pending. Tidak menyatakan job275macet atau dibuat oleh task ini; tidak stop/retry/cleanup. SAP/intake tetap healthy, failedjobs tetap2. Lihat runtime-155400.json di evidence directory.

Pada checkpoint penutup15:57UTC, perubahan paralel ketiga terdeteksi di public/js/bank-summary-refresh.js: request timeout berubah15s→30s. Ini bukan perubahan task Phase A ini dan tidak dianggap perbaikan akar penyebab. Completion.json mencatat ketiga current hashes. Semua versi dipertahankan; angka baseline dan audit frontend awal mempunyai revision boundary tersebut.
