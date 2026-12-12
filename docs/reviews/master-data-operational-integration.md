# Integrasi operasional Master Data FAROS

## Lingkup dan rencana verifikasi

Perubahan ini mencakup pemicu discovery pada publikasi CoA, pemeriksaan pemilik mapping GL saat menyimpan atau mengaktifkan master, dan verifikasi integrasi master melalui alur Dokumen Bank, Rekonsiliasi Bank, Working Capital, Dashboard, serta laporan. Pertahankan identitas master, snapshot approved dan rumus keuangan existing.

File perubahan dimiliki hanya pada delta integrasi di service SAP dan intake, tes terfokus dan halaman dokumentasi Master Data. Prasyarat penerimaan ialah deduplikasi discovery pada metadata yang sama, pembuatan atau mapping melalui izin yang berlaku, master dapat dipakai lintas modul, dan data yang ambigu atau belum memiliki bukti tetap tertahan. Pemeriksaan menggunakan fixture sintetis di MySQL QA.

Rollback dapat mengembalikan perubahan kode pada pemicu discovery dan validasi GL. Pertahankan snapshot, master yang sah, dan audit yang sudah tercatat. Tidak ada perubahan struktur tabel.

## Arsitektur dan aliran data

```mermaid
flowchart LR
    CoA[Snapshot CoA terverifikasi] --> Discovery[Discovery otomatis atau manual]
    Bank[Master Bank] --> Discovery
    Discovery --> Account[BankAccount dan mapping GL]
    Discovery --> Card[CreditCardAccount]
    Account --> Intake[Upload atau mailbox yang sudah terhubung]
    Intake --> Statement[Parsing, validasi, approval rekening koran]
    Statement --> Recon[Rekonsiliasi Bank dan Bank-to-GL]
    GL[Snapshot jurnal dan bukti opening] --> Recon
    Recon --> Cash[Working Capital, Dashboard dan laporan]
    Card --> Docs[Dokumen kartu melalui upload atau mailbox terhubung]
    Docs --> CardProof[Approval dan snapshot kartu terpisah]
```

CoA hanya memasok identitas dan mapping. Validasi rekening koran memakai identitas dokumen serta saldo dan mutasi pada periodenya. JournalEntries dan bukti opening yang sah menentukan saldo GL historis. Perubahan saldo SAP yang tercantum pada CoA tidak mengubah hasil discovery atau saldo historis.

Fingerprint discovery mencakup metadata CoA yang dipakai klasifikasi, Master Bank aktif dan kata kunci tipe kartu. Urutan baris, urutan properti, saldo CoA dan isi objek transaksi tidak mengubah fingerprint. Keputusan penjadwalan dan hasil memakai audit bertanda tangan, dengan versi sumber dan cakupan izin kartu. Job berjalan setelah commit dan memakai aktor berizin dari run. Job lama boleh membaca publikasi CoA identik yang lebih baru dalam sumber dan versi yang sama setelah bukti diverifikasi. Hasil gagal membuka kesempatan pada publikasi CoA berikutnya. Admin tetap bisa menjalankan pratinjau atau sinkronisasi manual. Perubahan Master Bank dinilai lewat jalur manual atau publikasi CoA berikutnya.

## Perbaikan dan batas kesiapan

- Registrasi dan aktivasi rekening maupun kartu memeriksa pemilik GL aktif di namespace yang sama saat sumber dikunci. Rekening historis dipertahankan. Cash Consolidation menandai mapping GL ganda untuk review walau operator memfilter satu rekening atau currency. Dashboard juga menahan selisih akun yang berbagi mapping lintas currency.
- Dashboard Bank Difference dan pembaca saldo Working Capital memilih snapshot yang memuat CoA dan JournalEntries. Laporan menampilkan rekening tanpa sumber atau mapping yang sah sebagai bukti belum lengkap dengan nilai kosong, sehingga rekening yang valid tetap dapat diperiksa. Bukti AR/AP di laporan dipilih berdasarkan objek wajib modul tersebut. Scope laporan dan pemeriksaan CompanyDB tetap berlaku.
- Gmail memakai pengaitan mailbox eksplisit. Identitas kartu yang ambigu ditahan. Bukti rekening koran harus lolos validasi sebelum approval dan sebelum menjadi mutasi bank. Discovery tidak membuat atau mengaktifkan mailbox.
- Kartu memakai master, parser, transaksi, dan snapshot persetujuan tersendiri. Tautan bukti kartu exact dari rekonsiliasi kas Bank tersedia pada jalur existing. Settlement kartu dengan akun liabilitas, AP, atau kombinasi beberapa pembayaran masih parsial.
- Nama dan kategori CoA SAP aktual, sampel PDF/OCR penerbit, OAuth Gmail live, worker operasional dan rollout belum diverifikasi dalam pekerjaan ini.

## File yang berubah

- `SapSnapshotBuffer.php`, `SapSync.php` dan `SapAccountDiscovery.php` menyimpan fingerprint di coverage snapshot dan memakai audit untuk keputusan antrean. Worker `DiscoverSapAccounts`, route manual, serta scheduler existing tetap dipakai.
- `SapBankGl.php`, `StatementIntake.php` dan `MasterDataController.php` memakai pemeriksaan GL aktif yang sama saat menyimpan atau mengaktifkan master.
- `DashboardBankDifference.php`, `BankBalanceOverview.php`, `CashEvidence.php`, `CashConsolidation.php` dan `ManagementReports.php` menangani cakupan bukti dan mapping legacy.
- `SapAccountDiscoveryTest.php` mencakup perubahan pemicu, lifecycle rekening dan kartu, serta posisi kas, indikator Dashboard dan laporan. `CashConsolidationTest.php` menggunakan nomor fixture QA yang valid agar pemeriksaan parser operasional tetap berlaku.

## Matriks integrasi

| Integrasi | Sebelum | Sesudah | Bukti | Bukti tes |
|---|---|---|---|---|
| Pemicu CoA | Setiap snapshot dengan CoA dapat menjadwalkan job | Fingerprint yang sama dalam scope dan izin yang sudah terjadwal atau selesai dilewati. Perubahan metadata, katalog dan versi dinilai | `SapSync`, `SapSnapshotBuffer`, `SapAccountDiscovery`, audit scheduled/completed/failed | Skenario D, E dan pengulangan job yang sama |
| Master Bank | Kode dan nama aktif dipakai untuk klasifikasi | Satu katalog juga menjadi input fingerprint. Koreksi katalog dapat diproses manual atau pada publikasi CoA berikutnya | `Bank`, `SapCoaAccount`, `MasterDataController` | Perubahan Master Bank tanpa perubahan CoA dari SAP |
| Rekening Bank | Master manual dan SAP Auto memakai tabel yang sama. Validasi manual hanya memeriksa GL rekening | Master hasil discovery muncul di selector existing. Mapping manual dapat diperbarui dengan ID dan histori yang sama. Konflik GL aktif lintas tipe ditahan | `BankAccount`, `StatementIntake`, `SapBankGl` | Skenario A, C, F dan konflik pemilik GL |
| Kartu Kredit | Master discovery dan manual dapat dipakai untuk intake, tetapi GL aktif yang sama masih bisa dipakai ulang secara manual | Master hasil discovery dipakai langsung. Konflik GL aktif ditahan saat penyimpanan atau aktivasi | `CreditCardAccount`, `CreditCardAccounts`, `MasterDataController` | Skenario B dan uji konflik GL |
| Bank-to-GL | Pemisahan CoA dan jurnal tersedia pada sebagian pembaca. Akun berbagi GL lintas currency masih dapat muncul sebagai pasangan individual | Jurnal dan bukti opening tetap menjadi sumber nilai. Akun berbagi mapping ditahan pada pasangan Dashboard | `BankReconciliation`, `BankBalanceOverview`, `CashEvidence` | Fixture opening 1.000, mutasi 200 dan closing 1.200 dengan saldo CoA berbeda |
| Email Inbox | Routing mengambil master dari mailbox yang dipilih | Rekening hasil discovery muncul di selector. Pengaitan eksplisit dan pemeriksaan identitas tetap berlaku | `IntakeController`, `GmailOAuth`, `GmailMessageIntake` | Selector E2E dan regresi OAuth/routing mock |
| Parser rekening koran | Parser existing terikat ke ID rekening | Hasil discovery menggunakan ID yang sama pada upload, scan, parsing, validasi dan approval | `StatementIntake`, `StatementParsing`, `StatementWorkflow` | CSV hasil discovery sampai approved, regresi parser dan workflow existing |
| Parser kartu | Parser dan approval sudah terpisah | Kartu hasil discovery teruji sampai approved tanpa membuat mutasi bank | `CreditCardDocuments`, `CreditCardParser` | Skenario B CSV serta regresi PDF/XLSX sintetis |
| Rekonsiliasi Bank | Seleksi rekening dan matching memakai mapping GL yang tersimpan | Rekening SAP Auto teruji di Bank-to-GL dan kandidat exact melalui engine yang sama | `BankReconciliationController`, `SmartBankMatching` | Skenario A dengan kandidat exact provisional dan jurnal yang cukup |
| Working Capital | Bukti saldo diperlukan, tetapi beberapa pembaca memilih snapshot lintas domain atau menerima mapping legacy ganda | Publikasi CoA-only tidak menutupi jurnal. Cash Consolidation menahan mapping ganda. Tanpa rekening koran nilai saldo tetap kosong | `CashEvidence`, `CashConsolidation` | Skenario A, duplikasi lintas currency dan regresi posisi kas |
| Dashboard | Snapshot CoA-only yang lebih baru dapat menutupi perbandingan jurnal | Seleksi menurut cakupan CoA dan jurnal serta scope sumber. Rekening belum lengkap tidak diubah menjadi saldo nol | `DashboardBankDifference`, `OperationalDashboard` | Publikasi CoA-only baru setelah snapshot jurnal pada skenario A |
| Management Report | Rekening aktif tanpa mapping dapat menggagalkan seluruh perhitungan | Monitoring tetap menampilkan rekening tersebut untuk review. Total yang memerlukan bukti lengkap tetap kosong | `ManagementReports`, `CashEvidence` | E2E rekening yang valid dan rekening manual tanpa sumber dalam laporan yang sama |

## Hasil pengujian

| Putaran | Hasil |
|---|---|
| Fokus discovery pertama | 12 tes, 161 asersi, satu failure karena fixture mutasi belum mencakup jendela tujuh hari matching |
| Fokus Bank, kas, Dashboard dan laporan | 62 tes, 547 asersi, satu failure karena Cash Evidence memilih CoA-only dan tiga error pada nomor rekening fixture yang ditolak parser. Selector dan fixture dikoreksi |
| Regresi akhir pada schema QA | **221 tes, 2.126 asersi lulus.** Meliputi Master Data, registry dan sync SAP mock, Dokumen Bank, Gmail OAuth/routing mock, parsing kartu PDF/XLSX, approval rekening koran, Rekonsiliasi Bank, Working Capital, Dashboard, laporan dan Global Source |
| Konkurensi pada schema E2E terpisah | **1 tes, 9 asersi lulus.** Dua proses MySQL yang mengolah snapshot identik menghasilkan satu rekening, dengan snapshot asli tetap utuh |

PHP 8.5.11 dan PHPUnit 12.5.44 dijalankan melalui runner FAROS pada MySQL loopback port 3306. Lint PHP, Pint terfokus, registrasi route Master Data dan pengecekan whitespace pada diff terkait lulus. UI diperiksa melalui respons HTML dan route pada fixture QA. Integrasi SAP dan Gmail memakai respons tiruan. SAP sync live, Gmail fetch live, migrasi operasional, deployment dan restart worker tidak dijalankan.
