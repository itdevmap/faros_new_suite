> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS New Suite — Laporan Stabilisasi

10 Desember 2026, WIB. Cakupan aplikasi Laravel `faros-app` dan hasil audit fungsional sebelumnya.

## 01. Executive Summary

Perbaikan mencakup cutoff historis Dashboard, validasi periode CSV, sumber Rencana AR/AP, urutan snapshot bank, scanner Windows, dan antrean email. Setup baru memisahkan akun runtime CRUD dari migrator MySQL. Bukti gabungan untuk 952 kasus mencatat 951 lulus dan satu skip EICAR. Dari 191 kemampuan, 144 terverifikasi WORKING pada cakupannya. Ekspor PDF ditangguhkan sesuai arahan pengguna.

## 02. Repository & Environment Baseline

Basis Git `main` pada `d72d9cdf805c769b8ebcb15568c91a6b531eb039`. Working tree awal mencakup perubahan Upload Manual, Master Data dan Dokumen Kartu Kredit. Audit lama mencatat 191 kemampuan, 944 kasus dan 119 kunjungan browser. PHPUnit stabilisasi menggunakan PHP 8.5.11 x64, Laravel 13.42.0 dan MySQL 8.0.30 pada loopback 3306. Browser dan worker menggunakan schema QA terpisah dari PHPUnit.

## 03. Implementation Scope

Perbaikan dalam FAROS Phase09, dengan data sintetis dan integrasi mock. Dokumen [scope dan rollback](../stabilization/scope.md) menetapkan batas kerja. Tidak ada migration baru dalam perbaikan stabilisasi. Migrasi Bank dan Kartu Kredit yang sudah ada tetap bagian dari baseline working tree.

## 04. Issue Resolution Matrix

| ID | Bukti baseline dan akar masalah | Penanganan |
|---|---|---|
| FA-01 | Akun lama menerima DDL dan memiliki sebagian trigger sebagai definer. | Setup baru memberi CRUD melalui runtime, migrasi memakai koneksi terpisah. Cutover grant deployment lama masih terbuka. |
| FA-02 | Ekspor PDF gagal pada runtime PHP 32-bit dalam audit. | Ditangguhkan oleh pengguna. Dua kasus ekspor PDF dikeluarkan dari run stabilisasi. |
| FA-03 | Fixture kandidat dan GL tidak memasang snapshot yang diwajibkan `SapActivityWindow`. | Fixture menyertakan periode dan namespace. Bukti tanpa snapshot ditolak dengan kode bisnis. |
| FA-04 | Aging native mengikuti tanggal ekstraksi. Fixture memakai tanggal runtime sedangkan jatuh tempo tetap. | Clock sintetis dikunci di WIB. Tes saldo native, saldo strict, dan pemilihan mata uang dievaluasi dengan kontrak snapshot. |
| FA-05 | Cutoff November dibandingkan dengan awal bulan runtime Desember jika filter awal periode kosong. | Periode awal implicit mengikuti bulan cutoff. Cutoff yang salah format atau terbalik tetap ditolak. |
| FA-06 | `diffInDays` menimbulkan `DivisionByZeroError` pada periode CSV ekstrem di PHP x86. | Tetapkan batas dengan tanggal UTC dan interval kalender. Parsing ambigu menghasilkan `PARSER_DATE_AMBIGUOUS`. |
| FA-07 | Asersi menunjuk judul lama, lokasi form sebelumnya atau satu view untuk seluruh mode. | Asersi mengikuti form upload tunggal, view khusus kartu dan weekly, serta izin Master Data. |
| FA-09 | Uji initial bootstrap dijalankan pada schema yang memiliki riwayat assignment. | Initial bootstrap diuji pada QA khusus. Kasus administrator historis nonaktif tetap mengunci bootstrap kedua. |
| FA-10 | Scanner Testing belum tersedia pada audit. Setelah dipasang, ClamAV Windows gagal membuka path berkas yang memakai garis miring. | Path berkas dan database signature memakai separator Windows saat diteruskan ke scanner. Pemindaian, parsing dan approval bank serta parsing kartu diuji memakai worker QA dan signature resmi. |
| FA-11 | Koneksi live SAP/Gmail dan cakupan OCR penerbit memerlukan konfigurasi dan sampel. | Kontrak mock serta fixture OCR yang tersedia digunakan. |
| FA-12 | Lookup sumber `null` menyebabkan ModelNotFoundException pada Rencana AR/AP. | Rekening tanpa mapping mendapat empty state. Sumber yang tak sesuai namespace, nonaktif, atau tidak punya bukti terverifikasi tidak dapat memasok invoice. |
| Antrean Gmail | `GmailFetch` menerbitkan job ke `email`, sedangkan worker intake hanya mendengarkan `intake` dan `parsing`. | Worker intake menambahkan `email` dan health memakai daftar antrean yang sama. |
| Publikasi Bank Matching | Dua snapshot bisa tercatat dengan waktu tangkap sama. Pemilihan sebelumnya bisa mengambil snapshot lama yang kemudian ditolak oleh validasi bukti. | Urutan publikasi membedakan snapshot saat waktu tangkap seri. Dataset berizin tetap dibatasi ke perusahaan, environment dan sumber rekening. |
| Timeout upload kartu | Browser meminta upload dan PHP web menghentikan request setelah 30 detik. Scanner mempunyai batas hingga 90 detik sendiri. | Request upload kartu yang berizin memakai anggaran waktu yang mencakup pemindaian dan ekstraksi. Browser menunggu sesuai jenis file. |

## 05. Security Improvements

Runtime QA memakai `SELECT`, `INSERT`, `UPDATE` dan `DELETE`. Schema PHPUnit dan E2E memiliki akun berbeda. Keduanya menjalankan 35 migrasi dan memiliki 93 trigger melalui definer migrator. DDL ditolak oleh server saat dicoba dengan akun runtime QA. Guard memeriksa pasangan schema dan akun, loopback 3306, koneksi MySQL dan konfigurasi tanpa cache, URL override atau socket override. Bootstrap historis dan immutability diuji pada schema khusus. [Bukti MySQL](../../stabilization/database-qa.json)

## 06. Runtime Improvements

Migrator `scripts/migrate-faros-local.php` mendukung instalasi baru dan kedua schema QA. Setup Windows mengerjakan tahapan provisioning dan migrasi pada koneksi berbeda. Nama database membatasi lokasi disk statement. `route:list` mencatat 123 route dan Blade berhasil dikompilasi pada direktori QA. Frontend memakai aset statis. Pemeriksaan sintaks kedua ES module terkait dijalankan dengan Node dalam mode module. [Panduan runtime](../stabilization/runtime.md)

## 07. Financial Logic Improvements

Pemilihan periode Dashboard memperlakukan cutoff historis tanpa analisis sebagai nilai unknown. Batas kalender CSV berjalan sebelum inferensi tahun transaksi. Pencocokan bank tetap membutuhkan snapshot dan cakupan periode. Aging native memakai waktu ekstraksi dan aging strict tetap berdasarkan cutoff serta bukti settlement.

## 08. Bug Fixes

Kasus regresi mencakup tanggal parsial lintas tahun kabisat, periode terbalik dan terlalu panjang, cutoff terdahulu serta query tanggal yang invalid. Untuk rekening yang sah tanpa mapping, Rencana AR/AP merender “Rekening belum terhubung ke sumber SAP.” Link Master Rekening Bank ditentukan oleh izin pengguna.

## 09. Master Data Stabilization

Master Bank, Rekening Bank dan Kartu Kredit memakai izin yang sudah ada. Verifikasi mencakup pencarian dengan kode/nama, status, filter bank dan perusahaan, paging kartu dan pemetaan GL dengan mock. Setelah pemetaan rekening, ID dan fingerprint rekening tetap menunjuk histori yang sama.

## 10. Dokumen Bank Stabilization

Upload Manual tetap satu panel. CSV, XLSX dan PDF masuk mengikuti validasi format dan private storage. Bank statement dipindai dari karantina sebelum parsing. Kasus hak unduh, checksum, kegagalan scanner, dan approval diperiksa terpisah.

## 11. Dokumen Kartu Kredit Stabilization

Upload kartu memerlukan hasil pemindaian yang bersih sebelum dokumen dibentuk. Parser menulis evidence kartu terpisah dari `bank_transactions`. Tes approval menegakkan maker-checker dan immutability. Worker QA menghasilkan draf kartu melalui pemindaian ClamAV dan job parsing. Pada percobaan Chrome, scanner masih mencapai batas waktu request pemindaian. Aplikasi menolak unggahan dan memberi petunjuk untuk mengunggah kembali setelah scanner siap. C-17 tetap PARTIAL. [Alur worker](../../stabilization/worker-real-scanner.json) · [Alur browser](../../stabilization/browser-documents.json)

## 12. Bank Reconciliation Stabilization

Fixture kandidat menguji batas tanggal tujuh hari, arah, mata uang, nominal, referensi, hubungan dokumen, kapasitas sisa dan proposal kelompok. Kondisi snapshot invalid ditolak sebelum pembentukan kandidat. Kandidat dan alokasi final mengikuti workflow existing.

## 13. AR/AP Stabilization

Clock fixture mengikat ekstraksi di awal November WIB. Hal ini menjaga bucket 0–30 tetap deterministik saat tes dijalankan pada bulan berbeda. Tes default currency memeriksa akun kontrol dari pasangan mata uang yang benar pada sumber sintetis.

## 14. Working Capital Stabilization

Rencana AR/AP membedakan rekening yang belum memiliki sumber, sumber tanpa analisis valid, dan akses tidak sah. Aksi simpan atau ajukan ditahan ketika konfigurasi rekening ditolak oleh pemeriksaan master. Kasus rekening biasa dan sumber yang telah berubah tetap mengikuti namespace account/source dan verifikasi analysis run. Forecast, actual, funding dan approval memakai engine existing.

## 15. SAP/Gmail/OCR Verification

Koneksi live tetap memerlukan sandbox, mailbox berizin, kredensial dan sampel penerbit. `ParserPhase05Test` memakai PDF scan sintetis untuk memeriksa jalur Windows OCR. Kualitas OCR dokumen nyata dinilai terpisah dari hasil fixture.

## 16. Background Processing Verification

`retry_after` database tetap 900 detik dan timeout handler hingga 600 detik. Worker CLI memproses antrean `intake`, `parsing`, `email`, `sap`, `bank_matching`, dan `reconciliation_batches`. Gmail dan SAP memakai mock HTTP. Scheduler mengantrekan email dan restart worker menyelesaikannya. Satu job parsing dengan ID sintetis yang sengaja tidak ada tercatat pada `failed_jobs`. Audit chain valid setelah run. [Worker dan scanner](../../stabilization/worker-real-scanner.json)

## 17. UI/UX Verification

Shell FAROS V3, global source, urutan tujuh tab Dokumen Bank, kontrol unggah dan desain Master Data dipertahankan. Empty state Rencana AR/AP memakai panel yang sama, dan label tab Working Capital tetap di dalam batas tautannya ketika lebar workspace menyempit. [Rencana AR pada 1366 × 768](../../stabilization/screenshots/working-capital-rencana-ar-1366.png)

## 18. Automated Test Results

Run terarah merekam 82 lulus pada PHP x64. Pengujian ulang UI pada Blade final mencatat 16 lulus dan pengujian snapshot lima lulus. Uji kompatibilitas parser CSV dan kontrak periode snapshot pada PHP x86 mencatat 19 lulus. Run ClamAV dan parser mencatat 15 lulus, 96 assertion, dan satu skip EICAR yang ditahan antivirus host. PDF, CSV, dan XLSX input dipindai menggunakan signature resmi. [Uji terarah](../../stabilization/focused-summary.json) · [UI final](../../stabilization/ui-summary.json) · [Snapshot](../../stabilization/snapshot-summary.json) · [Kompatibilitas x86](../../stabilization/compatibility-summary.json) · [Scanner dan parser](../../stabilization/scanner-summary.json)

## 19. Browser Test Results

Bukti Chrome menyimpan status, navigasi aktif, overflow, exception JS dan hasil langkah interaktif. Putaran navigasi dan scope mencakup 120 kunjungan pada 1920 × 1080, 1366 × 768, dan 390 × 844 dengan 118 HTTP 200 dan 2 HTTP 403 yang sesuai izin Report Center. Keduanya mencatat nol exception JS dan nol overflow halaman. Pada pengujian upload terpisah, rekening koran mencapai status bersih dan parsing selesai tanpa penerbitan bank transaction otomatis. Percobaan upload kartu berakhir dengan penolakan timeout yang tertangani. [Regresi Chrome](../../stabilization/browser-regression.json) · [Pembanding scope](../../stabilization/browser-scope.json) · [Uji upload](../../stabilization/browser-documents.json)

## 20. Regression Results

Run luas mencatat 952 kasus dan 9.027 assertion. Hasil mentah adalah 931 lulus, 17 failure, satu error, dan tiga skip opt-in scanner. Failure mencakup pemilihan snapshot ketika waktu tangkap seri dan Blade sementara yang tercache saat kode masih diperbarui. Error MySQL berupa deadlock ketika dua run sempat berjalan bersamaan. Seluruh 18 kasus gagal lulus pada pengujian ulang dengan kode final. Pengujian ulang UI dan opt-in scanner digabung berdasarkan identitas testcase, sehingga hasil akhir tetap 952 kasus unik dengan 10.292 assertion, 951 lulus, dan satu skip EICAR. Ekspor XLSX dan cetak diuji terpisah. Dua kasus ekspor PDF berada di luar run. [Hasil run luas](../../stabilization/regression-summary.json) · [Pengujian ulang kegagalan](../../stabilization/retest-summary.json) · [Hasil per kasus dan run asal](../../stabilization/verified-cases.csv)

## 21. Updated Feature Functionality Matrix

Seluruh 191 ID berasal dari registry audit historis. Perubahan status tercatat bersama bukti terbaru. Baris yang masih PARTIAL, BLOCKED, atau NOT VERIFIED mempertahankan alasan dan bukti baseline jika verifikasi setara belum tersedia. Sebagian skenario tersisa bergantung pada sampel penerbit OCR, integrasi live, volume data, dan interaksi yang lebih luas. [Matriks 191 kemampuan](../../stabilization/feature-matrix.csv) · [Ringkasan status](../../stabilization/feature-summary.json)

## 22. Before vs After Comparison

Denominator registry tetap 191. Rumus coverage memakai numerator WORKING + BROKEN + SIMULATION ONLY serta mengecualikan dua NOT IMPLEMENTED dan satu BACKEND ONLY dari denominator.

| Metrik | Sebelum | Sesudah | Perubahan |
|---|---:|---:|---:|
| Kemampuan | 191 | 191 | 0 |
| WORKING | 129 | 144 | +15 |
| PARTIAL | 37 | 29 | −8 |
| BROKEN | 5 | 1 | −4 |
| BLOCKED | 7 | 4 | −3 |
| NOT VERIFIED | 7 | 7 | 0 |
| SIMULATION ONLY | 3 | 3 | 0 |
| NOT IMPLEMENTED | 2 | 2 | 0 |
| BACKEND ONLY | 1 | 1 | 0 |
| UI ONLY | 0 | 0 | 0 |
| Verified Working Rate | 67,54% | 75,39% | +7,85 poin |
| Verification Coverage | 72,87% | 78,72% | +5,85 poin |
| Kasus otomatis yang dijalankan | 944 | 952 | +8 |
| Lulus | 918 | 951 | +33 |
| Failure | 14 | 0 | −14 |
| Error | 9 | 0 | −9 |
| Skip | 3 | 1 | −2 |
| Assertion | 9.068 | 10.292 | +1.224 |
| Isu kritis pada instalasi lama | 1 | 1 | 0 |

Kolom hasil tes sesudah memakai gabungan per kasus dari run luas, pengujian ulang pada kode akhir, serta opt-in ClamAV. Kolom isu kritis mengikuti kondisi instalasi lama. QA dan setup baru telah membuktikan pemisahan akses yang disyaratkan.

## 23. Remaining Blockers

- Grant instalasi lama masih memerlukan change window dan cutover definer. Pada pemeriksaan baseline, 6 trigger schema lokal dan 93 trigger Testing lama menggunakan akun runtime sebagai definer.
- Uji browser kartu masih tertahan timeout scanner pada host pengujian. Jalur service, pemindaian dan worker teruji secara terpisah.
- Ekspor PDF ditangguhkan. UAT SAP/Gmail live serta cakupan OCR penerbit menunggu sumber pengujian berizin. Antivirus host mencegah pembacaan fixture EICAR. Signature ClamAV dan pembatasan scanner diuji pada file sintetis lain.

## 24. Deployment Requirements

Jalankan migrator terpisah untuk perubahan schema dan jalankan web serta worker dengan kredensial CRUD. Muat ulang worker intake saat deploy agar memproses antrean `email`. Ikuti prosedur khusus untuk akun lama. [Panduan runtime](../stabilization/runtime.md)

## 25. Known Limitations

Cakupan ini memakai data sintetis, tes otomatis, dan interaksi browser pada LAN loopback. Hasil mock hanya mencakup kontrak sintetis. Pengujian paralel multiuser atau daemon jangka panjang memerlukan run tambahan. Peninjauan otomatis menolak peluncuran probe HTTP diagnostik terpisah dengan alasan `blocked by policy`. Verifikasi tetap memakai endpoint FAROS yang ada. Perbedaan durasi scanner antara upload kartu lewat web dan eksekusi service belum diketahui penyebabnya.

## 26. Source Code Changes

Perubahan utama berada pada `CsvAutoMapper`, `ManagementReportController`, `WeeklyWorkspaceController`, `WeeklyInvoiceCatalog`, `BankMatchingAutomation`, `SapActivityWindow`, `IntakeRuntime`, `MalwareScanner`, `ScannerHealth`, `CreditCardDocuments`, Blade terkait, dan registrasi worker intake. Setup dan guide MySQL memakai migrator terpisah. Fixture, pengujian kompatibilitas, dan script bukti ada pada test suite serta folder stabilisasi. Pint lulus untuk file yang diperiksa secara terarah. `CsvAutoMapper` masih memiliki temuan gaya lama yang juga muncul pada pemeriksaan versi baseline.

## 27. AI Context Handoff

Mulai dari audit awal, disposisi issue, dan bukti QA. Gunakan dua schema QA secara terpisah saat mengulang verifikasi. Pertahankan konteks sumber, hak company, identitas bukti, dan versi snapshot. Pemindahan definer instalasi lama memerlukan otorisasi terpisah sebelum perubahan grant aktif.
