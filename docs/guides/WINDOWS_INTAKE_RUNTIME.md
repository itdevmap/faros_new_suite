## Penjaga scan/parsing otomatis — 12 Desember 2026

Perbaikan terbaru menggantikan perilaku lama cleanup worker intake saat jendela launcher ditutup. `START_FAROS_APP.ps1` kini memanggil `faros:intake:ensure`; penjaga terpisah menghidupkan kembali worker setelah recycle memori/waktu atau gangguan sementara terbatas. Rekening Koran menyediakan panel status dan tombol aktivasi bagi Admin. Stop tetap kooperatif melalui `faros:intake:stop`; tunggu status Tidak aktif sebelum memulai kembali. SAP/reconciliation tetap proses terpisah. Baca [panduan terbaru](INTAKE_WORKER_AUTOMATIC_RECOVERY.md) dan [bukti](../reviews/INTAKE_WORKER_RECURRENCE_20261212.md). Bagian startup/cleanup lama di bawah bersifat historis untuk intake yang belum memakai penjaga.

## Pembacaan Excel ? 12 Desember 2026

Upload dan baca otomatis `.xls` serta `.xlsx` kini memakai alur scan, mapping, persentase dan Submit Review existing. Panduan lengkap: [BANK_EXCEL_IMPORT.md](BANK_EXCEL_IMPORT.md). Approval tetap terpisah; gunakan file bank asli, jangan sekadar mengganti ekstensi.

# Konfirmasi periode CSV ? 12 Desember 2026

CSV bank dapat tidak mencantumkan periode laporan. Buka **Rekening Koran -> Lihat Hasil / Preview -> Konfirmasi periode unduhan bank**, isi tanggal awal?akhir yang benar-benar dipilih saat mengunduh, centang konfirmasi, lalu **Simpan Periode & Validasi Ulang**. Tanggal tidak diisi dari transaksi pertama/terakhir. Sistem menyimpan pengguna/konfirmasi pada audit dan memeriksa seluruh transaksi serta saldo pada attempt baru. Dokumen asli tetap utuh. Formulir ini tersedia untuk CSV otomatis tanpa periode; periode asli yang sudah ada tetap digunakan.

Untuk BCA berakhiran2133/import#90a5e2a8, pengguna mengonfirmasi **1?10Desember2026**. Hasil terbaru **#b3ab0b2b:7transaksi,Parsing100%,Validasi100%(13/13),diajukan review otomatis**. Refresh Riwayat, tanpa upload ulang. Versi92% lama tetap riwayat. Label Isi transaksi dan Periode laporan membedakan validitas nilai dari kelengkapan bukti; persentase bukan probabilitas akurasi CSV. Review/approval tetap terpisah. [Laporan dan bukti](../reviews/CSV_PERIOD_CONFIRMATION_20261212.md).

Catatan11Desember di bawah adalah keadaan sebelum konfirmasi periode ini tersedia.

# Pembacaan CSV 11 Desember 2026

Ekspor **Jatim** kini mengenali Posting Date `DD/MM/YYYY HH:mm:ss`, metadata Account/Period/Starting-Ending Balance, serta kolom bank `Crrency`. Pilih urutan tanggal DD/MM/YYYY sesuai konfirmasi sumber. Baris total akhir hanya dianggap bukti non-transaksi jika total debit, kredit dan saldo akhirnya cocok persis; file asli tetap utuh. Import `#6f42fb5c` sudah diproses ulang: **21 transaksi, parsing100%, validasi100% (13/13), diajukan review otomatis**. Refresh Riwayat lalu buka Lihat Hasil / Preview; review dan approval tetap tahap terpisah. Rincian dan bukti: [audit Jatim](../reviews/PANIN_CSV_VALIDATION_20261211.md) (nama file audit mengikuti nama investigasi awal sebelum koreksi bank).

Pembaruan pemisahan validasi: CSV unduhan bank dapat berisi transaksi valid tanpa label periode laporan. FAROS menampilkan **Isi transaksi valid; periode ekspor belum tercatat** jika hanya metadata tersebut yang belum ada. Untuk90a5e2a8:7baris,Parsing100%,Validasi92%(12/13). Satu pemeriksaan periode tetap wajib untuk approval/cut-off; tidak ada penetapan periode dari tanggal transaksi pertama/terakhir. File asli tidak perlu diedit. Lihat [BANK_CSV_CONTENT_VALIDATION_20261211.md](../reviews/BANK_CSV_CONTENT_VALIDATION_20261211.md).

Perbaikan lanjutan mengenali ekspor metadata `label,=,nilai`, Starting/Ending Balance, tanggal dengan apostrof Excel dan kolom DB/CR tanpa judul yang nilainya eksplisit. Ringkasan saldo tetap tersimpan dalam inventaris sebagai non-transaksi.

Jika tanggal ambigu, buka **Lihat Hasil / Preview → Spreadsheet Mapping → Urutan tanggal CSV**, pilih konvensi yang telah dikonfirmasi dari sumber, kemudian **Baca CSV Otomatis**. Pilihan tersimpan dan diaudit per attempt; otomatis tetap tidak menebak tanggal. Pilihan format tidak menggantikan periode yang memang tidak tercantum pada sumber. Riwayat lama dan dokumen asli dipertahankan; approval tetap terpisah. Hasil aktual dan kendala tersisa: [CSV_VALIDATION_REPAIR_20261211.md](../reviews/CSV_VALIDATION_REPAIR_20261211.md).

# Pemulihan 11 Desember 2026 — scan dan parser adalah tahap berbeda

Jika Riwayat menampilkan `INTAKE_SCANNER_DEFINITIONS_STALE` dan `Worker berhenti`, jalankan dua perintah berikut dari folder `faros_new_suite`.

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\SETUP_FAROS_CLAMAV.ps1 -Environment Local
powershell -NoProfile -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Gunakan `-Environment Local` untuk web yang membaca `.env`, termasuk saat memakai sumber Production. Untuk akses LAN, tambahkan `-BindAddress` dengan alamat IPv4 server dan `-Port` dengan port yang dipakai. Setup ClamAV dan launcher sama-sama mencari PHP 64-bit yang kompatibel, termasuk runtime FAROS. Worker memproses job yang masih mengantre. Jalankan retry per dokumen yang sebelumnya gagal dipindai dari Riwayat setelah scanner sehat.

Pada server FAROS di `192.168.1.180:8001`, jalankan:

```powershell
powershell -NoProfile -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1 -BindAddress 192.168.1.180 -Port 8001
```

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

Launcher `START_FAROS_APP.ps1` juga memuat `config/php-performance/faros-performance.ini` khusus proses FAROS. OPcache CLI aktif dan perubahan file PHP diperiksa setiap request (`validate_timestamps=1`, `revalidate_freq=0`); php.ini mesin tidak diubah. `artisan serve --no-reload` mempertahankan scan directory tambahan pada child. Restart launcher setelah mengubah `.env`; perubahan PHP biasa tetap terdeteksi. Bind address dan port tetap parameter existing. Ini mengurangi kompilasi berulang, bukan meng-cache hasil finansial atau menjamin seluruh pembukaan di bawah satu detik.

EICAR adalah [fixture uji antivirus resmi](https://www.eicar.org/download-anti-malware-testfile/), bukan malware nyata. Pada mesin ini Defender menghapus fixture sebelum ClamAV dapat membacanya; FAROS menganggap kegagalan akses sebagai gagal, tidak bersih. Jangan membuat pengecualian Defender untuk memaksa PASS. Test infeksi kontrak tetap dijalankan; verifikasi exit 1 EICAR nyata memerlukan lingkungan pengujian keamanan yang mengizinkan fixture tanpa mengurangi proteksi mesin pengguna.
