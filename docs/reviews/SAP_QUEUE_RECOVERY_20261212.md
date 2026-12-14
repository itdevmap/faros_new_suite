# Pemulihan antrean SAP PMI — 12 Desember 2026

## Scope sebelum tindakan

Keluhan: SAP → Riwayat menampilkan PMI Production periode 1 Januari–31 Desember 2025 tetap queued. Pemeriksaan aktual: managed SAP worker running=false; tidak ada proses PHP worker SAP; satu job SAP id186, attempts=0, reserved_at=null. Run e34d9e14-5258-4e44-9d0a-3a4ff1cef1bd, company/source3, version4 masih queued. Sumber aktif dan terakhir diuji 09:37 WIB. Database local sama dengan web8871; label Production adalah namespace sumber SAP. Seluruh 33 file migrasi berstatus Ran, tanpa migrasi baru.

Ownership: dokumen ini, scripts/sap-queue-recovery-status.php dan docs/evidence/sap-queue-recovery/2026-12-12/. Tidak mengedit START_FAROS_APP.ps1 atau file parsing/intake yang sedang berubah oleh pekerjaan lain.

Tindakan: nyalakan satu managed `faros:sap:work --env=local` tersembunyi dengan memory_limit512M; lock existing mencegah duplikasi. Proses hanya permintaan pengguna yang sudah queued, tidak enqueue/retry/reset run. Jangan menjalankan recovery-stale global. Tidak mengubah kredensial, hak akses, sumber, kebijakan TLS, cutoff, approval atau SAP bisnis.

Menu terdampak: SAP Sync Periode/Riwayat. Dependensi langsung: snapshot SAP dan otomatisasi AR/AP/Bank yang sudah ada setelah publish. Tidak menjalankan worker rekonsiliasi atau sweep modul lain. Jangan menyamakan kemajuan pengambilan dengan snapshot completed atau business UAT.

Acceptance: worker health running=true; job existing mulai diproses; catat status/progress/error aktual dan apakah snapshot diterbitkan. Pastikan namespace company3/source3/Production/PMI/version4 tetap sesuai, audit sync autentik, tidak ada permintaan sync baru atau perubahan source. Jalankan tes runtime terkait lock/heartbeat/isolation; hasil live terpisah dari tes sintetis.

Rollback: bila perlu, `php artisan faros:sap:stop --env=local` menghentikan managed worker setelah job aktif selesai. Pertahankan job/run/snapshot/audit, tanpa reset atau penghapusan data. Tidak ada perubahan schema/ERD atau runtime source; relasi tetap job SAP → run pengguna → validasi source/permission → GET SAP → snapshot immutable → otomatisasi existing.

## Hasil

Managed worker PID9296 dimulai tersembunyi pada 09:47:10 WIB, health running=true. Pada 09:47:35 WIB run existing berubah queued → running, 1.218 record dan 2/11 objek; job186 attempts1/reserved, tidak ada sync request baru (jumlah run tetap16). Belum ada snapshot untuk run ini. Source3 tetap company3/Production/PMI/version4, aktif dan last_test_at tidak berubah. Audit sync.queued dan sync.started masing-masing authenticated=true. Log worker tidak berisi error pada pemeriksaan itu.

Tes fokus `php artisan test --compact tests/Unit/SapRuntimeTest.php`: 2 passed / 6 assertions, 2,97 detik, exit0. Mencakup pemisahan environment/database/queue dan fresh/stale heartbeat, busy lease serta released lock. PHP lint helper exit0. Ini bukan live-sync completion atau business UAT. Tidak ada perubahan aplikasi/UI, sehingga tidak ada screenshot UI baru atau full financial regression. Bukti aktual tersanitasi: before.json, after-start.json, worker-owner.json dan log worker di direktori evidence task.

## Panduan dan batasan

Refresh SAP → Riwayat untuk melihat progress run e34d9e14. Tidak perlu klik Sync ulang saat running. Completed baru berarti snapshot lengkap diterbitkan; fetched_count selama running adalah kemajuan sementara. Bila gagal, gunakan error aktual dan periode yang sesuai melalui alur permintaan existing, jangan reset run atau bypass batas.

Untuk startup berikutnya, gunakan `START_FAROS_APP.ps1` yang sudah menyalakan worker SAP selain web/intake. Menjalankan `artisan serve` saja hanya menjalankan web. Pemulihan SAP terpisah: dari faros-app jalankan `php -d memory_limit=512M artisan faros:sap:work --env=local`; managed lock menolak duplikasi. Label sumber Production tidak berarti memakai database QA testing. Tetap gunakan database yang sama dengan web.

Penyebab langsung queued: worker SAP tidak aktif. Alasan proses sebelumnya berhenti belum diketahui; jangan menyatakan crash/memory/timeout tanpa bukti. Worker yang dinyalakan tetap berjalan untuk permintaan pengguna. Belum menambahkan service supervisor permanen. Tidak mengaktifkan worker rekonsiliasi atau mengubah START_FAROS_APP.ps1 yang sedang dimodifikasi pekerjaan lain.

Changed files task ini hanya review ini, helper status read-only, evidence dan append handover. ERD/schema/migrasi tidak berubah. Audit bisnis memakai event existing; tidak membuat approval atau posting SAP. Ini pemulihan operasional dalam scope permintaan pengguna, bukan pembukaan fase baru.
