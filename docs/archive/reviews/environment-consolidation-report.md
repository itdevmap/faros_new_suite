> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Environment Consolidation Report

## 1. Scope dan keputusan

Konsolidasi menyentuh workspace dan sumber global, konfigurasi SAP dan Gmail, mode persetujuan, dokumen Bank dan Kartu Kredit, otomatisasi pencocokan, startup, dan infrastruktur pengujian. Database kerja dan deployment tidak dipindah. Batas penerimaan adalah route operasional menggunakan bukti nyata atau empty state, satu sumber global berdasarkan company dan source, serta pengujian terisolasi tanpa posting ke SAP. Pemulihan dilakukan dengan meninjau dan mengembalikan hunk konsolidasi yang dimiliki, lalu me-reload runtime secara terkontrol. Perubahan lain yang sudah ada di working tree dipertahankan.

Pemeriksaan read-only terhadap koneksi loopback yang dipakai `.env` saat audit tidak menemukan baris pada `sap_data_sources`, `sap_snapshots`, `bank_accounts`, `credit_card_accounts`, `statement_imports`, `bank_transactions`, `reconciliation_cases`, atau `mailbox_connections`. Temuan ini berlaku pada schema operasional lokal yang terverifikasi. Schema lain tidak ditetapkan sebagai sumber migrasi.

## 2. Arsitektur sebelum dan sesudah

| Area | Sebelum | Sesudah | Keputusan |
|---|---|---|---|
| Runtime | Launcher memilih Local atau Testing. Production menjalankan cabang tersendiri. | Satu launcher operasional memakai Production dan `.env`. | REFACTOR |
| Workspace | Local dapat merender fixture dashboard dan workspace. Query mode dan pilihan global mengubah jalur. | Satu jalur workspace berdasarkan modul. Link GET lama tetap membuka route kanonis. Pilihan sumber hanya FAROS dan CompanyDB SAP berizin. | REMOVE mode browser |
| Database | Schema operasional lokal dan beberapa schema QA. Label Testing dan Production turut menjadi identitas finansial. | Koneksi MySQL operasional existing dipertahankan. `Production` dipakai sebagai partisi operasional server. Kolom dan record lama tetap disimpan untuk integritas bukti. | KEEP schema dan sejarah, ISOLATE QA |
| SAP | Service Layer read-only. Source Testing dapat aktif, Production ditolak. TLS Testing dapat dinonaktifkan. | Satu Service Layer read-only pada source aktif dalam partisi operasional. TLS terverifikasi wajib. Company, CompanyDB, source dan version checks dipertahankan. Lookup master pelanggan dan vendor membaca CompanyDB yang dipilih. | REFACTOR |
| Gmail | OAuth dan Gmail API aktual. Demo inbox memiliki data terpisah. | OAuth, token refresh, inbox, deduplikasi dan lampiran mengikuti scope mailbox aktual. Scheduler memeriksa source dan mailbox sesuai konfigurasi. | KEEP provider aktual |
| Rekening & kartu | Intake asli dan fixture tampilan berdampingan. | Data dari dokumen valid atau snapshot CoA aktual. Rekening koran bertanda sintetis gagal verifikasi pada semua partisi. | REMOVE fallback |
| Otorisasi | Jalur khusus Testing dapat mengizinkan satu aktor pada beberapa tahap. | Tahapan baru memerlukan aktor independen. Tanda tangan exception lama masih dapat diverifikasi untuk histori. | REMOVE aksi uji, KEEP bukti |
| Worker | Proses sudah menggunakan tiga antrean logis. Default fitur sebagian bergantung pada APP_ENV. | Worker Intake, Rekonsiliasi, dan SAP memakai jalur yang sama. Job matching tetap mengikuti publikasi statement dan snapshot. Hasil otomatis dapat disiapkan dan disubmit untuk review independen. | KEEP trigger, REFACTOR pemrosesan |
| Scheduler | Recovery SAP/intake/parsing dan Gmail. Jalur terpisah menurut konfigurasi launcher. | Cadence recovery dan Gmail dipertahankan. Scheduler dapat dijalankan pada runtime yang sama, sementara data luar partisi tidak ikut diproses. | KEEP |
| Payment | Workflow approval aktual di FAROS. Orkestrasi mock hanya tersedia bagi QA tetapi kode dan opsi berada di runtime. | Runtime tetap menyimpan approval FAROS. Orkestrasi mock dan gateway dipindah ke Composer autoload-dev. Kontrak live posting belum tersedia. | ISOLATE |
| Test | Fixtures UI dan dokumen dibundel pada resources. QA dijaga oleh TestDatabaseGuard. | Fixture berada di tests. Schema guard dan fake HTTP dipertahankan. Tag Testing pada fixture historis hanya dipilih oleh TestCase. | ISOLATE |

## 3. Cleanup dan bukti dependency

- `WorkspaceController` merutekan Dashboard, Dokumen Bank, Bank, AR, AP dan Working Capital ke controller operasional. `ApplyGlobalSource`, `GlobalSourceContext`, Blade global source, dan JavaScript telah dilepas dari pilihan environment dan fixture. Request tulis bekas simulasi ditolak. Pilihan company/source dan pemeriksaan versi tetap berlaku.
- Pratinjau dokumen, peninjauan kandidat rekening dari CoA, serta skenario perencanaan kas memakai dokumen atau data dalam scope yang sama. Ketiganya tetap merupakan fungsi bisnis pada runtime operasional.
- Provider `PremiumPreview`, `StatementPreview`, `ArPreview`, `ApPreview`, dan `WorkingCapitalPreview` telah dihapus setelah referensi controller/Blade diputus. Fixture JSON, dokumen parser, dan aset demo statis berpindah ke `tests/Fixtures`. View premium sintetis, JavaScript khusus fixture dan dua entry point demo runtime dihapus. Gambar referensi desain tetap tersedia sebagai aset.
- `PaymentPosting` dan adapter mock dipindahkan ke `tests/Fixtures/PaymentPosting`. Opsi runtime `FAROS_PAYMENT_MOCK_ENABLED` dan izin `payments.mock.execute` dikeluarkan dari katalog konfigurasi operasional. Tabel intent dan attempt serta payload historis tetap dipertahankan.
- Route POST pengaturan satu aktor Testing dan izin yang diterbitkan oleh katalog runtime dihapus. `WorkflowIndependence` memisahkan aktor pada tindakan baru dan memverifikasi bukti historis yang sudah ditandatangani. `BankMatchingAutomation` mempertahankan guard exact match, reference, hold, company dan kapasitas. Pengganti konfigurasi adalah `FAROS_BANK_AUTOMATIC_MATCHING`.
- Template `.env.example` menggunakan Production, debug nonaktif dan contoh HTTPS. `.env.testing.example`, guard QA, skrip migrasi terpisah, dan test harness tetap tersedia sebagai perangkat engineering. Composer dependency, kolom, indeks, snapshot, dan historical record tidak dihapus.
- Tidak ada migrasi schema baru untuk konsolidasi. Migrasi tooling menguji schema yang sudah disediakan. History yang ditandatangani tetap membawa nilai environment lama. Jika instalasi lain memiliki data legacy, penggabungan atau penerbitan ulang memerlukan inventaris per company dan per source. Mengganti nilai historis secara massal akan mengubah identitas dan hash bukti.
- `SapController`, `SapClient` dan `SapPolicy` memakai sesi, TLS, otorisasi perusahaan dan audit existing untuk membaca master pelanggan dan vendor berdasarkan kode pada tab Data Source. Read mengambil kode, nama, dan jenis. Hasil pencarian bersifat sesaat, tanpa penulisan snapshot atau detail partner dalam audit. [SAP Service Layer API Reference](https://help.sap.com/doc/056f69366b5345a386bb8149f1700c19/10.0/en-US/Service%20Layer%20API%20Reference.html).

## 4. Matriks modul

| Modul | Sumber aktual dan jalur kanonis | Fixture/simulasi runtime | Bukti verifikasi |
|---|---|---|---|
| Dashboard | MySQL FAROS dan snapshot terverifikasi melalui OperationalDashboard atau Bank Command Center sesuai izin | Dilepas | HTTP SingleRuntimeTest dan GlobalSourceTest |
| Bank dan Matching | Statement approved, jurnal SAP, BankReconciliation dan SmartBankMatching | Dilepas | BankPhase06Test, BankWorkbenchAutomationTest, BankReferenceExceptionTest |
| AR | Invoices, IncomingPayments, CreditNotes, DownPayments, jurnal dan snapshot terverifikasi | Dilepas | ArWorkspaceV2Test dan ArPhase07Test |
| AP | PurchaseInvoices, VendorPayments, PurchaseCreditNotes, PurchaseDownPayments dan jurnal | Dilepas | ApWorkspaceV2Test dan ApPhase08Test |
| Kas dan laporan | Statement, ALLOC dan workflow/snapshot working capital yang disahkan | Dilepas | WorkingCapitalPhase09Test dan GlobalSourceTest |
| Rekening, Master Data, CoA | Company, Bank, BankAccount, CreditCardAccount serta CoA dari SapSync | Dilepas | SingleRuntimeTest, SapAccountDiscoveryTest dan uji konkurensi |
| Email Inbox | GmailOAuth, GmailFetch dan GmailMessageIntake | Dilepas | GmailPhase04Test |
| Dokumen Kartu Kredit | Uploaded atau mailbox attachment yang diotorisasi, parser dan evidence | Dilepas | CreditCardParserFormatsTest |
| SAP dan open item | SapRegistry, SapClient, SapSync, SapArCollector dan SapApCollector | Dilepas | SapPhase03Test, SapTlsTestingTest, SingleRuntimeTest termasuk lookup BusinessPartners dan audit status |
| Otorisasi dan audit | AccessControl, AuditTrailService, signed event dan perusahaan berizin | Dilepas | SecurityPhase02Test dan TestingSingleActorTests yang diperbarui |
| Worker dan scheduler | Worker database Intake/Rekonsiliasi/SAP dan Laravel Scheduler | Dilepas | Route/command inventory, fake queue dan tes post-commit |
| Payment SAP | Approval dan atribusi existing FAROS. Gateway mock berada pada QA. | Diisolasi | PaymentPostingMockTest, koneksi write tetap BLOCKED |

## 5. Operasional dan rollback

1. Sediakan satu `.env` dengan database dan kredensial existing yang telah diverifikasi, APP_KEY dan account hash key yang sama, serta CA SAP yang dipercaya. Tetapkan `APP_ENV=production` dan `APP_DEBUG=false` di host, lalu rebuild cache konfigurasi sesuai proses deployment. Launcher PowerShell menerapkan nilai tersebut pada proses yang dimulainya. Gunakan HTTPS dan cookie secure untuk deployment. QA tetap memakai `.env.testing` dan MySQL test di loopback.
2. Pastikan worker lama berhenti secara terkontrol dan proses pending sudah dinilai sebelum mengganti runtime. Hanya mulai web dan worker dengan `START_FAROS_APP.ps1` pada rollout yang diotorisasi. Jalankan scheduler terpisah dengan environment yang sama. Launcher PowerShell menyediakan browser loopback untuk pemeriksaan operasional, sementara deploy permanen memakai web server HTTPS.
3. Daftarkan company dan sumber SAP yang diotorisasi, lakukan Test Koneksi read-only, lalu pilih scope dari Sumber Global. Nilai yang belum punya bukti tetap kosong. Jika Gmail dijadwalkan, aktifkan konfigurasi dan mailbox yang diotorisasi.
4. Pertahankan backup dan identitas audit. Rollback kode launcher, scope dan tampilan secara selektif. Jangan menghapus atau menulis ulang evidence, approval, payment attempts, atau hasil rekonsiliasi.

## 6. Verifikasi

- Boot CLI dengan konfigurasi Production, Blade compilation, dan inventaris 125 route serta empat jadwal berhasil. Pemeriksaan jadwal hanya membaca konfigurasi.
- Chrome headless menjalankan aset browser dan navigasi antartab dari respons Blade yang dihasilkan oleh pengujian terisolasi. Pada 1366 dan 390 piksel, Email Inbox menjadi tab default dan klik Kartu Kredit membuka tampilan Dokumen Kartu Kredit. Ketujuh tab dapat dijangkau, termasuk lewat gulir horizontal pada layar kecil. [Bukti browser](../../evidence/environment-consolidation/browser-results.json) · [Desktop](../../evidence/environment-consolidation/dokumen-kartu-kredit-1366.png) · [Mobile](../../evidence/environment-consolidation/dokumen-kartu-kredit-390.png).
- Hasil akhir per kasus mencakup **505 lulus dan 3 dilewati** dari 508 kasus unik di MySQL QA. Tiga tes ClamAV aktual dilewati karena opt-in scanner langsung belum diaktifkan. Uji fokus UI dan otorisasi mencatat 75 tes dan 2.436 assertion. Verifikasi integrasi memakai HTTP fake. [Rincian hasil](../../evidence/environment-consolidation/test-results.md).
- Blade compilation, Pint pada file inti konsolidasi, `git diff --check`, syntax PHP, PowerShell dan JavaScript, serta pemeriksaan katalog desain berhasil.

## 7. Batas verifikasi dan verdict

**PARTIALLY CONSOLIDATED.** Jalur operasional kanonis dan isolasi QA diperiksa melalui source, Blade, automated tests dan browser. Kesiapan live belum diverifikasi karena schema MySQL lokal yang diperiksa tidak memuat source SAP atau mailbox operasional aktif. Lookup pelanggan dan vendor telah diuji dengan HTTP fake. Payment posting live memerlukan kontrak terotorisasi tersendiri. Rollout, pemindahan data historis antarpartisi bila diperlukan, dan eksekusi job operasional memerlukan verifikasi terpisah. Bukti historis dipertahankan dengan label dan hash aslinya. Pekerjaan ini memakai database QA untuk migrasi yang diperlukan dalam pengujian. Verifikasi Production terbatas pada boot CLI, daftar route, daftar jadwal dan kompilasi Blade.
