> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS New Suite — Audit Fungsional dan Verifikasi End-to-End

Tanggal audit 10 Desember 2026, WIB. Cakupan aplikasi Laravel dalam `faros-app/`.

## 01. Executive Summary

Audit mencakup workspace, tindakan operasional, pemrosesan latar, dan jalur integrasi eksternal. Simulasi lokal, hasil pada data sintetis di MySQL Testing, dan kesiapan integrasi nyata dinilai secara terpisah.

Dari **191 kemampuan** yang dipetakan, **129 berstatus WORKING**, 37 PARTIAL dan 5 BROKEN pada cakupan yang diuji. Verified Working Rate **67,54%** dan Verification Coverage **72,87%**. Keduanya dihitung berdasarkan unit dalam registry audit, bukan kesiapan produksi. Suite penuh menjalankan 944 kasus dan mencatat 918 lulus, 14 failure, 9 error serta 3 skipped.

Prioritas tertinggi adalah hak MySQL runtime lokal yang masih mencakup DDL dan TRIGGER. Tiga jalur yang menunjukkan kegagalan operasional adalah ekspor PDF di PHP 32-bit, Rencana AR/AP ketika rekening belum dipetakan ke SAP, dan penanganan error tanggal CSV untuk periode ekstrem. Beberapa failure lain berupa perbedaan ekspektasi fixture atau asersi UI lama. Browser memeriksa 119 kunjungan halaman, dengan 113 HTTP 200, empat 404 dalam dua putaran pada kasus rekening belum dipetakan, dan dua 403 yang sesuai pembatasan laporan granular. Integrasi live dan kualitas OCR fisik masih terbuka.

## 02. Repository & Environment State

Branch `main`, basis Git `d72d9cdf805c769b8ebcb15568c91a6b531eb039`. Audit menggunakan isi working tree saat pemeriksaan, termasuk pekerjaan Bank Master dan Kartu Kredit yang belum masuk commit. HEAD sendiri belum mewakili fitur tersebut. Fingerprint awal mencakup 670 file aplikasi yang dilacak atau belum dilacak dan tidak diabaikan Git.

Ruang lingkup terdiri dari Dashboard, delapan workspace dalam registry, Report Center dan fitur lintas workspace. Registry memiliki 46 entri tab. AR V2 dan AP V2 menyediakan masing-masing sembilan dan sepuluh tab jika flag aktif. Laravel mendaftarkan 123 route teknis, dengan 33 GET/HEAD, 89 POST dan 1 PUT. Jumlah route aplikasi tanpa vendor adalah 120. Route bukan unit perhitungan fitur. Rujukan `faros-app/config/faros.php:6`, `faros-app/routes/web.php:21`, `faros-app/config/v2.php:3`.

## 03. Audit Methodology

Setiap kemampuan dipetakan dari navigasi serta route menuju middleware, izin, controller, layanan, model atau penyimpanan dan layar hasil. Tes yang memakai mock menyimpulkan perilaku pada kontrak sintetis. Tes dengan queue fake membuktikan dispatch atau handler yang dipanggil tes, sedangkan heartbeat dan proses worker dicatat terpisah. Bukti browser menilai halaman dan interaksi yang benar-benar dijalankan.

Schema Testing diperiksa memakai `TestDatabaseGuard`, pembacaan `SELECT DATABASE()`, versi server, dan `migrate:status`. Akun browser, rekening dan kartu sintetis dibatasi pada Testing, dengan pencabutan sesi dan penonaktifan fixture setelah run. Cakupan kepemilikan file audit ini adalah dokumen dan bukti pendukung di `docs/functional-audit/`. Pemeriksaan pada database aktif dibatasi pada kesiapan yang bisa dibaca. Tidak ada migrasi, seeder, sinkronisasi Gmail/SAP live, atau perubahan bisnis terhadap database aktif.

## 04. Environment Readiness Matrix

| Komponen | Temuan faktual | Dampak terhadap verifikasi |
|---|---|---|
| PHP / Laravel | PHP 8.5.11 dan Laravel 13.42.0. `vendor/autoload.php` memuat kernel. | Runtime Laravel dan Artisan dapat dipakai untuk audit. |
| Composer | Dependency terkunci pada `faros-app/composer.lock`, dependensi runtime terpasang dan suite dapat dibuka. | Versi terpasang dipakai tanpa `composer update`. |
| MySQL Testing | MySQL 8.0.30 di loopback 3306, schema `faros_phase01_testing`. Guard menerima konfigurasi tepat tanpa cache konfigurasi. | Terisolasi dari schema lokal aktif dan sistem luar. |
| Hak akun MySQL runtime | Pembacaan grant schema lokal aktif menemukan SELECT, INSERT, UPDATE dan DELETE serta CREATE, ALTER, DROP, INDEX, REFERENCES dan TRIGGER. | Kontrak least privilege runtime yang dituntut tes tidak terpenuhi. Audit tidak mencoba operasi DDL. |
| Migrasi | Schema Testing berisi 35 migrasi tercatat dan 78 tabel. Kedua migrasi master/kartu 9 Desember berstatus Ran. | Tidak ada eksekusi migrasi dalam audit. |
| Storage privat | Direktori storage privat dapat ditulis dari Testing. | Perilaku file privat dan bukti integritas diperiksa melalui tes. |
| Session dan cache | Keduanya memakai database pada runtime Testing. PHPUnit memakai session/cache array secara default. | Browser dan PHPUnit menguji jalur yang berbeda. |
| Queue | Driver database dan `retry_after=900` pada runtime. PHPUnit lazim memakai sync/fake atau eksekusi handler langsung. | Hasil PHPUnit tidak menggantikan uji worker jangka panjang. |
| Worker intake, SAP, rekonsiliasi | Health melaporkan ketiganya berhenti pada preflight. Flag Testing default mematikan AR/AP V2, matching, Command Center, batch, workbench, async display dan auto approval. Row inventory aktif. | Tidak ada bukti operasi daemon berkelanjutan. Tes dapat memakai flag sendiri. |
| Scheduler | Empat entri terdaftar, yaitu recover stale SAP, intake dan parsing setiap lima menit serta enqueue Gmail per jam. | Listing terverifikasi, eksekusi scheduler daur penuh belum diverifikasi. |
| SAP | Daftar endpoint Testing kosong. Client, registry dan collector tersedia di source. | Perilaku koneksi dan sync diuji dengan mock, konektivitas nyata belum diverifikasi. |
| Gmail | `GmailOAuth::configured()` bernilai false di Testing. | OAuth dan fetch nyata belum diverifikasi. |
| ClamAV | Health melaporkan `INTAKE_SCANNER_NOT_CONFIGURED`. | Scan malware nyata dan operasi upload kartu dengan scanner nyata terblokir. |
| PDF | Ekstraksi PDF teks melalui Smalot, PDF laporan melalui Dompdf. | Fixture PDF digunakan dalam suite. OCR gambar punya jalur terpisah. |
| PDF laporan di runtime saat ini | PHP memakai integer 32-bit. Tes terpisah mengulang kegagalan konversi integer di dalam `Dompdf::render()`. | Ekspor PDF rusak pada konfigurasi yang diuji. XLSX harus dinilai terpisah. |
| OCR | Jalur OCR Windows dan rasterisasi ditemukan di source. | Ketersediaan sistem lengkap dan hasil OCR scan penerbit belum dibuktikan. |
| CSV dan XLSX | Ekstensi ZIP dan BCMath aktif. Parser spreadsheet dan ekspor tersedia di source. | Kasus tabular menggunakan berkas sintetis. |
| HTTP dan browser | Server loopback Testing dan profil Chrome tersendiri dipakai untuk audit. | Hasil per halaman disimpan terpisah dari hasil PHPUnit. |

## 05. Complete Feature Inventory

Bagian 21 adalah registry kanonik audit ini. ID permanen untuk pembacaan laporan dicetak di sana. Satu fitur adalah kemampuan yang punya hasil pengguna atau keluaran yang dapat diuji, misalnya publikasi snapshot terpisah dari daftar histori. Satu kemampuan yang mencakup beberapa field dengan satu validasi dihitung sekali. Bagian 06–19 menjelaskan jalur handler, tabel, izin dan dependensi yang dirujuk oleh baris registry.

## 06. Dashboard Audit

Dashboard preview merender fixture melalui `DashboardPage::fixture`. Label dan nilai ilustratif harus dibaca bersama mode sumber. Dashboard operasional memilih report view atau Bank Command Center berdasarkan mode, feature flag dan izin. Scope sumber, CompanyDB, mata uang, tanggal cutoff dan status bukti membatasi nilai Bank, AR, AP dan WC. Portofolio dokumen memakai snapshot, sementara jalur laporan mengikat parameter dan capture historis. Nilai tak tersedia tetap perlu dibedakan dari saldo seimbang berdasarkan bukti.

Periode, perubahan sumber, Bank Difference, portofolio outstanding, progress, dan Closing Readiness tercakup dalam registry D. Grafik cash flow, kartu weekly, aktivitas terbaru, alert dan refresh dinilai per mode. Bedakan sumber `workspace/premium/dashboard` yang sintetis, `ManagementReportController` yang memakai report evidence, dan `DashboardBankDocumentPortfolio` yang menggabungkan portofolio sumber. Rujukan `faros-app/app/Http/Controllers/WorkspaceController.php:18`, `faros-app/tests/Feature/DashboardOperationalControlsTest.php:25`.

## 07. Dokumen Bank Audit

| Jalur | Mekanisme dan hasil yang diperiksa |
|---|---|
| Email Inbox | Koneksi Gmail memakai izin konfigurasi, token terenkripsi dan consent read-only. Fetch dan deduplikasi attachment, filter pengirim, mapping mailbox ke rekening atau kartu dan jejak asal diperiksa lewat mock. Consent, fetch nyata dan kualitas lampiran penyedia dibatasi oleh konfigurasi. |
| Upload Manual | Custom form V3 satu panel, jenis bank atau kartu, selector aktif dan tautan master setempat. Field lawan dinonaktifkan. Discriminator POST `/intake/documents` mengarahkan intake. Format, batas 10 MB, perusahaan, source revision dan tipe divalidasi. Format bank masuk `statement_imports` dan disimpan privat dalam karantina sampai bukti scan sah. |
| PDF OCR Review | Preview halaman, ekstraksi PDF teks, pemrosesan OCR gambar, progres dan koreksi mengikuti bukti yang sah. Tes PDF teks tidak menyatakan akurasi OCR scan. |
| Spreadsheet Mapping | Jalur auto mapper dan format CSV/XLSX memakai header, tipe kolom, tanggal, debit/kredit dan angka. Validasi saldo/pengulangan menjadi bagian dari bukti per dokumen. Mode preview punya mapping sintetis; template operasional reusable belum dibuktikan. |
| Review & Approval | Koreksi, submit, review, return dan approval menggunakan status dokumen, grant dan policy terikat. Snapshot approved dan transaksi canonical mengandalkan bukti immutable. |
| Riwayat | Daftar import, scanner dan parsing berasal dari record terotorisasi. Poll status memakai JSON, unduh memakai akses dan bukti scan bersih. Tahap pemrosesan, hasil validasi, dan persetujuan punya status berbeda. |

Rujukan `faros-app/app/Http/Controllers/IntakeController.php:26`, `faros-app/app/Services/Intake/StatementIntake.php:102`, `faros-app/app/Services/Parsing/StatementParsing.php:76`.

## 08. Dokumen Kartu Kredit Audit

Urutan registry adalah Email Inbox, Kartu Kredit, Upload Manual, PDF OCR Review, Spreadsheet Mapping, Review & Approval, Riwayat. Dalam Simulasi tab kartu menjadi halaman informasi tanpa data perusahaan. Operasional meminta `credit_card.statement.view` dan grant perusahaan. Upload membutuhkan izin tambahan yang sama scope-nya. Alias tab lama diarahkan ke tampilan yang setara.

Alur operasional menegakkan identitas bank/kartu, versi master, checksum dan otorisasi sebelum bukti bisa dipakai. File mentah berada pada tahap sementara. Bukti hasil ekstraksi yang disaring disimpan terenkripsi, lalu job parsing menulis ke tabel kartu yang terpisah. Pengujian CSV, XLSX, PDF teks dan koreksi memakai format tabular sintetis. Header meliputi periode, saldo sebelumnya, tanggal cetak/jatuh tempo, minimum payment dan subtotal jika tersedia; kualitas semua kombinasi penerbit tetap terbuka. Persetujuan memerlukan pihak independen dan snapshot terpisah.

`bank_transactions` tidak bertambah pada tes approval kartu. Bank Matching membaca tabel bank, sementara AR/AP dan WC memakai domain dan bukti sumber sendiri. Pembuktian dampak seluruh engine lintas modul dan variasi penerbit belum lengkap. Rujukan `faros-app/app/Http/Controllers/CreditCardDocumentController.php:60`, `faros-app/app/Services/Intake/CreditCardDocuments.php:37`, `faros-app/tests/Feature/CreditCardParserFormatsTest.php:22`.

## 09. Master Data Audit

Master Data memiliki satu entri setelah Otorisasi & Audit dan sebelum Gambar Referensi. Bank memisahkan pembaca dari pengelola global. Tambah, edit dan ubah status memakai unique code, lock, stale check pada status serta audit. Kode yang telah dipakai terkunci. Rekening menampilkan nomor tersamar. Edit mendukung pemetaan Master Bank dengan mempertahankan identitas, fingerprint, dan GL existing. Penonaktifan mempertahankan histori. Bank aktif, perusahaan aktif dan sumber operasional menentukan akses form registrasi rekening.

Kartu menyimpan empat digit terakhir serta alias, bukan identitas kartu penuh. Izin perusahaan, kebutuhan sumber dan versi tertaut berlaku untuk perubahan. Data sensitif diperiksa di intake; kolom master dan audit yang diperiksa berisi field mask/status atau metadata audit. Pemeriksaan ini tidak membaca data pelanggan atau menyisir log perusahaan. Rujukan `faros-app/app/Http/Controllers/MasterDataController.php:25`, `faros-app/tests/Feature/MasterDataCreditCardTest.php:122`.

## 10. Rekonsiliasi Bank Audit

`Bank-to-GL` memakai statement approved pada periode yang tercakup, snapshot SAP terikat, mata uang, cutoff dan GL opening evidence. Saldo awal atau penutup yang belum terbukti tetap unknown. Movement masuk/keluar dan selisih bruto diperlihatkan terpisah dari neto. Kandidat matching memakai namespace, tanggal, nominal, reference policy, bukti relasi dan kapasitas tersedia. Draft tidak menghasilkan alokasi final. Finalisasi menulis bukti setelah review/approval dan pemeriksaan versi.

Trigger yang ditemukan mencakup permintaan user ketika sumber perlu analisis, publikasi SAP dan publikasi statement, batch dan callback worker. Upload atau scan bersih sendiri belum menjadi statement approved. Score dan ranking tidak menjamin persetujuan. Transfer, task, runs, rules dan Command Center bergantung konfigurasi dan scope. Registry B menandai refresh/ekspor atau sebagian state yang belum teruji satu per satu. Rujukan `faros-app/app/Services/Reconciliation/SmartBankMatching.php:64`, `faros-app/app/Services/Reconciliation/BankMatchingAutomation.php:86`, `faros-app/tests/Feature/BankGlAnalysisTest.php:18`.

## 11. Rekonsiliasi AR Audit

AR membaca invoice customer, receipt dan credit memo dari snapshot. Portofolio native menampilkan saldo sumber pada waktu ekstraksi; analisis strict memakai bukti histori, approval dan kapasitas per transaksi untuk settlement. Perbedaan ini memengaruhi aging, DP, saldo tersisa dan pembayaran parsial. Bukti yang tidak mencakup transaksi lama tidak boleh dianggap saldo nol. Filter, paging dan detail invoice mengikuti scope aktif. Refresh analisis meneruskan job dengan snapshot yang berizin. Menu preview mendukung skenario sementara di browser; klaim dan settlement operasional tersimpan melalui workflow terotorisasi. Rujukan `faros-app/app/Services/Reconciliation/ArWorkspace.php:10`, `faros-app/app/Services/Reconciliation/ArAnalysis.php:41`.

## 12. Rekonsiliasi AP Audit

AP memakai supplier invoice, pembayaran keluar, purchase credit note dan dokumen DP, dengan signed run dan claim terpisah. Shared evidence engine tidak menyamakan arah, jenis dokumen, saldo native atau review AP dan AR. Pembayaran Holding mengikat akses bilateral dan snapshot bukti. Native outstanding dan histori strict memiliki kelengkapan berbeda, khususnya DP dan internal reconciliation. Rujukan `faros-app/app/Services/Reconciliation/ApWorkspace.php:10`, `faros-app/app/Services/Reconciliation/ApAnalysis.php:41`.

## 13. Working Capital Audit

Ringkasan dan konsolidasi membaca saldo yang disahkan dengan cutoff, memisahkan mata uang dan mencatat cakupan perusahaan tanpa data. Anggaran, rencana AR/AP, actual dan forecast mengikuti basis dan versi yang berbeda. Forecast arus masuk berbobot tidak menjadi saldo aktual. Approval membekukan snapshot. Funding Holding memakai dua sisi dan tidak boleh dihitung ganda saat konsolidasi. Laporan scope menampilkan gap bukti dan memerlukan izin ekspor. Sumber aktif ditentukan Global Source, termasuk pilihan eksplisit semua perusahaan yang diizinkan. Rujukan `faros-app/routes/web.php:50`, `faros-app/tests/Feature/WeeklyWorkspaceTest.php:29`.

## 14. SAP Integration Audit

Pendaftaran source, penyimpanan kredensial, TLS, uji koneksi, sync dan versi snapshot tersedia. Pengujian memakai HTTP mock. Scope mengikat perusahaan, source version, environment dan CompanyDB. Collector mencakup ChartOfAccounts, JournalEntries, Invoices, PurchaseInvoices, IncomingPayments, VendorPayments, CreditNotes, PurchaseCreditNotes, DownPayments dan PurchaseDownPayments sesuai konfigurasi/collector. Internal Reconciliation bergantung metadata/kontrak tambahan, bukan bukti pembacaan live. Test Connection dan login/logout sesi dibedakan dari operasi atas dokumen bisnis yang read-only. Rujukan `faros-app/app/Services/Sap/SapArCollector.php:11`, `faros-app/app/Services/Sap/SapApCollector.php:11`, `faros-app/app/Services/Sap/SapSync.php:81`.

## 15. Authorization & Audit Trail

Login, sesi, status user, konfigurasi role, izin aksi, grant perusahaan, Approval Matrix dan audit chain dicek sebagai batas terpisah. Hidden menu tidak menjadi satu-satunya kontrol. Tes menjalankan POST yang ditolak untuk role tanpa izin, cek namespace dan source revision, self-approval, file privat, user nonaktif, dan recovery sesi terkunci. Pengecualian maker/checker Testing memerlukan permission khusus, lingkungan Testing dan audit. Tidak digunakan pada aktivitas browser audit. Rujukan `faros-app/routes/web.php:22`, `faros-app/app/Http/Middleware/ApplyGlobalSource.php:39`, `faros-app/tests/Feature/SessionRecoveryTest.php:1`.

## 16. Reporting & Supporting Features

Report Center memakai definisi jenis laporan dan proof untuk snapshot, capture dan ekspor. Management Reports menyediakan CSV, Report Center mengekspos XLSX, PDF dan print. Artifak ekspor membawa scope, sanitasi formula/output, dan pemeriksaan hak. Periode, shortcut, modal, notifikasi status serta gambar referensi ditemukan di shell V3. Gambar Referensi adalah desain pendukung. Notifikasi global belum dikonfirmasi sebagai inbox yang menyimpan histori. Rujukan `faros-app/routes/web.php:30`, `faros-app/tests/Feature/ReportExportCrTest.php:11`.

## 17. Background Processing Audit

| Queue | Job dan pemicu | Hasil dan kondisi gagal |
|---|---|---|
| intake | ScanStatement setelah intake bank atau retry | Scan state, checksum dan audit; quarantine bertahan bila blocked, source berubah atau scanner gagal. |
| parsing | ParseStatement setelah scan/permintaan; ParseCreditCardDocument sesudah card scan | Parse run, progres, validasi dan record hasil; status failed bila parser/bukti gagal. |
| email | FetchGmail dari mailbox yang diizinkan atau enqueue jadwal | Mail fetch run, provenance dan duplikat, attachment ambigu dilewati. |
| sap | SyncSapPeriod; PrepareBankGlOpening dari permintaan yang discope | Run dan publikasi signed snapshot atau opening evidence; timeout dan stale dipisahkan. |
| bank_matching | MatchBankAccount dari permintaan/trigger publikasi | Kandidat, run dan hasil; penguncian kapasitas dan versi saat keputusan. |
| reconciliation_batches | ProcessReconciliationBatch, FinalizeBankMatchingRun, ProcessBankAutomationPublication, WarmBankWorkspaceProjection, AnalyzeReceivables dan AnalyzePayables | Batch/run, sidecar analisis, cache proyeksi atau bukti final. Queue, job uniqueness, lease dan retry bergantung handler. |

Worker memiliki command work/stop/health untuk intake, SAP dan rekonsiliasi. Command pendukung meliputi provisioning user, security catalog/install/bootstrap, audit verify, credentials SAP, recovery stale, resume-batch, init current V2 dan precompile UI. Schedule list terverifikasi; worker yang berhenti membatasi verifikasi dispatch sampai hasil melalui daemon kontinu. Riwayat job failed, liveness jangka panjang, scheduler dan restart recovery belum diuji sebagai satu deployment. Rujukan `faros-app/routes/console.php:95`, `faros-app/app/Services/Intake/CreditCardDocuments.php:127`.

## 18. UI/UX Functional Audit

Navigasi shell, active tab, tombol, selector dan layout tidak dinilai hanya dari Blade. Ringkasan Chrome dan cakupan interaksi ada di Bagian 28. Tampilan yang dimuat dengan data kosong membuktikan render dan empty state, dengan cakupan berbeda dari data penuh, pemrosesan form, paging tinggi, atau audit aksesibilitas. Mode yang lewat registry bersama dapat memilih handler berbeda.

## 19. Preview vs Operational Parity

| Area | Preview / Simulasi | Operasional | Beda yang perlu dipertahankan |
|---|---|---|---|
| Dashboard | Kartu, grafik dan aktivitas fixture | Snapshot, agregat dan state bukti | Angka simulasi tidak menjadi hasil rekonsiliasi riil. |
| Dokumen Bank | Inbox/mapping contoh dan upload terkunci | Form, inbox dan workflow dengan grant | Memilih jenis dokumen di preview tidak mengirim file. |
| Kartu Kredit | Tab informasi untuk akun lokal Testing | Data yang diizinkan dan jalur intake/approval | Tab yang hilang bagi role tanpa grant operasional adalah pembatasan akses. |
| Bank/AR/AP | Kandidat atau skenario contoh, sebagian menyimpan state browser | Snapshot, workflow dan audit | Tidak ada konversi dari draft preview ke ledger. |
| Working Capital | Budget proyeksi contoh | Dokumen pendukung, forecast dan approval terotorisasi | Forecast dan bukti aktual dibedakan. |
| Master/Administrasi/SAP | Master Bank global dapat dikelola sesuai izin, master perusahaan terkunci pada Simulasi | CRUD terbatas, konfigurasi dan audit | Izin pengelola terpisah dari izin lihat. |
| V2 | UI preview memakai registry dasar | AR/AP V2 dan fitur Bank tergantung flag | Flag off adalah kondisi konfigurasi, perlu ditelusuri terpisah dari regresi. |

## 20. Automated Test Results

`php vendor/phpunit/phpunit/phpunit --do-not-cache-result --log-junit <temporary-file>` dijalankan seri dengan APP_ENV Testing. Suite mencatat **944 kasus, 9.068 asersi, 918 lulus, 14 failure, 9 error, dan 3 skipped**, sekitar 14 menit. Exit code 2. Ringkasan JUnit dan daftar kasus disanitasi menjadi [automated-summary.json](../../functional-audit/automated-summary.json) dan [automated-cases.csv](../../functional-audit/automated-cases.csv). Log kegagalan mentah berisi HTML dan tidak disalin ke bukti.

| Kelompok hasil tidak lulus | Failure | Error | Skip | Rujukan |
|---|---:|---:|---:|---|
| BankCandidateGraph dan pemakaian GL pada fixture rekonsiliasi | 0 | 7 | 0 | FA-03 |
| Aging native AR/AP dan default mata uang AR | 3 | 0 | 0 | FA-04 |
| Dashboard query cutoff eksplisit | 1 | 0 | 0 | FA-05 |
| Tanggal parsial pada periode CSV terlalu panjang | 1 | 0 | 0 | FA-06 |
| Perbedaan Blade, izin Master Data, salinan lama dan relokasi form | 7 | 0 | 0 | FA-07 |
| Ekspor PDF dan tes rangkaian ekspor/print | 1 | 1 | 0 | FA-02 |
| Runtime MySQL mempunyai DDL | 1 | 0 | 0 | FA-01 |
| Bootstrap fixture pada schema Testing yang sudah memiliki assignment | 0 | 1 | 0 | FA-09 |
| Pemindaian ClamAV nyata | 0 | 0 | 3 | FA-10 |

Pengulangan terpisah mengonfirmasi enam error fixture BankCandidateGraph dan satu error PDF. Pada pengulangan dua kasus Report Export, XLSX lolos 13 asersi dan PDF tetap error.

## 21. Complete Feature Functionality Matrix

Matriks ini memisahkan ketersediaan preview, jalur operasional dan status utama. Hasil per kelas memberi konteks, sedangkan [daftar kasus](../../functional-audit/automated-cases.csv) menunjukkan nama asersi yang benar-benar dijalankan dan hasilnya. Jika kelas memuat kegagalan yang tidak berkaitan dengan baris, status utama memakai kasus yang relevan dan issue terkait dicatat terpisah. Status WORKING pada alur dengan mock merujuk ke kontrak Testing. Istilah UI ONLY dan BACKEND ONLY tidak disamakan dengan bukti operasi live.

#### Dashboard

Handler utama `faros-app/app/Http/Controllers/WorkspaceController.php:16`. Penyimpanan management_reports,sap_snapshots,bank_statements. Izin dan scope reports.view + scope perusahaan. Dependensi signed evidence, sumber dan periode.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| D-01 | Terapkan perusahaan dan sumber global | Global Source; POST /context/source | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/GlobalSourceTest.php:24` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| D-02 | Pilih lingkungan Testing atau Production dan tolak filter asing | Global Source | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/GlobalSourceTest.php:24` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| D-03 | Pilih periode dan tampilkan validasi input | Dashboard operasional | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/DashboardOperationalControlsTest.php:12` (4 lulus) | PHPUnit / MySQL Testing |
| D-04 | Hitung Bank Difference pada scope terpilih | Dashboard monitoring | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/DashboardBankDifferenceTest.php:11` (9 lulus) | PHPUnit / MySQL Testing |
| D-05 | Piutang outstanding dan status bukti asal | Dashboard portofolio | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/DashboardDocumentPortfolioTest.php:13` (9 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-05 |
| D-06 | Utang outstanding dan status bukti asal | Dashboard portofolio | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/DashboardDocumentPortfolioTest.php:13` (9 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-05 |
| D-07 | Projected Cash dan aktual/proyeksi pada Dashboard | Kartu dan grafik Dashboard | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/OperationalDashboardTest.php:12` (5 lulus) | PHPUnit / MySQL Testing · Tersedia per mode, sumber operasional bergantung bukti WC |
| D-08 | Grafik Cash Flow Trend dan arus masuk/keluar | Dashboard | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/CanonicalDashboardTest.php:14` (3 lulus) | PHPUnit / MySQL Testing · Render sintetis, rekonsiliasi grafik lintas periode live belum diuji |
| D-09 | Progress rekonsiliasi Bank berdasarkan bukti | Dashboard monitoring | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/DashboardBankMonitoringTest.php:11` (5 lulus) | PHPUnit / MySQL Testing |
| D-10 | Weekly Budget ringkas dan drill-down | Dashboard → Working Capital | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing · Workflow mingguan diuji, semua CTA Dashboard belum diklik |
| D-11 | Closing Readiness berdasarkan bukti | Dashboard operasional → Closing Readiness | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ManagementReportsPhase10Test.php:29` (19 lulus) | PHPUnit / MySQL Testing |
| D-12 | Alert dan tindakan lanjut | Dashboard alert | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/DashboardBankMonitoringTest.php:11` (5 lulus) | PHPUnit / MySQL Testing · Cakupan browser terbatas |
| D-13 | Recent Activity ilustratif | Dashboard preview | Fixture | — | SIMULATION ONLY | `faros-app/tests/Feature/DashboardV3Test.php:10` (4 lulus) | Fixture Testing · Linimasa contoh |
| D-14 | Refresh serta drill-down periode dan sumber | Toolbar dan tautan dashboard | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/DashboardOperationalControlsTest.php:12` (4 lulus) | PHPUnit / MySQL Testing · Form periode teruji, refresh setiap indikator belum |

#### Dokumen Bank

Handler utama `faros-app/app/Http/Controllers/IntakeController.php:28`. Penyimpanan statement_imports,statement_origins,statement_parse_runs,bank_statements. Izin dan scope bank.statement.view/upload/review/approve. Dependensi storage privat, scanner, parsing queue.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| DB-01 | Tujuh tab dan alias Dokumen Bank per mode | Workspace Dokumen Bank | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| DB-02 | Kelola mailbox dan lingkup OAuth read-only | Email Inbox | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | PHPUnit / MySQL Testing |
| DB-03 | Consent OAuth serta fetch Gmail dengan mailbox nyata | Email Inbox → koneksi | Fixture | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | Preflight Testing · OAuth Testing kosong |
| DB-04 | Fetch dan klasifikasi attachment melalui mock Gmail | Email Inbox → Ambil Lampiran | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | PHPUnit / MySQL Testing |
| DB-05 | Deduplikasi attachment dan provenance Gmail | Email Inbox → detail | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | PHPUnit / MySQL Testing |
| DB-06 | Tampilkan daftar email, identitas lampiran dan riwayat | Email Inbox dan Riwayat | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/FinalPremiumInboxTest.php:12` (4 lulus) | PHPUnit / MySQL Testing · Fixture inbox dan mock, tidak ada mailbox nyata |
| DB-07 | Tukar jenis dokumen dalam satu form dan scope selector | Upload Manual | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/CanonicalStatementTest.php:16` (4 lulus) | PHPUnit / MySQL Testing |
| DB-08 | Intake rekening koran dan checksum privat | Upload Manual → Rekening Koran | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| DB-09 | Terima PDF, CSV dan XLSX yang valid serta tolak tipe/ukuran | File input | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| DB-10 | Seret dan lepas berkas khusus zona drop | Upload Manual | Fixture | — | NOT IMPLEMENTED | `faros-app/tests/Feature/StatementV3Test.php:12` (6 lulus) | Source / CLI · Input file native tersedia, tidak ditemukan handler drag/drop khusus |
| DB-11 | Feedback validasi upload dan penolakan ID lintas scope | Upload Manual → POST /intake/documents | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| DB-12 | Tahan di karantina, scan gagal dan retry aman | Dokumen Bank → Riwayat | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| DB-13 | Jalankan pemindaian ClamAV dan signature sebenarnya | Scan worker | Fixture | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/IntakeScanRuntimeTest.php:31` (6 lulus, 3 hasil lain) | Preflight Testing · Scanner Testing tidak terkonfigurasi · FA-10/FA-11 |
| DB-14 | Unduh privat hanya setelah bukti scan sah | Tautan Unduh | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/IntakeIntegrityPhase08Test.php:15` (2 lulus) | PHPUnit / MySQL Testing |
| DB-15 | Ajukan parsing dan tuntaskan parsing berbasis bukti | PDF OCR Review → parsing | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ParsingHttpPhase05Test.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| DB-16 | Ekstraksi text layer PDF | PDF OCR Review | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ParserPhase05Test.php:15` (7 lulus) | PHPUnit / MySQL Testing |
| DB-17 | OCR Windows atas scan fisik dan kualitas hasil | PDF OCR Review | Fixture | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/ParserPhase05Test.php:15` (7 lulus) | Preflight Testing · Belum ada uji perangkat dan sampel scan yang disetujui · FA-10/FA-11 |
| DB-18 | Preview halaman PDF dan akses file sumber | PDF OCR Review → halaman | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ParsingHttpPhase05Test.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| DB-19 | Deteksi header/kolom serta normalisasi debit, kredit, tanggal | Spreadsheet Mapping | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/CsvAutoMappingTest.php:10` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-06 |
| DB-20 | Pemetaan manual kolom dan penyimpanan hasil | Spreadsheet Mapping | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ParsingHttpPhase05Test.php:25` (6 lulus) | PHPUnit / MySQL Testing · Pemetaan per dokumen dan preview, penggunaan template reusable belum dibuktikan |
| DB-21 | Validasi opening, closing, saldo dan baris duplikat | Review & Approval | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/StatementWorkflowPhase05Test.php:36` (14 lulus) | PHPUnit / MySQL Testing |
| DB-22 | Koreksi, submit, review, return dan approve | Review & Approval | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/StatementWorkflowPhase05Test.php:36` (14 lulus) | PHPUnit / MySQL Testing |
| DB-23 | Pemisahan maker/checker dan snapshot immutable | Review & Approval | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/StatementWorkflowPhase05Test.php:36` (14 lulus) | PHPUnit / MySQL Testing |
| DB-24 | Status scan/parsing dan progres submit | Riwayat dan detail | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ParseProgressAutoSubmitTest.php:33` (10 lulus) | PHPUnit / MySQL Testing |
| DB-25 | Riwayat dan filter account, status, sumber | Riwayat | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| DB-26 | Pencarian dan paging Riwayat dengan volume representatif | Riwayat | Fixture | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing · Kinerja belum terukur |
| DB-27 | Tolak tanggal CSV ambigu dengan kode validasi yang stabil | Spreadsheet Mapping | Fixture | Gagal pada kasus diuji | BROKEN | `faros-app/tests/Feature/CsvAutoMappingTest.php:10` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-06 |

#### Dokumen Kartu Kredit

Handler utama `faros-app/app/Http/Controllers/CreditCardDocumentController.php:24`. Penyimpanan credit_card_statements,credit_card_transactions,credit_card_parse_runs,approved_credit_card_snapshots. Izin dan scope credit_card.statement.view/upload/review/approve + grant perusahaan. Dependensi FileValidator, MalwareScanner, CreditCardParser.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| C-01 | Tab dan daftar kartu sesuai izin, alias jalan | Dokumen Bank → Kartu Kredit | Tab info | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-02 | Pilih kartu aktif dan arahkan upload ke jalur kartu | Upload Manual → Kartu Kredit | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-03 | Identifikasi bank/kartu, toleransi format dan isolasi | Intake kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-04 | Deduplikasi file dan tolak konflik antar kartu | Intake kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-05 | Tolak pola data kartu sensitif dan scan gagal | Intake kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-06 | Gmail routing ke kartu eksplisit dan kandidat ambigu | Mailbox kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | PHPUnit / MySQL Testing |
| C-07 | Ekstraksi tabular CSV untuk periode, saldo dan detail | Parsing kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-08 | Ekstraksi XLSX dan PDF teks sesuai template | Parsing kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/CreditCardParserFormatsTest.php:11` (1 lulus) | PHPUnit / MySQL Testing |
| C-09 | OCR kartu dari scan serta format khusus penerbit | Parsing kartu | Info saja | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/CreditCardParserFormatsTest.php:11` (1 lulus) | Preflight Testing · Tidak ada sampel penerbit atau OCR nyata · FA-10/FA-11 |
| C-10 | Validasi saldo pembuka, tagihan, pembayaran dan pembelian | Detail kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-11 | Header lengkap, refund, bunga, biaya dan minimum payment | Detail kartu | Info saja | Terbatas | PARTIAL | `faros-app/tests/Feature/CreditCardParserFormatsTest.php:11` (1 lulus) | PHPUnit / MySQL Testing · Fixture terpilih, variasi penerbit dan semua jenis baris belum diverifikasi |
| C-12 | Koreksi tipe transaksi dan ajukan ulang | Detail kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-13 | Review/approval independen dan snapshot immutable | Detail kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-14 | Ledger kartu terpisah dari bank_transactions | Approval kartu | Info saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| C-15 | Rekonsiliasi dampak kartu terhadap seluruh engine Bank, AR/AP dan WC | Lintas modul | Info saja | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing · Tes langsung membuktikan tabel bank tidak berubah, efek lintas engine belum diukur |
| C-16 | Cari, filter, paging dan detail histori kartu | Daftar/detail kartu | Info saja | Terbatas | PARTIAL | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing · Detail dan empty state teruji, paging/filter populasi besar belum |
| C-17 | Unggah kartu end-to-end dengan ClamAV dan worker nyata | Upload Manual → detail kartu | Info saja | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/IntakeScanRuntimeTest.php:31` (6 lulus, 3 hasil lain) | Preflight Testing · Scanner serta worker tidak tersedia pada Testing · FA-10/FA-11 |

#### Master Data

Handler utama `faros-app/app/Http/Controllers/MasterDataController.php:22`. Penyimpanan banks,bank_accounts,credit_card_accounts. Izin dan scope master_bank.view/manage, admin.companies, credit_card.master.view/manage. Dependensi grant dan data sumber aktif, SAP untuk GL.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| M-01 | Satu entri sidebar dan tiga tab | Master Data | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-02 | Daftar, tambah dan edit bank serta kode unik | Bank | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-03 | Aktifkan/nonaktifkan bank dan jaga referensi | Bank → Aksi | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-04 | Pencarian kode/nama dan filter status bank | Bank → Cari / Status | Bank saja | Terbatas | PARTIAL | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing · Query nama merender daftar sintetis. Variasi status dan kode belum diuji. |
| M-05 | Daftar rekening tersamarkan sesuai scope | Rekening Bank | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-06 | Daftarkan rekening dan simpan identitas terenkripsi | Rekening Bank → Tambah Rekening | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| M-07 | Pemetaan Master Bank dan penjagaan fingerprint lama | Rekening Bank → Edit Rekening | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-08 | Aktifkan/nonaktifkan rekening dengan status lama | Rekening Bank → Aksi | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/BankAccountStatusTest.php:15` (6 lulus) | PHPUnit / MySQL Testing |
| M-09 | Validasi GL berdasarkan sumber, perusahaan dan mata uang | Rekening Bank → SAP GL | Bank saja | Terbatas | PARTIAL | `faros-app/tests/Feature/SapBankGlTest.php:27` (9 lulus, 2 hasil lain) | PHPUnit / MySQL Testing · FA-03 dan FA-07 |
| M-10 | Gunakan rekening di Upload Manual sesuai scope | Upload Manual | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/CanonicalStatementTest.php:16` (4 lulus) | PHPUnit / MySQL Testing |
| M-11 | Kompatibilitas rekening existing dan Bank Matching | Rekening Bank/Bank | Bank saja | Terbatas | PARTIAL | `faros-app/tests/Feature/BankAccountStatusTest.php:15` (6 lulus) | PHPUnit / MySQL Testing · Tes identifier sintetis, data historis aktif tidak diverifikasi |
| M-12 | Daftar, tambah dan pembaruan master kartu serta masking | Kartu Kredit | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| M-13 | Status, pencarian dan filter master kartu | Master Kartu Kredit | Bank saja | Terbatas | PARTIAL | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing · Semua kombinasi filter belum dijalankan |
| M-14 | Pemetaan SAP/GL opsional master kartu | Form master kartu | Bank saja | Terbatas | PARTIAL | `faros-app/tests/Feature/SapBankGlTest.php:27` (9 lulus, 2 hasil lain) | PHPUnit / MySQL Testing · Kontrak verifier umum diuji, kombinasi kartu dan SAP nyata belum |
| M-15 | Tolak perubahan master tanpa izin | Master Data POST | Bank saja | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |

#### Rekonsiliasi Bank

Handler utama `faros-app/app/Http/Controllers/BankReconciliationController.php:23`. Penyimpanan bank_accounts,bank_transactions,bank_matching_runs,reconciliation_cases,bank_allocation_reservations. Izin dan scope bank.match.view/create/submit/review/approve. Dependensi snapshot SAP, bukti statement, feature flags.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| B-01 | Pilih rekening, periode, cutoff dan sumber dalam workspace | Bank-to-GL | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankGlAnalysisTest.php:12` (12 lulus) | PHPUnit / MySQL Testing |
| B-02 | Buktikan saldo pembuka dan penutup GL tanpa menebak nol | Bank-to-GL → opening evidence | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankGlOpeningEvidenceTest.php:12` (12 lulus) | PHPUnit / MySQL Testing |
| B-03 | Hitung bank movement, GL movement dan selisih bruto | Bank-to-GL → Ringkasan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankGlAnalysisTest.php:12` (12 lulus) | PHPUnit / MySQL Testing |
| B-04 | Coverage historis dan transaksi hilang serta status nullable | Bank-to-GL → coverage | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankBalanceOverviewTest.php:12` (5 lulus) | PHPUnit / MySQL Testing |
| B-05 | Paging transaksi dan penjelasan offset dengan bukti GL | Bank-to-GL → detail | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankGlAnalysisTest.php:12` (12 lulus) | PHPUnit / MySQL Testing |
| B-06 | Aksi refresh dan ekspor khusus Bank-to-GL | Bank-to-GL / Laporan | Fixture | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/tests/Feature/BankGlAnalysisTest.php:12` (12 lulus) | PHPUnit / MySQL Testing · Ekspor report umum dinilai terpisah |
| B-07 | Trigger matching pada publikasi sumber dan permintaan pengguna | Matching → analisis | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankWorkbenchAutomationTest.php:15` (19 lulus) | PHPUnit / MySQL Testing |
| B-08 | Pembuatan kandidat exact, nominal, tanggal dan referensi | Matching | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/SmartBankMatchingV2Test.php:19` (26 lulus) | PHPUnit / MySQL Testing · FA-03 |
| B-09 | Ranking confidence, relasi dan waiver referensi | Matching → alasan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankReferenceExceptionTest.php:15` (13 lulus) | PHPUnit / MySQL Testing |
| B-10 | Satu lawan satu dan proposal grup dengan sisa kapasitas | Matching → kandidat | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/SmartBankMatchingV2Test.php:19` (26 lulus) | PHPUnit / MySQL Testing |
| B-11 | Alokasi parsial/manual dengan beberapa baris | Matching → alokasi | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankMultipleAllocationTest.php:14` (6 lulus) | PHPUnit / MySQL Testing |
| B-12 | Reservasi, bentrok, stale, dan pencegahan alokasi ganda | Matching → simpan/konfirmasi | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankMultipleAllocationTest.php:14` (6 lulus) | PHPUnit / MySQL Testing |
| B-13 | Unmatch, rematch dan penolakan kandidat per state | Matching → aksi | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ManualBankCandidateReviewV2Test.php:20` (8 lulus) | PHPUnit / MySQL Testing · Seluruh kombinasi histori/current belum diuji satu per satu |
| B-14 | Submit, review, approve dan snapshot final | Review matching | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankHttpPhase06Test.php:11` (4 lulus) | PHPUnit / MySQL Testing |
| B-15 | Transfer antarrekening cocok dengan bukti timbal balik | Transfer | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankTransferPhase06Test.php:23` (3 lulus) | PHPUnit / MySQL Testing |
| B-16 | Selisih dan isu serta histori persetujuan | Selisih & Issue | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankApprovalAuditPagingTest.php:11` (1 lulus) | PHPUnit / MySQL Testing |
| B-17 | Command Center serta rule, run dan status | Command Center | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/SmartBankMatchingV2Test.php:19` (26 lulus) | PHPUnit / MySQL Testing · Flag default Testing nonaktif, kasus tes mengaktifkannya |
| B-18 | Batch processing, resume dan kontrol scope | Batch | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ReconciliationBatchV2Test.php:10` (8 lulus) | PHPUnit / MySQL Testing |
| B-19 | Task rekonsiliasi, SLA dan eskalasi | Command Center | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ReconciliationBatchV2Test.php:10` (8 lulus) | PHPUnit / MySQL Testing · Laporan dan state sebagian diuji |
| B-20 | Proyeksi async dan warm-up workspace | Matching → progress | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankAsyncDisplayTest.php:14` (4 lulus) | PHPUnit / MySQL Testing |
| B-21 | Pemilihan periode default mengikuti statement yang tercakup | Matching → periode | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/BankMatchingPeriodDefaultTest.php:9` (5 lulus) | PHPUnit / MySQL Testing |

#### Rekonsiliasi AR

Handler utama `faros-app/app/Http/Controllers/ArWorkspaceController.php:13`. Penyimpanan sap_snapshot_rows,ar_analysis_runs,ar_document_results,ar_allocation_claims,ar_settlements. Izin dan scope ar.view/reconcile/submit/review/approve. Dependensi native portfolio, signed snapshot, flag AR V2.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| A-01 | Invoice dan detail customer, referensi serta daftar pembayaran | AR → Invoice dan Incoming Payment | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArWorkspaceV2Test.php:10` (29 lulus) | PHPUnit / MySQL Testing |
| A-02 | Credit Memo dan Down Payment dengan bukti terbatas | Credit Memo dan analisis strict | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArSourceCoverageTest.php:13` (14 lulus) | PHPUnit / MySQL Testing |
| A-03 | Outstanding native dan aging dengan nullable balance | Outstanding AR, AR Aging | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ArPortfolioWorkspaceTest.php:10` (3 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-04 |
| A-04 | Alokasi pembayaran parsial dan skenario settlement strict | Alokasi dan Matching Workspace | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArPhase07Test.php:19` (18 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| A-05 | Rekomendasi, exception dan review calon pembayaran | Matching dan Exception | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArWorkspaceV2Test.php:10` (29 lulus) | PHPUnit / MySQL Testing |
| A-06 | Coverage dan refresh analisis berdasarkan source | Dashboard AR / refresh | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArSourceAutomationTest.php:11` (16 lulus) | PHPUnit / MySQL Testing |
| A-07 | Filter, paging dan drill-down invoice | Daftar Invoice | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArPortfolioWorkspaceTest.php:10` (3 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| A-08 | Submit/review/approval settlement | Approval AR | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ArHttpPhase07Test.php:12` (4 lulus) | PHPUnit / MySQL Testing |
| A-09 | AR-to-GL dan proyeksi jadwal penerimaan | Aging & AR-to-GL | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ArReceiptPlanningTest.php:17` (16 lulus) | PHPUnit / MySQL Testing · Bukti per dokumen, bukan sertifikasi ledger penuh |
| A-10 | Laporan AR dan ekspor terotorisasi | Laporan AR / Report Center | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ReportCenterEvidenceCrTest.php:29` (7 lulus) | PHPUnit / MySQL Testing · Capture lintas paket diuji, ekspor UI AR belum semua |
| A-11 | Pilih mata uang IDR dan kontrol default pada fixture AR lintas mata uang | AR operasional → Ringkasan | Fixture | Gagal pada kasus diuji | BROKEN | `faros-app/tests/Feature/ArPhase07Test.php:19` (18 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-04 |

#### Rekonsiliasi AP

Handler utama `faros-app/app/Http/Controllers/ApWorkspaceController.php:13`. Penyimpanan sap_snapshot_rows,ap_analysis_runs,ap_document_results,ap_allocation_claims,ap_settlements. Izin dan scope ap.view/reconcile/submit/review/approve. Dependensi native portfolio, signed snapshot, flag AP V2.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| AP-01 | Purchase Invoice dan detail vendor, referensi, Outgoing Payment | Daftar Invoice / Outgoing Payments | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApWorkspaceV2Test.php:10` (29 lulus) | PHPUnit / MySQL Testing |
| AP-02 | Credit Memo dan Down Payment dengan coverage | Tagihan dan analisis strict | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApSourceCoverageTest.php:13` (14 lulus) | PHPUnit / MySQL Testing |
| AP-03 | Outstanding native, aging dan due date | Outstanding AP dan AP Aging | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ApPortfolioWorkspaceTest.php:10` (5 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-04 |
| AP-04 | Pembayaran parsial dan alokasi supplier | Alokasi dan Matching Workspace | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApPhase08Test.php:16` (9 lulus) | PHPUnit / MySQL Testing |
| AP-05 | Rekomendasi, exception dan penanganan review | Matching dan Exception | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApWorkspaceV2Test.php:10` (29 lulus) | PHPUnit / MySQL Testing |
| AP-06 | Coverage dan refresh analisis AP | Dashboard AP / refresh | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApSourceAutomationTest.php:11` (16 lulus) | PHPUnit / MySQL Testing |
| AP-07 | Filter, paging dan detail tagihan | Daftar Invoice | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApPortfolioWorkspaceTest.php:10` (5 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| AP-08 | Submit, review dan approval settlement AP | Approval AP | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/ApHttpPhase08Test.php:12` (4 lulus) | PHPUnit / MySQL Testing |
| AP-09 | Atur pembayaran Holding dengan isolasi perusahaan | Pembayaran Holding | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/HoldingHttpPhase08Test.php:16` (5 lulus) | PHPUnit / MySQL Testing |
| AP-10 | AP-to-GL dan saldo historis | Aging & AP-to-GL | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ApSourceCoverageTest.php:13` (14 lulus) | PHPUnit / MySQL Testing · Bukti per dokumen, ledger historis tidak lengkap |
| AP-11 | Laporan AP dan ekspor terotorisasi | Laporan AP / Report Center | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/ReportCenterEvidenceCrTest.php:29` (7 lulus) | PHPUnit / MySQL Testing · Perlu cakupan browser ekspor AP |

#### Working Capital

Handler utama `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php:13`. Penyimpanan cash_workflows,cash_snapshots,cash_reports,bank_statements. Izin dan scope working_capital.view/plan/submit/review/approve/export. Dependensi approved statements, plans dan bukti sumber.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| WC-01 | Ringkasan dan konsolidasi kas per perusahaan dan mata uang | Ringkasan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/CashConsolidationTest.php:14` (22 lulus) | PHPUnit / MySQL Testing |
| WC-02 | Saldo cut-off dan kelengkapan bukti | Saldo Cut-off | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-03 | Buat, edit, hapus baris dan revisi Budget Mingguan | Budget Mingguan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-04 | Realisasi aktual dan batas penggunaan transaksi bukti | Actual dan Budget vs Actual | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-05 | Budget vs Actual dan variance hanya dari basis yang sah | Budget vs Actual | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-06 | Pilih invoice dan rencana AR dengan kapasitas | Rencana AR | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing · FA-12 untuk rekening belum dipetakan |
| WC-07 | Pilih invoice dan rencana AP dengan kapasitas | Rencana AP | Fixture | Terbatas | PARTIAL | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing · FA-12 untuk rekening belum dipetakan |
| WC-08 | Forecast nominal/berbobot dan skenario arus kas | Forecast | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-09 | Funding Holding dua leg dan saldo konsolidasi netral | Funding Holding | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WorkingCapitalFundingPhase09Test.php:24` (9 lulus) | PHPUnit / MySQL Testing |
| WC-10 | Realisasi Funding/Holding melalui bukti transfer berpasangan | Funding Holding → Realisasi | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-11 | Review, approve, komentar, revisi dan pembekuan baseline | Workspace mingguan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-12 | Laporan WC, cetak dan ekspor scope | Laporan | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WeeklyWorkspaceTest.php:13` (23 lulus) | PHPUnit / MySQL Testing |
| WC-13 | Cegah duplikasi alokasi, data lintas perusahaan dan nilai tanpa bukti | Validasi workflow | Fixture | Tersedia | WORKING | `faros-app/tests/Feature/WorkingCapitalIntegrityPhase09Test.php:21` (6 lulus) | PHPUnit / MySQL Testing |
| WC-14 | Buka Rencana AR/AP saat rekening aktif belum dipetakan ke SAP | Tab Rencana AR / Rencana AP | Fixture terpisah | Gagal pada kasus diuji | BROKEN | [Follow-up Chrome](../../functional-audit/browser-followup.json) | Chrome Testing · FA-12 |

#### Koneksi SAP & Sync

Handler utama `faros-app/app/Http/Controllers/SapController.php:18`. Penyimpanan sap_data_sources,sap_sync_runs,sap_snapshots,sap_snapshot_rows,sap_metadata_contracts. Izin dan scope sap.connection.manage/sap.sync.execute/sap.view. Dependensi allowlist, TLS, worker sap, Service Layer read-only.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| SAP-01 | Daftar, buat dan ubah status source SAP per perusahaan/env | Data Source | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-02 | Simpan credential terenkripsi dengan masking dan input server | Data Source → kredensial | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapFrontendCredentialsTest.php:21` (11 lulus) | PHPUnit / MySQL Testing |
| SAP-03 | Atur TLS, verifikasi allowlist dan larangan insecure production | Test Koneksi | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapTlsTestingTest.php:24` (5 lulus) | PHPUnit / MySQL Testing |
| SAP-04 | Uji koneksi dan normalisasi error lewat mock Service Layer | Test Koneksi | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-05 | Konektivitas SAP nyata dan bukti tiap objek live | Test Koneksi live | Izin konfigurasi | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing · Tidak dijalankan sesuai batas audit · FA-11 |
| SAP-06 | Request dan pemrosesan sync periode dengan mock | Sync Periode | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-07 | Histori, pergantian versi source dan error sync | Riwayat | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-08 | Snapshot, verifikasi hash dan namespace | Sync/analisis | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-09 | COA dan Journal Entries dengan pagination mock | Collector | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-10 | Invoice AR/AP dan pembayaran masuk/keluar mock | Collector | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapAdditionalEvidenceV2Test.php:15` (3 lulus) | PHPUnit / MySQL Testing |
| SAP-11 | Credit Memo, Down Payment, Internal Reconciliation dan objek tambahan | Collector dan coverage | Izin konfigurasi | Terbatas | PARTIAL | `faros-app/tests/Feature/SapAdditionalEvidenceV2Test.php:15` (3 lulus) | PHPUnit / MySQL Testing · Kontrak tambahan dijaga, cakupan sumber berbeda, live belum dievaluasi |
| SAP-12 | Read-only business calls dan penolakan source asing | Service Layer client | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| SAP-13 | Jalankan sync end-to-end pada worker dan provider nyata | Sync worker | Izin konfigurasi | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | Preflight Testing · Tidak ada konfigurasi SAP Testing serta worker tidak berjalan · FA-11 |

#### Otorisasi & Audit

Handler utama `faros-app/app/Http/Controllers/AdministrationController.php:21`. Penyimpanan users,roles,permissions,user_company_access,approval_workflows,audit_events,sessions. Izin dan scope admin.users/roles/companies/access/audit dan hak workflow. Dependensi session, audit, grant perusahaan.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| AU-01 | Login, logout, throttling dan CSRF | Login/logout | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/AuthenticationTest.php:13` (11 lulus) | PHPUnit / MySQL Testing |
| AU-02 | Akun nonaktif, password hash dan rotasi sesi login | Login | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/AuthenticationTest.php:13` (11 lulus) | PHPUnit / MySQL Testing |
| AU-03 | Provisioning akun CLI dan pengelolaan pengguna | Pengguna / faros:user:create | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/ProvisionAccountTest.php:9` (4 lulus) | PHPUnit / MySQL Testing · Provisioning CLI lulus. Bootstrap pada schema Testing berhistori berbeda · FA-09 |
| AU-04 | Role dan permission catalog, role custom dan perubahan status | Roles | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/AdministrationPhase02Test.php:17` (7 lulus) | PHPUnit / MySQL Testing |
| AU-05 | Menu Permissions dan hak Action Permissions | Administrasi | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/AdministrationPhase02Test.php:17` (7 lulus) | PHPUnit / MySQL Testing |
| AU-06 | Company Access, grant majemuk dan penolakan perluasan sendiri | Company Access | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/MultiCompanyAccessTest.php:11` (9 lulus) | PHPUnit / MySQL Testing |
| AU-07 | Approval Matrix, scope maker/checker dan binding policy | Approval Matrix | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/ApprovalPolicyCrTest.php:16` (6 lulus) | PHPUnit / MySQL Testing |
| AU-08 | Audit trail dan verifikasi rantai serta head | Audit Trail | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SecurityPhase02Test.php:24` (13 lulus, 2 hasil lain) | PHPUnit / MySQL Testing |
| AU-09 | Isolasi akses langsung antarsumber/perusahaan | Global Source / route terlindung | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/GlobalSourceTest.php:24` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| AU-10 | Sesi invalid dan recovery lock dengan retry terbatas | Recovery 423 | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/SessionRecoveryTest.php:16` (8 lulus) | PHPUnit / MySQL Testing |
| AU-11 | Pengujian peran tanpa approval dan penolakan self approve | Review/Approval | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/StatementWorkflowPhase05Test.php:36` (14 lulus) | PHPUnit / MySQL Testing |
| AU-12 | Pengecualian satu aktor khusus Testing dan audit penggunaan | Approval Matrix/role | Izin konfigurasi | Tersedia | WORKING | `faros-app/tests/Feature/TestingSingleActorTest.php:32` (9 lulus) | PHPUnit / MySQL Testing |
| AU-13 | Jalankan aplikasi dengan grant MySQL runtime terbatas CRUD | Laravel / konfigurasi database | Izin konfigurasi | Gagal pada kasus diuji | BROKEN | `faros-app/tests/Feature/SecurityPhase02Test.php:24` (13 lulus, 2 hasil lain) | MySQL lokal + Testing · FA-01 |

#### Laporan & Pendukung

Handler utama `faros-app/app/Http/Controllers/ReportCenterController.php:21`. Penyimpanan management_reports,cash_reports,cash_snapshots,audit_events. Izin dan scope reports.view/capture/export + granular kind grant. Dependensi snapshot dan PDF renderer.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| R-01 | Report Center, katalog laporan dan permission per jenis | Report Center | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ReportCenterRbacTest.php:25` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| R-02 | Capture laporan manajemen dan bukti historis immutable | Management Reports | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ManagementReportsPhase10Test.php:29` (19 lulus) | PHPUnit / MySQL Testing |
| R-03 | Laporan Bank, AR/AP serta WC dari signed evidence | Report Center → per jenis | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ReportCenterEvidenceCrTest.php:29` (7 lulus) | PHPUnit / MySQL Testing |
| R-04 | CSV ekspor management report dengan izin | Ekspor CSV | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ManagementReportsPhase10Test.php:29` (19 lulus) | PHPUnit / MySQL Testing |
| R-05 | XLSX bertipe angka dan formula-safe | Ekspor Excel | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ReportExportCrTest.php:9` (1 lulus, 1 hasil lain) | PHPUnit / MySQL Testing |
| R-06 | PDF tereskape dan hash sumber laporan | Ekspor PDF | Diizinkan per laporan | Gagal pada kasus diuji | BROKEN | `faros-app/tests/Feature/ReportExportCrTest.php:9` (1 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-02 |
| R-07 | Print laporan yang discope | Print | Diizinkan per laporan | Terbatas | PARTIAL | `faros-app/tests/Feature/ReportCenterRbacTest.php:25` (11 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · FA-02 |
| R-08 | Pencarian menu dan shortcut toolbar | Cari menu / footer | Diizinkan per laporan | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/tests/Feature/UiReverificationTest.php:16` (3 lulus, 1 hasil lain) | PHPUnit / MySQL Testing · Interaksi setiap pantulan toolbar belum diverifikasi |
| R-09 | Notifikasi dan alert | Top bar, status dan alert | Diizinkan per laporan | Terbatas | PARTIAL | `faros-app/tests/Feature/OperationalDashboardTest.php:12` (5 lulus) | PHPUnit / MySQL Testing · Feedback lokal tersedia, persistensi notifikasi belum ditemukan |
| R-10 | Gambar Referensi dan overlay contoh | Gambar Referensi | Diizinkan per laporan | — | SIMULATION ONLY | `faros-app/tests/Feature/PremiumUiTest.php:12` (7 lulus) | Fixture Testing · Aset referensi desain |
| R-11 | Modal dan drawer kerja | Dialog operasional | Diizinkan per laporan | Terbatas | PARTIAL | `faros-app/tests/Feature/AdministrationPhase02Test.php:17` (7 lulus) | PHPUnit / MySQL Testing · Sebagian form diuji melalui request, modal per halaman belum |
| R-12 | Halaman error dan recovery request | 403/404/419/423/500 | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/SessionRecoveryTest.php:16` (8 lulus) | PHPUnit / MySQL Testing |
| R-13 | Import inventory V2 dengan pagination dan sumber | Riwayat / Inventory | Diizinkan per laporan | Tersedia | WORKING | `faros-app/tests/Feature/ImportInventoryV2Test.php:18` (6 lulus) | PHPUnit / MySQL Testing |

#### Pemrosesan Latar

Handler utama `faros-app/app/Jobs/ScanStatement.php:10`. Penyimpanan jobs,failed_jobs,statement_parse_runs,sap_sync_runs,mail_fetch_runs. Izin dan scope aksi pemicu memerlukan izin modul, worker CLI. Dependensi driver database, queue routing, heartbeat.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| BG-01 | Dispatch dan handler ScanStatement dengan mock | intake queue | — | Tersedia | WORKING | `faros-app/tests/Feature/IntakePhase04Test.php:27` (13 lulus) | PHPUnit / MySQL Testing |
| BG-02 | Dispatch ParseStatement dan pembaruan status | parsing queue | — | Tersedia | WORKING | `faros-app/tests/Feature/ParsingHttpPhase05Test.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| BG-03 | Dispatch/handler ParseCreditCardDocument | parsing queue | — | Tersedia | WORKING | `faros-app/tests/Feature/MasterDataCreditCardTest.php:25` (6 lulus) | PHPUnit / MySQL Testing |
| BG-04 | Dispatch/handler FetchGmail dengan mock | email queue | — | Tersedia | WORKING | `faros-app/tests/Feature/GmailPhase04Test.php:30` (12 lulus) | PHPUnit / MySQL Testing |
| BG-05 | Dispatch/handler SyncSapPeriod dengan mock | sap queue | — | Tersedia | WORKING | `faros-app/tests/Feature/SapPhase03Test.php:29` (16 lulus) | PHPUnit / MySQL Testing |
| BG-06 | Dispatch PrepareBankGlOpening dan verifikasi bukti | sap queue | — | Tersedia | WORKING | `faros-app/tests/Feature/BankGlOpeningEvidenceTest.php:12` (12 lulus) | PHPUnit / MySQL Testing |
| BG-07 | MatchBankAccount dan FinalizeBankMatchingRun | bank_matching/reconciliation_batches | — | Tersedia | WORKING | `faros-app/tests/Feature/BankWorkbenchAutomationTest.php:15` (19 lulus) | PHPUnit / MySQL Testing |
| BG-08 | ProcessBankAutomationPublication dan WarmBankWorkspaceProjection | reconciliation_batches | — | Tersedia | WORKING | `faros-app/tests/Feature/BankAsyncDisplayTest.php:14` (4 lulus) | PHPUnit / MySQL Testing |
| BG-09 | ProcessReconciliationBatch dan progress | reconciliation_batches | — | Tersedia | WORKING | `faros-app/tests/Feature/ReconciliationBatchV2Test.php:10` (8 lulus) | PHPUnit / MySQL Testing |
| BG-10 | AnalyzeReceivables dan AnalyzePayables | reconciliation_batches | — | Tersedia | WORKING | `faros-app/tests/Feature/ArSourceAutomationTest.php:11` (16 lulus) | PHPUnit / MySQL Testing |
| BG-11 | Recovery stale, lease, retry dan timeout | Artisan recovery dan status | — | Terbatas | PARTIAL | `faros-app/tests/Feature/IntakeScanRuntimeTest.php:31` (6 lulus, 3 hasil lain) | PHPUnit / MySQL Testing · Sebagian failure/retry synthetic, daemon tidak diuji panjang |
| BG-12 | Heartbeat/daemon intake, SAP dan rekonsiliasi | Health command | — | Bergantung kesiapan | BLOCKED | `faros-app/tests/Feature/IntakeScanRuntimeTest.php:31` (6 lulus, 3 hasil lain) | Preflight Testing · Worker berhenti saat audit |
| BG-13 | Scheduler recover stale dan enqueue Gmail | schedule:list CLI | — | CLI | BACKEND ONLY | `faros-app/app/Jobs/ScanStatement.php:10` / `faros-app/routes/console.php:95` | Source / CLI · Registry backend tanpa panel kendali penjadwal |
| BG-14 | Persistensi failed jobs dan operasi scheduler berkala | Database queue / CLI | — | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/app/Jobs/ScanStatement.php:10` / `faros-app/routes/console.php:95` | Source / CLI · Konfigurasi ditemukan, eksekusi daemon tidak disimulasikan |

#### UI/UX Lintas Modul

Handler utama `faros-app/app/Support/StatementPage.php:12`. Penyimpanan session browser dan data sesuai layar. Izin dan scope izin modul dan sumber. Dependensi Chrome V3, JS dan CSS.

| ID | Kemampuan | UI / jalur | Preview | Operasional | Status | Bukti | Catatan |
|---|---|---|---|---|---|---|---|
| UI-01 | Navigasi Dokumen Bank dan penggantian jenis dokumen | Tab dan Upload Manual | V3 | Tersedia | WORKING | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing |
| UI-02 | Layout Upload Manual desktop dan mobile | Panel satu kolom | V3 | Tersedia | WORKING | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing |
| UI-03 | Tab aktif, back navigation dan route workspace utama | Workspace V3 | V3 | Terbatas | PARTIAL | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing · Tab dikunjungi, alur Back tiap halaman belum dijalankan |
| UI-04 | Search, filter, pagination pada seluruh workspace | Tabel dan filter | V3 | Terbatas | PARTIAL | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing · Kasus parsing, AR/AP dan reports diuji per suite, browser tidak menyelesaikan semua variasi |
| UI-05 | Form, validasi, empty/error, feedback dan loading antarhalaman | Workspace V3 | V3 | Terbatas | PARTIAL | [Chrome](../../functional-audit/browser-results.json) | Chrome Testing · Verifikasi mencapai perilaku tertentu, bukan semua modal/tombol |
| UI-06 | Skenario settlement sintetis di sessionStorage | AR/AP Preview | V3 | — | SIMULATION ONLY | `faros-app/tests/Feature/ArV3Test.php:13` (7 lulus) | Fixture Testing · Contoh penyimpanan browser |
| UI-07 | Upload finansial aktif di mode Simulasi | Dokumen Bank Preview | Unggah terkunci | Jalur terpisah | NOT IMPLEMENTED | `faros-app/tests/Feature/CanonicalStatementTest.php:16` (4 lulus) | Source / CLI · Pembatasan sengaja, form read-only dan server menolak |
| UI-08 | Aksesibilitas menyeluruh dan screen reader | V3 shell | V3 | Ditemukan / belum diuji | NOT VERIFIED | `faros-app/app/Support/StatementPage.php:12` / `faros-app/routes/console.php:95` | Source / CLI · Pemeriksaan tooling aksesibilitas belum dilakukan |

## 22. Module Health Summary

| Modul / area | Total | Working | Partial | Broken | UI Only | Backend Only | Simulation Only | Not Implemented | Blocked | Not Verified |
|---|---:|---:|---:|---:|---:|---:|---:|---:|---:|---:|
| Dashboard | 14 | 6 | 7 | 0 | 0 | 0 | 1 | 0 | 0 | 0 |
| Dokumen Bank | 27 | 18 | 3 | 1 | 0 | 0 | 0 | 1 | 3 | 1 |
| Dokumen Kartu Kredit | 17 | 12 | 2 | 0 | 0 | 0 | 0 | 0 | 2 | 1 |
| Master Data | 15 | 10 | 5 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| Rekonsiliasi Bank | 21 | 16 | 4 | 0 | 0 | 0 | 0 | 0 | 0 | 1 |
| Rekonsiliasi AR | 11 | 7 | 3 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| Rekonsiliasi AP | 11 | 8 | 3 | 0 | 0 | 0 | 0 | 0 | 0 | 0 |
| Working Capital | 14 | 11 | 2 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| Koneksi SAP & Sync | 13 | 10 | 1 | 0 | 0 | 0 | 0 | 0 | 1 | 1 |
| Otorisasi & Audit | 13 | 12 | 0 | 1 | 0 | 0 | 0 | 0 | 0 | 0 |
| Laporan & Pendukung | 13 | 7 | 3 | 1 | 0 | 0 | 1 | 0 | 0 | 1 |
| Pemrosesan Latar | 14 | 10 | 1 | 0 | 0 | 1 | 0 | 0 | 1 | 1 |
| UI/UX Lintas Modul | 8 | 2 | 3 | 0 | 0 | 0 | 1 | 1 | 0 | 1 |
| **Total** | **191** | **129** | **37** | **5** | **0** | **1** | **3** | **2** | **7** | **7** |

**Verified Working Rate** 129/191 = **67,54%**. Semua kemampuan yang terinventarisasi masuk denominator. Ini adalah proporsi baris WORKING pada audit, bukan angka penyelesaian FAROS.

**Verification Coverage** 137/188 = **72,87%**. Numerator adalah WORKING, BROKEN dan SIMULATION ONLY yang sudah diuji dalam mode relevan. Denominator mengecualikan 2 kemampuan yang belum diimplementasikan atau sengaja diblokir pada mode tersebut, serta 1 kemampuan CLI yang dicatat sebagai inventaris backend. PARTIAL, BLOCKED dan NOT VERIFIED diperlakukan belum konklusif untuk cakupan baris lengkap.

## 23. Regression Findings

Suite membuktikan adanya **regresi kompatibilitas asersi** terhadap perubahan yang diminta. Sebagian tes mencari judul lama, placeholder lama, keterangan upload admin yang telah diganti, form GL pada halaman yang sudah dipindahkan, satu Blade untuk seluruh tab, atau akses Master Data yang dianggap terbuka bagi user tanpa role. Ini diidentifikasi dari perbandingan asersi dengan source saat ini. Perubahan sengaja tersebut berbeda dari regresi runtime.

Kasus CRUD Bank/rek, intake berbasis discriminator, tab Kartu Kredit dan isolasi teruji pada suite terbaru melalui `MasterDataCreditCardTest` dan `CanonicalStatementTest`. Riwayat Git satu commit tidak membuktikan bahwa masalah tanggal CSV, PDF, hak MySQL, currency atau cutoff sebelumnya berjalan pada runtime setara. Kasus tersebut dicatat sebagai temuan aktual atau gap verifikasi, dengan asal waktunya belum diketahui.

## 24. Issue Registry

| Issue | Modul | Reproduksi dan hasil aktual | Hasil yang diharapkan | Penyebab dan bukti | Severity |
|---|---|---|---|---|---|
| FA-01 | Otorisasi, MySQL | Baca grant akun runtime tanpa DDL. Schema lokal masih memberi CREATE, ALTER, DROP dan TRIGGER. Tes Testing yang memeriksa hak runtime gagal. | Runtime CRUD terbatas dan migrator terpisah. | Grant setup menyatukan hak runtime dan migrasi. `faros-app/tests/Feature/SecurityPhase02Test.php:169`, `scripts/setup-faros-local.php:48`. | CRITICAL |
| FA-02 | Reporting | Ekspor PDF sintetis menghasilkan exception integer dan HTTP 500 di Report Center. Kasus XLSX terpisah lulus. | File PDF valid dan HTTP 200 untuk role berwenang. | Runtime 32-bit dengan konversi integer di renderer Dompdf. `faros-app/app/Services/Reporting/ReportExport.php:157`, `faros-app/tests/Feature/ReportCenterRbacTest.php:154`. | HIGH |
| FA-03 | Bank Matching dan GL | Enam kasus graph dan satu kasus jalur GL gagal sebelum asersi karena key snapshot hilang. | Engine menerima kontrak fixture snapshot yang valid dan menguji gate ekonomi. | Fixture langsung tidak menyediakan key snapshot yang sekarang dibaca. `faros-app/app/Services/Reconciliation/BankCandidateGraph.php:16`, `faros-app/app/Services/Reconciliation/SapActivityWindow.php:11`. | MEDIUM |
| FA-04 | AR/AP | Aging mengharapkan hitungan 1 untuk bucket 0–30 tetapi mendapat 0 pada kedua sisi. AR default currency mengembalikan kosong saat fixture mengharapkan IDR. | Bucket mengikuti basis tanggal dan currency sumber yang terbukti. | Belum dipastikan terpisah antara clock fixture, cakupan source, dan perilaku view. `faros-app/tests/Feature/ArPortfolioWorkspaceTest.php:21`, `faros-app/tests/Feature/ApPortfolioWorkspaceTest.php:21`, `faros-app/tests/Feature/ArPhase07Test.php:76`. | HIGH |
| FA-05 | Dashboard | Snapshot cutoff default berhasil. Query cutoff 3 November pada fixture mengembalikan 302 ketika tes mengharapkan 200 dengan outstanding unknown. | Beri feedback yang tepat untuk periode tanpa analisis, tanpa saldo buatan. | Redirect terlacak lewat tes, branch validasi penyebab pasti perlu reproduksi terarah. `faros-app/tests/Feature/DashboardDocumentPortfolioTest.php:57`. | MEDIUM |
| FA-06 | Spreadsheet Mapping | Tes periode terlalu panjang dengan tanggal parsial menerima Division by zero, sementara kontrak mengharapkan PARSER_DATE_AMBIGUOUS. | Tolak input dengan error bisnis yang stabil. | Reproduksi parser terarah mengonfirmasi DivisionByZeroError pada pemanggilan Carbon diffInDays sebelum validasi rentang selesai. Dampaknya pada status job belum diuji. `faros-app/app/Services/Parsing/CsvAutoMapper.php:234`, `faros-app/tests/Feature/CsvAutoMappingTest.php:106`. | MEDIUM |
| FA-07 | Master Data, Dokumen Bank dan WC | Tujuh asersi dasar gagal karena tetap menuntut judul/placeholder, lokasi form, izin dan provider view lama. | Tes mengikuti aturan navigasi dan tujuan operasional saat ini. | Relokasi GL, form upload tunggal, tab kartu dengan view khusus, role Master Data dan weekly workspace berbeda dari asumsi tes. `faros-app/tests/Feature/GlobalSourceTest.php:105`, `faros-app/tests/Feature/MultiBankAccountAuditTest.php:102`, `faros-app/tests/Feature/UiReverificationTest.php:36`. | MEDIUM |
| FA-09 | Administrasi bootstrap | Test bootstrap gagal dengan pesan bahwa admin awal sudah pernah ditetapkan. Schema Testing masih memiliki dua assignment admin historis dan nol admin aktif pada preflight kasus. | Bootstrap pertama diuji di schema kosong, dan bootstrap ulang ditolak pada schema berhistori. | Implementasi memeriksa keberadaan assignment, termasuk historis. `faros-app/app/Services/SecurityCatalog.php:27`, `faros-app/tests/Feature/SecurityPhase02Test.php:235`. | MEDIUM |
| FA-10 | Dokumen Bank dan Kartu Kredit | Health scanner tidak siap, tiga tes ClamAV nyata dilewati, worker tidak aktif. | Scan dan jalur worker terverifikasi lewat fixture terisolasi. | ClamAV belum dikonfigurasi di Testing. `faros-app/config/intake.php:3`, `faros-app/tests/Feature/IntakeScanRuntimeTest.php:152`. | HIGH |
| FA-11 | SAP, Gmail dan OCR | Kontrak mock tersedia. Koneksi luar dan kualitas OCR dokumen nyata tidak diuji dalam audit ini. | Live UAT read-only dengan akun sandbox dan fixture tersamar. | Konfigurasi Testing kosong atau sampel yang sesuai belum tersedia. `faros-app/app/Services/Sap/SapSync.php:81`, `faros-app/app/Services/Gmail/GmailFetch.php:58`. | INFORMATIONAL |
| FA-12 | Working Capital | Buka tab Rencana AR/AP dalam mode operasional dengan rekening Testing aktif tanpa SAP. Keduanya HTTP 404, termasuk saat perusahaan dan rekening dipilih eksplisit. Setelah rekening QA dipetakan ke source sintetis tanpa snapshot, kedua tab HTTP 200 dan menampilkan pesan analisis belum tersedia. | Layar tetap bisa dibuka dengan penjelasan pemetaan SAP yang belum lengkap. | Catalog memanggil findOrFail untuk sumber null; controller menangani DomainException ketika snapshot tidak tersedia. `faros-app/app/Services/WorkingCapital/WeeklyInvoiceCatalog.php:19`, `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php:30`. [Bukti pembanding](../../functional-audit/browser-followup.json). | HIGH |

## 25. Root Cause Analysis

FA-01 dan FA-02 terbukti sebagai masalah konfigurasi/runtime aktual. Hak DDL memperluas kemampuan akun aplikasi dalam skema yang semestinya dilindungi trigger. Pada PDF, integer PHP lebarnya empat byte, sedangkan renderer mencoba operasi dengan nilai di luar batasnya. Pengujian runtime 64-bit belum dilakukan.

FA-03 dan FA-09 terjadi sebelum asersi tujuan. Keduanya menunjukkan kontrak fixture atau keadaan schema tidak sesuai untuk tes tersebut. FA-07 menunjukkan asersi yang belum mengikuti UI, kebijakan akses, dan view baru. FA-04 dan FA-05 memerlukan perbandingan basis tanggal, scope bukti dan branch validasi. FA-06 dipersempit ke perhitungan durasi sebelum penolakan periode. Pada FA-12, lookup ModelNotFoundException keluar dari penanganan DomainException yang biasanya menghasilkan empty state.

## 26. Development Priority

**P0** memeriksa kembali perhitungan finansial jaringan kandidat, aging dan nilai outstanding terhadap fixture tetap dan snapshot yang dibuktikan. **P1** memulihkan jalur core yang terbukti gagal, termasuk hambatan scanner yang membuat alur input kartu nyata terhenti di Testing. **P2** melengkapi verifikasi Gmail, SAP read-only, OCR gambar dan siklus worker. **P3** menutup cakupan interaksi V3, layout dan keterbacaan empty/error state. **P4** mengurangi drift fixture, variasi konfigurasi tes, serta memperjelas kontrak dan observabilitas job.

## 27. Recommended Remediation Plan

| Target | File dan dependensi | Risiko dan tes regresi | Kriteria penerimaan |
|---|---|---|---|
| Pisahkan akun migrasi dan runtime MySQL | `scripts/setup-faros-local.php`, grant MySQL dan definer trigger, persetujuan operasi tersendiri. | Perubahan grant tanpa kesiapan definer bisa mengganggu trigger. Uji akses CRUD, audit chain, status migrasi, larangan DDL menggunakan server QA. | Akun runtime hanya memiliki hak yang diperlukan. Migrasi dan trigger tetap bekerja melalui akun dan prosedur terpisah. |
| Verifikasi ulang PDF pada runtime 64-bit | `faros-app/app/Services/Reporting/ReportExport.php:157`, PHP x64 dan Dompdf terkunci. | Pergantian runtime dapat memengaruhi OCR/parsing/encoding dan assets. Uji PDF scoped, angka, karakter, header dan keamanan URL, serta bandingkan XLSX. | Export PDF HTTP 200 dengan konten valid, tepat scope, tanpa akses eksternal. |
| Pulihkan Rencana AR/AP pada rekening tanpa SAP | `faros-app/app/Services/WorkingCapital/WeeklyInvoiceCatalog.php:19`, controller weekly dan master rekening. | Empty state yang terlalu longgar bisa menyembunyikan source asing atau versi yang berubah. Uji rekening tanpa SAP, sumber yang benar tanpa snapshot, sumber asing, dan kasus invoice berizin. | Kedua tab merender petunjuk untuk rekening sah tanpa source. Role yang tidak berhak tetap ditolak. |
| Tangani periode CSV ekstrem sebelum operasi durasi | `faros-app/app/Services/Parsing/CsvAutoMapper.php:234`, parser dan status job. | Perubahan pengenalan tahun dapat menggeser cutoff atau saldo. Uji tanggal parsial, tahun kabisat, kalender lintas tahun dan periode terlalu panjang pada PHP target. | Parser menolak periode ambigu dengan kode bisnis stabil dan tanpa publikasi bukti finansial. |
| Kunci tanggal aging dan cocokkan cakupan snapshot AR/AP | `faros-app/tests/Feature/ArPortfolioWorkspaceTest.php:21`, `faros-app/tests/Feature/ApPortfolioWorkspaceTest.php:21`, sumber aging dan signed evidence. | Perubahan basis dapat mengubah overdue tanpa bukti. Uji 0–30 dan 31–60 pada batas hari WIB, native vs strict, saldo null dan mata uang. | Bukti tanggal eksplisit menghasilkan aging yang sama pada semua tanggal run dan hitungan cocok untuk kedua basis. |
| Lengkapi fixture kontrak candidate graph | `faros-app/tests/Unit/BankCandidateGraphV2Test.php:13`, `faros-app/app/Services/Reconciliation/BankCandidateGraph.php:14`, kontrak snapshot. | Pelonggaran gate dapat melepas filter namespace atau cutoff. Uji bukti tak lengkap, saldo habis, arah/mata uang berbeda, exact dan grup. | Semua skenario graph dieksekusi sampai asersi dan integrasi matching tetap konsisten. |
| Siapkan ClamAV dan uji alur dari input sampai status | `faros-app/config/intake.php:3`, job intake/parsing, signature dan fixture file sintetis. | Berkas tanpa scan harus tetap ditahan. Uji clean, rejected, timeout, retry, checksum dan file privat. | Berkas sintetis bersih diterima, berkas uji keamanan yang disetujui tertahan, dan progres UI sesuai state. |
| Uji worker database dan liveness pada deployment Testing yang disposable | `faros-app/routes/console.php:95`, queue terisolasi, heartbeat, log sanitasi. | Menjalankan worker pada queue bersama dapat mengambil pekerjaan existing. Uji retry, lease, terminal outcome, restart, job unik. | Ada bukti trigger sampai persistence lewat worker, termasuk kegagalan tanpa mengulang tindakan yang tidak aman. |
| Siapkan kontrak SAP/Gmail dan sampel OCR sebelum uji integrasi live | `faros-app/app/Services/Sap/SapSync.php:81`, `faros-app/app/Services/Gmail/GmailFetch.php:58`, endpoint read-only, akun mailbox pengujian, sampel tersamar. | Kebocoran scope/sumber dan interpretasi salah terhadap dokumen penerbit. Uji provider mock terlebih dahulu dan tambah live hanya sesuai otorisasi. | Hasil uji menyatakan per objek/format/lingkungan, terpisah dari bukti mock. |
| Tutup cakupan interaksi dan breakpoint | `faros-app/resources/views/layouts/dashboard-v3.blade.php:32`, `faros-app/public/js/operations-v3.js:9`, Chrome desktop/mobile. | Render HTTP 200 dapat menyembunyikan masalah selector dan tombol. Uji navigasi, form, filter, paging, modal, back dan aksesibilitas. | Skenario browser mencakup aksi utama berizin dan error state pada viewport yang dicatat. |

## 28. Screenshot & Evidence Manifest

Chrome 158 menjalankan dua putaran di server loopback Testing dengan sesi dan data sintetis. Putaran utama mencatat 108 halaman, terdiri dari 33 preview, 49 operasional pada flag default dan 26 dengan flag V2 diaktifkan pada proses terpisah. Kunjungan mencakup semua 46 entri registry, Dashboard, halaman sumber, Report Center, serta tab AR/AP V2. Putaran pembanding mencatat 11 halaman tambahan untuk scope laporan dan Rencana AR/AP. Hasilnya 113 HTTP 200, empat 404 untuk dua jalur rekening belum dipetakan dan dua 403 untuk Report Center tanpa izin kategori. Dengan grant kategori, keenam jenis Report Center dapat dimuat.

Enam pemeriksaan perilaku pada putaran utama lulus, termasuk login, urutan tujuh tab, form tunggal, pergantian field, mobile dan batas preview. Browser melaporkan nol exception JS dan nol overflow halaman pada sampel page load utama. Tabs mobile dapat digulir. Sebagian kegagalan akses merupakan hasil yang diharapkan, seperti Report Center tanpa izin granular. Uji browser belum mengklik setiap filter/paging/form, menjalankan setiap mutasi, atau mensimulasikan beban. Satu peluncuran Chrome awal melewati timeout startup. Putaran ulang dengan profil Chrome tersendiri selesai, dan fixture kedua putaran dinonaktifkan.

| Bukti | Cakupan |
|---|---|
| [Kunjungan browser](../../functional-audit/browser-results.json) | Status, tab aktif, JS exceptions, overflow, enam interaksi dan penonaktifan data QA. |
| [Pembanding browser](../../functional-audit/browser-followup.json) | Perilaku rekening tanpa/ber-SAP serta pembatasan hak enam jenis laporan. |
| [Master Bank 1920 × 1080](../../functional-audit/screenshots/master-bank-1920.png) | Sidebar, filter nama, tabel sintetis, aksi dan form tambah. |
| [Upload Kartu 1366 × 768](../../functional-audit/screenshots/upload-kartu-operasional-1366.png) | Panel bersama dan selector kartu aktif. |
| [Upload Kartu 390 × 844](../../functional-audit/screenshots/upload-kartu-operasional-390.png) | Tampilan mobile setelah sidebar tertutup. |
| [Upload Preview 1920 × 1080](../../functional-audit/screenshots/upload-preview-1920.png) | Mode simulasi dan unggahan terkunci. |
| [Harness browser](../../functional-audit/browser-audit.py) | Menetapkan schema Testing melalui guard, membuat fixture sintetis dan menonaktifkan fixture sendiri. |

## 29. Known Limitations

- Audit Testing menggunakan data sintetis dan menghindari akses ke data finansial perusahaan. Hasil tidak menjadi klaim readiness production.
- Perangkat OCR, penerbit kartu yang berbeda, worker terus menerus, koneksi SAP dan Gmail nyata, multiuser LAN dan beban produksi masih membutuhkan verifikasi terpisah.
- Cakupan browser berbeda dari cakupan tes backend. HTTP 200 hanya menunjukkan halaman tersebut dapat dirender dalam konteks yang dicatat.
- Working tree dasar berisi perubahan beberapa tugas, termasuk berkas belum dilacak. Satu commit historis membatasi pembuktian bahwa satu masalah adalah regresi.

## 30. AI Context Handoff

Baca dokumen ini bersama matriks fitur dan bukti per kasus. Untuk perbaikan berikutnya, mulai dari issue dengan reproduksi, pertahankan batas scope perusahaan/source dan provenance finansial. Pertahankan fixture terisolasi, rerun kasus gagal setelah perbaikan, dan pisahkan uji mock, browser, worker serta integrasi live. Untuk verifikasi terkait perubahan UI, periksa shell V3 dan mode aktif sebelum menafsirkan hilangnya tab sebagai bug.

Sebanyak 670 file aplikasi dicocokkan ulang dengan fingerprint SHA-256 awal. Jumlah file sebelum dan sesudah sama, tanpa perbedaan fingerprint. `git diff --check` tidak melaporkan masalah. Audit chain Testing valid setelah verifikasi. Perubahan audit mencakup dokumen ini dan bukti di `docs/functional-audit/`. Perubahan working tree yang sudah ada dipertahankan.
