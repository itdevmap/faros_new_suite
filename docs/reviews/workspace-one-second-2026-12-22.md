# Audit pemuatan workspace — 22 Desember 2026

Status: **PARTIALLY IMPLEMENTED**. Optimasi diterapkan; batas maksimal satu detik untuk semua pembukaan **belum tercapai**. Ini pengukuran workstation/LAN lokal, bukan jaminan SLA atau uji banyak pengguna.

## Cakupan dan metode

Audit menggunakan login biasa dengan izin existing, sesi tersendiri, perusahaan SMA dan sumber FAROS Production. Seluruh 51 kombinasi halaman/tab diperiksa melalui HTTP, termasuk alat Dokumen Bank, empat tab Bank, AR/AP, SAP, Master Data, administrasi dan Working Capital. Empat modul utama adalah Dokumen Bank, Rekonsiliasi Bank, AR dan AP. Dashboard juga diukur. Pengukuran HTTP menunggu body selesai; pengukuran Chrome 1366 × 768 menunggu workspace terpasang dan konten utama tersedia. Panel sekunder yang masih pending dicatat tersendiri. Skeleton tidak dianggap data lengkap.

GET dapat menyiapkan cache tampilan melalui worker existing. Audit tidak menekan analisis, matching, approval, sinkronisasi atau retry transaksi. Semua POST bisnis pada browser audit diblokir sebelum skrip aplikasi berjalan. Pengujian tidak mengirim request SAP. Tidak ada nominal/dokumen, credential, cookie atau HTML operasional dalam evidence.

`verified-browser.json` adalah pemeriksaan akhir: perpindahan halaman diverifikasi dengan `performance.timeOrigin`, pathname dan parameter tab. `after-browser.json`/`staged-browser.json` adalah diagnostik awal dengan guard navigasi lebih sederhana; tidak dipakai sebagai hasil penerimaan akhir. Satu percobaan guard query sempat menunggu timeout karena tanda `?` belum dihapus sebelum parsing; proses milik audit dihentikan dan artefaknya diganti dengan pemeriksaan akhir yang valid. Hasil HTTP awal dan akhir memiliki cakupan berbeda sehingga tidak boleh dibandingkan sebagai persentase peningkatan keseluruhan.

## Perubahan

- Pembacaan audit proof berulang dalam satu transaksi tampilan memakai `BankDisplayReadScope`; hanya ID yang belum dibaca diambil kembali. Absence ikut dicatat, daftar kosong tidak menjalankan SQL. Append lokal dan rollback membatalkan hasil sementara. Signature/checksum tetap diperiksa oleh pemanggil.
- Metadata enam tabel AR/AP dibaca sekaligus. Invalidation audit yang sudah dijaga trigger immutable memakai count dan sequence maksimum, tanpa memindahkan dan mengurutkan seluruh audit pada setiap GET. Insert dengan sequence lebih rendah tetap mengubah count. Guard tidak tersedia memakai jalur digest lengkap. Mutable parent, scope, file/configuration, permission dan autentikasi bukti tetap berlaku.
- OPcache khusus launcher FAROS, termasuk CLI web server, memeriksa perubahan PHP pada setiap request. Tidak mengubah php.ini global. `artisan serve --no-reload` mempertahankan konfigurasi scan PHP di child; perubahan `.env` memerlukan restart launcher.
- Peluncuran worker Windows melalui ShellExecute tersembunyi mencegah child mewarisi socket listener web. Tes socket Windows benar-benar dijalankan. Queue, lease dan status finansial tidak diubah.
- Ambang telemetry 1.000 ms berlaku untuk seluruh module registry existing; status preparing dan ready tetap dipisahkan. Telemetry server bukan waktu render browser.
- Error HTTP 500 Rekening Bank diperbaiki: proyeksi CoA kini menyertakan seluruh field namespace yang diperlukan untuk membaca shared encrypted payload. Tidak menonaktifkan pemeriksaan namespace.

## Hasil akhir

Chrome, dua putaran serial, cache/data yang sudah tersedia; waktu sampai konten utama terlihat:

| Area | Rentang | Sampel ≤ 1 detik / seluruh sampel |
|---|---:|---:|
| Dashboard | 1,131–2,098 detik | 0 / 2 |
| Dokumen Bank | 0,333–0,503 detik | 6 / 6 |
| Rekonsiliasi Bank | 0,429–1,548 detik | 5 / 8 |
| Rekonsiliasi AR | 0,597–1,719 detik | 3 / 6 |
| Rekonsiliasi AP | 0,472–0,924 detik | 6 / 6 |

Total **20/28** memenuhi satu detik untuk konten utama, nol error halaman, nol POST bisnis. **27/28** sudah tanpa panel pending ketika diambil; sampel Dashboard kedua masih memperbarui satu panel sehingga bukan completion penuh. Bank-to-GL dan daftar invoice AR masih dapat melewati satu detik pada kunjungan berikutnya.

Pemeriksaan HTTP 51 halaman: **36/51** body selesai ≤ 1 detik; median 0,664 detik, p95 2,958 detik. Sampel pertama Working Capital Ringkasan **17,906 detik**, belum diperbaiki dalam delivery ini. Alat Dokumen Bank, Data Source dan Roles juga memiliki sampel pertama di atas satu detik. Ditemukan satu 500 Rekening Bank; setelah perbaikan GET biasa **200 / 0,451 detik**, budget header 1000, tanpa error/redirect login. Sampel 500 tetap disimpan pada audit awal untuk provenance.

Pembukaan cold/ringkasan baru masih bisa beberapa detik. Windows PHP development server memproses request web secara serial; polling dan pengguna lain dapat menambah waktu antre. Tidak memasang timeout satu detik yang memotong data atau mengembalikan angka tidak terverifikasi. Pemenuhan target menyeluruh masih memerlukan pengurangan baca pada halaman yang tersisa, proyeksi siap sebelum dibuka, dan verifikasi pada hosting PHP dengan request workers yang memadai. Perubahan hosting seluruh LAN belum dilakukan.

## Pengujian

- `final-budget-tests.xml`: **25 tes / 218 assertion lulus**, termasuk proof read scope, semua modul memiliki budget, telemetry dan periode aktif/manual analysis.
- `final-fixes-tests.xml`: **7 tes / 31 assertion lulus**; enam overlap dengan suite budget, satu regresi CoA shared payload dan GET Rekening Bank.
- `runtime-tests.xml`: **18 tes / 90 assertion lulus**, termasuk detachment socket nyata Windows, supervisor dan guard transaksi/namespace read scope.
- `cache-tests.xml`: **34 lulus, 1 gagal / 282 assertion**. Kegagalan existing `DisplayAvailabilityRetentionTest::test_bank_expiry_preserves_explicit_last_verified_display_but_worker_and_guards_stay_strict` mengharapkan daily.refreshing=true, menerima false. Baseline dengan tiga service preimage yang dimuat terpisah gagal pada assertion sama (`baseline-retention.xml`). Tidak dinyatakan sebagai regresi baru atau suite hijau penuh.
- Pint terfokus, PHP lint seluruh PHP yang diubah, parser PowerShell dan Python compile lulus. Tidak mengubah aset tampilan, dependency atau schema; tidak menjalankan migration/npm build.

Evidence: [direktori pengukuran](../evidence/workspace-one-second/2026-12-22/). Scope perubahan dan operasi runtime ada di [handover](../HANDOVER_LOG.md).

File implementasi: `START_FAROS_APP.ps1`, `config/php-performance/faros-performance.ini`; `faros-app/app/Services/Reconciliation/{MatchingEvidence,DocumentWorkspaceDisplay}.php`; `app/Services/Reporting/DashboardDisplayVersion.php`; `app/Services/{Sap/SapWorkerLauncher,Intake/IntakeWorkerLauncher,Sap/SapAccountDiscovery}.php`; `app/Support/{WindowsDetachedProcess,ViewLoadBudget}.php`; tes `DisplayEvidenceReadTest`, `WindowsDetachedProcessTest` dan satu tambahan pada `SapAccountDiscoveryTest`; dua skrip `scripts/workspace-load-{http,browser}-audit.py`. Path app dan tests yang disingkat berada di `faros-app/`.

## Operasi dan rollback

Worker lama sudah menyelesaikan run AR, tetapi delivery masih membaca logical snapshot berulang. Sesudah memastikan run completed, identitas job dan thread database sendiri, diminta stop kooperatif dan hanya query SELECT tersebut dihentikan. Delivery lama dilepas; tidak mengubah hasil AR/AP atau retry semua job.

Saat restart web, worker lama ternyata mewarisi socket Windows dan listener PID lama tetap ada. Setelah memastikan tidak ada reserved job aktif, supervisor idle dihentikan kooperatif lalu diaktifkan kembali melalui CLI; listener lama hilang. Perbaikan detachment mencegah pengulangan. Server operasional tetap di alamat/port yang sama, dengan router Laravel dan OPcache aktif. Pada penutupan task, server stage loopback 8897 milik audit dihentikan; server 8001 tetap merespons login HTTP 200.

Backup preimage berada di `%TEMP%/faros-one-second-before-c0a6b305355f4f309d1e7da851d44700`. Pulihkan hanya hunk task ini; working tree berisi banyak pekerjaan sebelumnya. Jangan mengembalikan seluruh file, menghapus hasil finansial, atau melakukan rollback database. Server saat delivery memakai PHP built-in `-S` dengan public root dan router Laravel yang sama; startup berikutnya dapat memakai `START_FAROS_APP.ps1` dengan bind/port existing. Hasil AR/AP completed dan matching 51/51 yang dipulihkan pada task sebelumnya tetap dipertahankan.

Pembersihan akhir berkas credential/cookie audit di Temp dan profil Chrome privat ditolak pemeriksaan persetujuan otomatis (`blocked by policy`), termasuk percobaan nonrecursive dengan nama file spesifik. Berkas tidak dimasukkan ke repository/evidence dan tidak dicetak. Tidak mencoba menghapusnya melalui alat lain. Server stage sudah dihentikan secara terpisah; browser audit juga sudah ditutup.
