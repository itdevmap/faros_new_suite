# FAROS — Menjalankan Laravel Phase 1

Proyek Laravel riil berada di `faros-app/`. `START_FAROS.ps1` tetap menjalankan demo lama pada 8765. Aplikasi Laravel memakai 8871 dan data MySQL lokal tersendiri; SAP belum terhubung.

## Menjalankan di komputer ini

MySQL 8.4 Laragon harus aktif pada `127.0.0.1:3307`. Jangan memakai service MySQL 5.5 pada port 3306. Konfigurasi development dan testing sudah dibuat lokal dengan akun DB berbeda. Jangan kirim isi `.env`, `.env.testing`, APP_KEY atau password ke chat.

Jika belum mempunyai akun FAROS, dari PowerShell root proyek jalankan:

```powershell
cd faros-app
php artisan faros:user:create
cd ..
```

Masukkan nama dan email Anda. Password diketik melalui prompt tersembunyi, minimal 12 dan maksimal 72 karakter dengan huruf besar, huruf kecil dan angka. Tidak ada akun/password bawaan. Perintah menolak email duplikat dan tidak menimpa akun lama. Akun ini belum memiliki hak approval atau akses data perusahaan; role/company permissions dibangun pada Phase 2.

Lalu jalankan:

```powershell
powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Buka **http://127.0.0.1:8871**, lalu login dengan akun yang dibuat. Biarkan terminal server terbuka; Ctrl+C menghentikan server. Jika 8871 dipakai proses lain, jangan hentikan proses tersebut secara sembarang; gunakan `START_FAROS_APP.ps1 -Port 8873` lalu buka port itu. Peluncur tidak menjalankan migrasi/reset otomatis.

## Evaluasi yang tersedia

Login/logout benar-benar memakai Laravel dan MySQL. Dashboard menampilkan nilai belum tersedia. Navigasi menyediakan Rekening Koran, Bank, AR, AP, Working Capital, SAP dan Administrasi dengan tema mint.

Working Capital memiliki Ringkasan, Saldo Cut-off, Budget Mingguan, Rencana AR, Rencana AP, Forecast, Funding Holding, Budget vs Actual dan Laporan. Tab menjelaskan jenis data yang kelak ditampilkan; belum ada input budget, matching, actual, approve atau funding transfer. Tidak ada dummy financial data atau klaim saldo verified. Isi prototype lama tidak dimigrasikan ke database aplikasi.

Tab berfungsi dengan navigasi HTTP yang diperbarui tanpa reload penuh jika JavaScript aktif; tautan biasa tetap bekerja jika JS mati. Form login/logout menampilkan pending selama request. Kesalahan login tidak menjelaskan apakah email terdaftar. Setelah lima percobaan gagal, tunggu sekitar 60 detik. Hubungi administrator untuk akun yang dinonaktifkan; tidak ada reset-password email pada fase ini.

## Instalasi ulang pada checkout baru

Prasyarat: PHP 8.3+ beserta ekstensi Laravel/pdo_mysql, Composer, dan MySQL 8 lokal. Versi tervalidasi sesi ini PHP 8.5.10, Composer 2.10.3, MySQL 8.4.3 dan Laravel 13.42.0 dari composer.lock. Tidak diperlukan Node/npm untuk UI ini.

```powershell
cd faros-app
composer install
cd ..
php scripts/setup-faros-local.php --initialize-local
cd faros-app
php artisan migrate --no-interaction
php artisan migrate --env=testing --no-interaction
php artisan faros:user:create
cd ..
```

Helper setup hanya untuk loopback 3307/MySQL 8 dan schema baru `faros_phase01_local` / `faros_phase01_testing`; ia membuat password DB acak dan APP_KEY berbeda dalam `.env`/`.env.testing` yang diabaikan git. Akun administrator default yang dipakai hanya dicoba pada server lokal; bila administrator mempunyai password, atur `FAROS_SETUP_ADMIN_USER`/`FAROS_SETUP_ADMIN_PASSWORD` secara lokal tanpa memasukkannya ke repository/output. Helper menolak `.env`, schema atau akun FAROS yang sudah ada. Jangan menghapus konfigurasi/database yang sudah dipakai agar dapat menjalankannya ulang. Untuk server/port lain, lakukan konfigurasi manual sesuai contoh dan sesuaikan guard secara eksplisit setelah review; tidak ada fallback ke SQLite.

Database development tidak di-seed. Jangan menjalankan `migrate:fresh` atau rollback pada data yang ingin disimpan. `.env` memakai debug=false, session encrypted/database, cache database dan queue database. Belum ada business worker yang perlu dijalankan. Jangan menjalankan script setup Composer lama dari skeleton; prosedur yang didukung adalah di atas.

## Pengujian dan audit

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\check-phase01.ps1
py scripts/phase01-browser-check.py
```

Unit/feature tests memakai transaksi pada MySQL testing dan menolak database development, user root, URL override, server/port lain atau config cached. Jalankan pengujian secara serial. Browser helper memerlukan Chrome lokal, memakai port 8872 eksklusif, membuat satu identitas QA sintetis di DB testing, mengambil screenshot, lalu menghapus hanya identitas/event QA tersebut dan menghentikan proses miliknya. Jangan gunakan helper itu untuk produksi.

`auth_events` mencatat provisioning, login sukses/gagal/limit, logout dan pencabutan sesi. Audit auth ini belum audit keuangan immutable lengkap; Phase 2 akan mengatur RBAC, company scope dan audit menyeluruh. Tidak ada UI pengelolaan user atau audit export pada Phase 1.

## Troubleshooting dan rollback

- Halaman login gagal: pastikan MySQL 8.4/3307 aktif dan schema hasil setup tersedia. Jangan mengganti ke port MySQL 5.5. Periksa log lokal tanpa membagikan credentials/session.
- APP_KEY/config hilang: simpan cadangan `.env` dengan aman; jangan meregenerasi key pada data/sesi yang ingin dipertahankan. Helper menolak menimpa file existing.
- Testing menolak config cache: hapus hanya cache konfigurasi dengan `php artisan config:clear`, lalu periksa `.env.testing`. Jangan melemahkan guard untuk menjalankan tests pada local/prod.
- Akun pertama: buat melalui CLI di atas; pendaftaran publik sengaja tidak tersedia.
- Rollback migrasi hanya diverifikasi pada DB testing. Untuk pengembalian kode, gunakan daftar file di delivery dan backup dokumen sesi. Jangan drop schema development/account jika sudah berisi pekerjaan pengguna. Tidak ada perubahan SAP yang memerlukan rollback.

Rincian scope, hasil checks, screenshots, migration impact dan keterbatasan ada di `docs/reviews/PHASE_01_DELIVERY.md`. Selesainya fondasi tidak mengotorisasi Phase 2 atau integrasi SAP.
