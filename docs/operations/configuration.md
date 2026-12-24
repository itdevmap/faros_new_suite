# Konfigurasi environment

| Lingkungan | Kondisi implementasi saat diperiksa |
|---|---|
| Runtime operasional | Launcher Windows memuat `faros-app/.env` dan menerapkan `APP_ENV=production`. Partisi operasional di `config/faros.php` adalah `Production` |
| QA engineering | PHPUnit hanya memakai environment `testing` dan schema loopback terdaftar pada guard. Runner memilih konfigurasi privat QA sesuai kebutuhan |
| Histori | Data partisi, tanda tangan dan migrasi terdahulu tetap dapat memiliki label lama. Dokumen arsip dapat menyebut mode browser, port, atau schema legacy |
| Deployment aktual | Host, vhost, akun, sumber provider dan pemindahan data existing **NOT VERIFIED** melalui pekerjaan dokumentasi ini |

Gunakan template environment sesuai target. Database, queue, session, cache dan storage memakai konfigurasi Laravel. Simpan APP_KEY, credential SAP dan Gmail di tempat privat. Perubahan kunci, source atau schema perlu mempertimbangkan data terenkripsi dan jejak audit existing.

Saat web operasional dijalankan terpisah dari launcher, pakai `APP_ENV=production` yang sama untuk web dan worker. Status worker, antrean saldo awal GL, dan arsip bukti memakai namespace environment. Verifikasi status worker SAP dengan `php artisan faros:sap:health --env=production`.

Untuk SAP, tentukan endpoint, scope company serta TLS dan jalankan tes koneksi berizin sebelum sync. Gunakan `FAROS_SAP_BANK_COUNTER_CATEGORIES_JSON` bila perlu mengatur kategori GL lawan. Untuk Gmail, isi client ID/secret secara privat, samakan redirect URI dan aktifkan scheduler hanya setelah mailbox siap. Secara default file intake memerlukan executable ClamAV dan direktori signature; OCR juga perlu tersedia sesuai platform. Gunakan [setup scanner](../../SETUP_FAROS_CLAMAV.ps1) bila sesuai.

## Server tanpa ClamAV

Setelah source yang mendukung opsi ini di-deploy, tambahkan pada `faros-app/.env` di server:

```dotenv
FAROS_MALWARE_SCAN_ENABLED=false
```

Nilai bawaan adalah `true`. Mematikan opsi ini menonaktifkan pemeriksaan antivirus untuk upload rekening koran dan kartu kredit. Validasi MIME/format, ukuran, isi file berbahaya yang dikenali validator, private storage, checksum, scope, audit serta review/approval tetap dijalankan. Dokumen baru diproses dengan status `skipped` / **Antivirus dinonaktifkan**, tanpa mengaku lulus scan. Untuk rekening koran, `scanned_at` tetap NULL dan event audit memakai `import.scan_skipped`; kartu kredit memakai `card.document_scan_skipped`.

Jalankan `php artisan config:clear`, lalu restart worker intake melalui pengelola proses server agar proses PHP baru membaca konfigurasi tersebut. Tidak perlu menghapus path binary/database ClamAV; keduanya diabaikan ketika opsi false. Periksa `php artisan faros:intake:health --json --env=production`: `scanner.enabled=false`, `scanner.mode=disabled`, `scanner.ready=true` menandakan kebijakan intake dapat berjalan tanpa scanner. Field ready ini bukan hasil pemindaian antivirus. Queue, memory, permission, lock dan environment tetap harus benar. Launcher Windows menggunakan health yang sama sehingga tidak lagi tertahan oleh ClamAV saat opsi false.

Jika memakai supervisor intake bawaan, penghentian kooperatif tersedia lewat `php artisan faros:intake:stop --env=production`. Tunggu health menunjukkan worker dan supervisor sudah berhenti, lalu jalankan `php artisan faros:intake:ensure --env=production`. Jangan mematikan pekerjaan aktif secara paksa atau menjalankan ensure berulang saat masih stopping.

Dokumen lama yang sudah blocked tidak otomatis diubah; gunakan retry dari rincian dokumen di Riwayat. Dokumen berstatus infected tetap ditolak. Untuk mengaktifkan scan kembali, set `true`, siapkan ClamAV beserta signature, clear config dan restart worker. Bukti skipped tidak dianggap clean; rekening koran memerlukan retry scan nyata sebelum proses berikutnya ketika opsi kembali true. Tidak ada migrasi database atau perubahan akun yang diperlukan. Perubahan ini hanya tersedia setelah source di-deploy, bukan cukup menambah variabel pada versi lama.

`FAROS_CLAMSCAN_TIMEOUT` menentukan batas waktu proses ClamAV dalam detik. Default 90 detik dan maksimum 240 detik. Sesuaikan dengan durasi pemindaian pada host, lalu mulai ulang worker intake agar konfigurasi diterapkan. Dokumen dengan `INTAKE_SCAN_TIMEOUT` tetap di karantina dan dapat dipindai ulang dari **Dokumen Bank → Riwayat** saat scanner siap. Untuk upload kartu kredit, sesuaikan juga batas waktu request proxy dan PHP dengan anggaran upload yang mengikuti konfigurasi scanner.

Sumber [launcher](../../START_FAROS_APP.ps1), [template operasional](../../faros-app/.env.example), [template testing](../../faros-app/.env.testing.example), [partition](../../faros-app/config/faros.php), [Gmail](../../faros-app/config/gmail.php), [scanner](../../faros-app/config/intake.php), [OCR](../../faros-app/config/parsing.php).
