> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Menjalankan FAROS dan memverifikasi Database QA

Instal dependensi terkunci dengan `composer install` dari `faros-app`. Instalasi Windows LAN memakai PHP yang kompatibel dengan `composer.lock`, PDO MySQL, BCMath, ZIP, dan MySQL 8 pada `127.0.0.1:3306`. Installer database juga membutuhkan MySQLi. Jalankan layanan web dan worker dengan binary dan `php.ini` yang sama. Gunakan HTTPS dan hosting PHP yang sesuai untuk deployment tetap.

## Pemisahan akses database

Instalasi baru menjalankan `SETUP_FAROS_DB.ps1` dari root. Setup membuat schema, runtime user dengan hak CRUD, dan `.env` privat untuk tiap environment. Wrapper meneruskan kredensial migrator melalui variabel proses dan menerapkan migrasi ke kedua schema. `migrate-faros-local.php` menolak host, port, schema, akun runtime, URL koneksi, socket, dan cache konfigurasi yang tidak sesuai target. Kredensial migrator tidak diperlukan oleh server web, worker, scheduler, atau PHPUnit.

Pada MySQL 8 dengan binary logging aktif dan `log_bin_trust_function_creators=0`, migrator harus punya wewenang yang dibutuhkan MySQL untuk membuat trigger. QA menggunakan administrator lokal yang terpisah dari runtime. Pertahankan identitas definer yang memiliki akses sesuai isi trigger. Jangan memberikan hak `TRIGGER` kepada akun runtime untuk menjalankan migrasi.

Pada instalasi lama, inventarisasi `information_schema.TRIGGERS` dan `SHOW GRANTS` sebelum penyesuaian. Ambil backup konfigurasi, definisi trigger dan evidence. Siapkan definer yang sesuai pada salinan QA. Periksa ulang setiap trigger, audit-chain, dan mutasi bukti approved pada salinan itu. Jadwalkan cutover saat deployment dihentikan, terapkan definisi trigger yang ekuivalen dengan definer baru, verifikasi kontrol, lalu cabut hak DDL/`TRIGGER` runtime. Berhenti sebelum pencabutan jika masih ada trigger dengan runtime sebagai definer. Jalankan kembali aplikasi dan worker setelah smoke test lulus. Untuk rollback, pulihkan definisi dan hak yang diperlukan dari backup yang disiapkan pada change window. Pertahankan semua histori finansial dan audit.

## Schema pengujian

Jalankan dari root FAROS. Gunakan `--initialize...` sekali untuk tiap schema baru. Pada run berikutnya, gunakan migrator langsung untuk menerapkan migrasi yang masih pending.

```powershell
php scripts/setup-faros-local.php --initialize-stabilization-qa
php scripts/migrate-faros-local.php --stabilization-qa
php scripts/setup-faros-local.php --initialize-stabilization-e2e
php scripts/migrate-faros-local.php --stabilization-e2e
```

Schema QA PHPUnit dibuat kosong agar bootstrap administrator dapat diuji dari keadaan awal. Browser dan worker memakai akun CRUD, schema, session, audit chain, antrean, dan direktori berkas statement tersendiri. Runner PHPUnit memakai direktori storage sementara unik dan menahan lock per schema selama suite berjalan. Ini menjaga `Storage::fake()` dan transaksi dari gangguan run lain. Gunakan PowerShell baru untuk masing-masing alur. File `.env.stabilization-*` menyimpan konfigurasi lokal dan diabaikan Git. Hasil versi PHP aktual dan coverage ada di laporan.

```powershell
$qaPhp = (Get-Command php).Source
$filter = '^(?!.*::test_(real_private_pdf_export_preserves_scope|pdf_escapes_untrusted_values_and_contains_no_remote_or_javascript_actions)$).*'
powershell -ExecutionPolicy Bypass -File scripts/invoke-faros-stabilization-qa.ps1 $qaPhp vendor/bin/phpunit --filter $filter
```

Aktifkan scanner ClamAV yang didukung dengan database signature terkini pada proses uji melalui `FAROS_CLAMSCAN_BINARY` dan `FAROS_CLAMAV_DATABASE`. Jalankan `IntakeScanRuntimeTest` dengan `FAROS_TEST_REAL_CLAMAV=1` untuk pemeriksaan executable lokal, fixture bersih, dan timeout. Tes EICAR memakai fixture antivirus resmi ketika host mengizinkan penyimpanan file uji standar. Jangan membuat pengecualian antivirus.

Upload kartu memindai dan mengekstrak file sementara sebelum membentuk evidence kartu. `FAROS_CLAMSCAN_TIMEOUT` mempunyai nilai default 90 detik dan dibatasi maksimal 135 detik agar pemindaian tetap dalam anggaran job. Pada nilai default, anggaran request upload kartu yang berizin adalah 135 detik untuk CSV/XLSX dan 685 detik untuk PDF masuk yang dapat memerlukan OCR. Anggaran request mengikuti konfigurasi scanner. Sesuaikan batas request proxy dan PHP-FPM untuk endpoint upload pada deployment permanen agar tidak memutus proses lebih awal. Pemeriksaan checksum tetap berlaku.

```powershell
$env:FAROS_QA_KIND = 'e2e'
powershell -ExecutionPolicy Bypass -File scripts/invoke-faros-stabilization-qa.ps1 $qaPhp ../docs/stabilization/verify-workers.php
```

Worker `faros:intake:work` sekarang melayani `intake`, `parsing`, dan `email`. Gunakan `faros:intake:stop` untuk menghentikan worker lama secara kooperatif, lalu mulai worker baru melalui launcher saat perubahan dirilis. Worker SAP dan rekonsiliasi memiliki proses terpisah. Scheduler tetap menjalankan jadwal yang tercatat pada `schedule:list`. Koneksi SAP dan Gmail pada harness adalah respons mock. Kebutuhan akun sandbox serta sampel OCR dijelaskan di laporan stabilisasi.
