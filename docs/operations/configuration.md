# Konfigurasi environment

| Lingkungan | Kondisi implementasi saat diperiksa |
|---|---|
| Runtime operasional | Launcher Windows memuat `faros-app/.env` dan menerapkan `APP_ENV=production`. Partisi operasional di `config/faros.php` adalah `Production` |
| QA engineering | PHPUnit hanya memakai environment `testing` dan schema loopback terdaftar pada guard. Runner memilih konfigurasi privat QA sesuai kebutuhan |
| Histori | Data partisi, tanda tangan dan migrasi terdahulu tetap dapat memiliki label lama. Dokumen arsip dapat menyebut mode browser, port, atau schema legacy |
| Deployment aktual | Host, vhost, akun, sumber provider dan pemindahan data existing **NOT VERIFIED** melalui pekerjaan dokumentasi ini |

Gunakan template environment sesuai target. Database, queue, session, cache dan storage memakai konfigurasi Laravel. Simpan APP_KEY, credential SAP dan Gmail di tempat privat. Perubahan kunci, source atau schema perlu mempertimbangkan data terenkripsi dan jejak audit existing.

Saat web operasional dijalankan terpisah dari launcher, pakai `APP_ENV=production` yang sama untuk web dan worker. Status worker, antrean saldo awal GL, dan arsip bukti memakai namespace environment. Verifikasi status worker SAP dengan `php artisan faros:sap:health --env=production`.

Untuk SAP, tentukan endpoint, scope company serta TLS dan jalankan tes koneksi berizin sebelum sync. Gunakan `FAROS_SAP_BANK_COUNTER_CATEGORIES_JSON` bila perlu mengatur kategori GL lawan. Untuk Gmail, isi client ID/secret secara privat, samakan redirect URI dan aktifkan scheduler hanya setelah mailbox siap. Untuk file intake, siapkan executable ClamAV dan direktori signature, serta OCR pada platform yang digunakan. Gunakan [setup scanner](../../SETUP_FAROS_CLAMAV.ps1) bila sesuai.

`FAROS_CLAMSCAN_TIMEOUT` menentukan batas waktu proses ClamAV dalam detik. Default 90 detik dan maksimum 240 detik. Sesuaikan dengan durasi pemindaian pada host, lalu mulai ulang worker intake agar konfigurasi diterapkan. Dokumen dengan `INTAKE_SCAN_TIMEOUT` tetap di karantina dan dapat dipindai ulang dari **Dokumen Bank → Riwayat** saat scanner siap. Untuk upload kartu kredit, sesuaikan juga batas waktu request proxy dan PHP dengan anggaran upload yang mengikuti konfigurasi scanner.

Sumber [launcher](../../START_FAROS_APP.ps1), [template operasional](../../faros-app/.env.example), [template testing](../../faros-app/.env.testing.example), [partition](../../faros-app/config/faros.php), [Gmail](../../faros-app/config/gmail.php), [scanner](../../faros-app/config/intake.php), [OCR](../../faros-app/config/parsing.php).
