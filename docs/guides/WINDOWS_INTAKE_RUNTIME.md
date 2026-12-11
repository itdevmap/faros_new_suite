# Pemulihan 11 Desember 2026 — scan dan parser adalah tahap berbeda

Jika Riwayat menampilkan `INTAKE_SCANNER_DEFINITIONS_STALE` dan `Worker berhenti`, perbarui definisi resmi lalu jalankan launcher dari root proyek:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\SETUP_FAROS_CLAMAV.ps1 -Environment Local
powershell -NoProfile -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Gunakan `Local` untuk web lokal yang membaca `.env`, termasuk ketika sumber bisnis yang dipilih adalah Production. `php artisan serve` sendiri tidak menjalankan worker. Jangan menonaktifkan antivirus atau menaikkan batas usia definisi untuk meloloskan dokumen. Pending job yang masih ada akan diproses oleh worker; jangan upload ulang atau retry semua queue. Retry scan hanya untuk attempt gagal melalui aksi berwenang setelah scanner sehat.

Scan Bersih belum menjamin parsing/validasi berhasil. Parsing 100% dapat berarti seluruh baris sudah diinventarisasi, sementara baris invalid tetap menahan validasi. Periode ambigu, identitas rekening, currency, saldo awal/akhir dan persamaan saldo harus tetap diperiksa. Detail hasil pemulihan dua CSV Production dan kendala format tersisa: [INTAKE_RECOVERY_20261211.md](../reviews/INTAKE_RECOVERY_20261211.md). Tidak ada approval otomatis dari pemulihan ini.

# Update18November2026 — SAP worker memory

Follow [SAP_SYNC_MEMORY_RECOVERY.md](SAP_SYNC_MEMORY_RECOVERY.md) for SAP512M worker startup and new-request retry. Earlier plain worker command below is superseded for SAP. Scanner/intake settings unchanged. Actual SAP retry not yet verified.

# Menjalankan upload dan antivirus di Windows

Scope: perbaikan scan rekening koran lokal/Testing, 17 November 2026. SAP dan Production tidak disentuh. Jalankan perintah dari root proyek dengan PHP pada PATH, MySQL lokal aktif, dan konfigurasi privat yang sudah tersedia. Jangan mengganti APP_KEY atau membuat ulang database.

## Instalasi resmi

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\SETUP_FAROS_CLAMAV.ps1 -Environment Testing
```

Script mengambil ZIP Windows x64 dari [rilis resmi Cisco-Talos](https://github.com/Cisco-Talos/clamav/releases), memverifikasi SHA256 dari metadata HTTPS resmi, lalu menjalankan FreshClam. Tidak ada perubahan execution policy permanen, pengecualian Windows Defender, pengiriman file bank ke layanan luar, atau scanner pengganti. Lihat [instalasi resmi Windows](https://docs.clamav.net/manual/Installing.html) dan [pembaruan definisi](https://docs.clamav.net/manual/Usage/SignatureManagement.html).

Portable runtime berada di `.runtime/clamav` (diabaikan git). FreshClam menggunakan database resmi yang ditandatangani. Jika download, verifikasi, atau update gagal, hentikan dan perbaiki penyebabnya; jangan menonaktifkan scanner. Script hanya menulis `FAROS_CLAMSCAN_BINARY` dan `FAROS_CLAMAV_DATABASE` ke file environment yang dipilih. Nilainya merupakan path absolut dengan tanda kutip agar spasi path Windows aman. Kredensial aplikasi tidak dibuat ulang.

Ulangi dengan `-Environment Local` untuk server pengguna yang memakai `.env`; **data environment Testing di halaman berbeda dari APP_ENV=testing**. `.env.testing` tidak otomatis dipakai oleh web lokal. Instalasi/definisi yang sama dapat digunakan keduanya. Jangan memublikasikan `.env` atau `.runtime`.

## Startup terkontrol

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
# Untuk server Testing terpisah:
powershell -NoProfile -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1 -Environment Testing -Port 8882
```

Startup memeriksa scanner, freshness definisi (maksimal 72 jam), konfigurasi database queue, dan retry_after. Jika gagal, startup menolak memulai proses baru; server lama dipertahankan dan file tidak dibebaskan dari karantina. Perbaiki scanner lalu jalankan lagi.

Jika port sudah digunakan, script mempertahankan server tersebut. Pastikan port itu memang server FAROS dengan environment yang dipilih; script tidak mengubah environment server yang sedang berjalan. Worker PHP tersembunyi dijalankan hanya jika belum ada heartbeat aktif. Lock file per environment/database mencegah worker FAROS kedua, termasuk bila startup dipanggil bersamaan. Worker mendengarkan **database / intake,parsing**, bukan queue default saja. Log privat ada di `faros-app/storage/logs/intake-*.out.log` dan `.err.log`.

Ctrl+C menutup worker milik pemanggilan tersebut; worker/server yang sudah ada tidak dihentikan. Windows tanpa pcntl tidak menjamin hard timeout Laravel, sehingga scanner menggunakan timeout proses Symfony sendiri (90 detik); job scan 180 detik, lease 240 detik, parser/worker 600 detik, database retry_after 900 detik. Jika proses dihentikan paksa, biarkan lease habis dan gunakan recovery/retry. Jangan menghapus jobs, uploads, lock file aktif, atau mengganti queue menjadi sync.

## Pemeriksaan dan pemeliharaan

```powershell
cd faros-app
php artisan faros:intake:health --env=local --scanner-check --json
php artisan faros:intake:work --env=local
php artisan faros:intake:recover-stale --env=local
# Berhenti aman setelah job saat ini selesai:
php artisan faros:intake:stop --env=local
```

Health mengembalikan kode keluar nonzero bila scanner/queue/config tidak siap. `worker.running` diperiksa terpisah; instalasi scanner boleh berhasil sebelum worker dimulai. Health tidak menandai dokumen bersih. Scan selalu menjalankan pemeriksaan nyata dan menerima exit 0 saja sebagai bersih; exit 1 ditolak, exit lain/timeout tetap karantina.

Jalankan setup updater setiap hari sebelum startup (atau jadwalkan melalui pengelola Windows dengan akun runtime yang sesuai). Script idempotent untuk arsip terverifikasi. Jangan memakai definisi lama ketika update gagal. Jika konfigurasi Laravel pernah di-cache, lakukan maintenance `php artisan config:clear --env=local` setelah memverifikasi environment, lalu restart worker; startup menolak cache konfigurasi untuk menghindari config lintas environment.

Worker hanya menangani intake/parsing; scheduler Laravel untuk Gmail/recovery tetap perlu dijalankan bila memakai jadwal otomatis. Perintah recovery juga dapat dijalankan manual: pending lebih dari 15 menit dan scan yang melewati lease menjadi gagal dengan audit, bukan bersih. Retry berwenang memerlukan scanner sehat dan akan mencatat attempt baru. Jangan menjalankan `queue:retry all` atau menambah hak finance hanya untuk memulihkan scanner.

## Skema dan rollback

Migrasi additive `2026_11_17_000015_add_import_scan_runtime_fields.php` menambah tiga kolom nullable pada statement_imports. Pada mesin lokal yang sesuai guard, `php scripts/migrate-intake-runtime.php --testing` memakai kredensial setup sementara untuk DDL; `--local` implisit untuk kompatibilitas web pengguna. Runtime user tetap CRUD tanpa DDL. Target lain ditolak. Tidak ada reset/migration lama yang diubah.

Rollback aplikasi: hentikan worker yang dimiliki, periksa source terkini dan pulihkan delta milik perbaikan ini dari backup/evidence; jangan menimpa pekerjaan sesi lain. Pertahankan uploads, scan telemetry, audit, dan signature proof. Jangan melakukan migration rollback bila attempt sudah tercatat. `FAROS_AUTO_PARSE_AFTER_SCAN=false` dapat menghentikan handoff otomatis saat maintenance, tetapi tidak menonaktifkan scan; dokumen bersih tetap memerlukan parser/review/approval yang sah.

## Pengujian aman

EICAR adalah [fixture uji antivirus resmi](https://www.eicar.org/download-anti-malware-testfile/), bukan malware nyata. Pada mesin ini Defender menghapus fixture sebelum ClamAV dapat membacanya; FAROS menganggap kegagalan akses sebagai gagal, tidak bersih. Jangan membuat pengecualian Defender untuk memaksa PASS. Test infeksi kontrak tetap dijalankan; verifikasi exit 1 EICAR nyata memerlukan lingkungan pengujian keamanan yang mengizinkan fixture tanpa mengurangi proteksi mesin pengguna.
