> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Master Data dan Dokumen Kartu Kredit

Implementasi pada branch main berdasarkan commit d72d9cd. Pemeriksaan lokal dilakukan pada 9 Desember 2026 (WIB).

Revisi navigasi memakai urutan **Email Inbox → Kartu Kredit → Upload Manual → PDF OCR Review → Spreadsheet Mapping → Review & Approval → Riwayat**. Di Simulasi lokal, tab tersedia untuk pengguna yang sudah masuk dan membuka halaman informasi. Di mode operasional, tab memerlukan izin lihat dokumen kartu dan akses perusahaan. Tautan lama dengan tab Dokumen Kartu Kredit tetap berlaku. Upload Manual menyediakan pilihan Rekening Koran dan Kartu Kredit sesuai mode dan hak akses.

Revisi ini lulus 38 tes dengan 640 asersi. Chrome memverifikasi klik dan tab aktif di [preview 1366 × 768](../../evidence/master-data-credit-card/2026-12-09/credit-tab-preview-1366x768.png), [operasional 1920 × 1080](../../evidence/master-data-credit-card/2026-12-09/credit-tab-operational-1920x1080.png), dan operasional 390 × 844 dengan gulir tab. Pemilihan kartu dari Upload Manual diverifikasi menggunakan data sintetis.

Perbaikan untuk akun tanpa akses perusahaan lulus 38 tes dengan 652 asersi. Chrome pada instance LAN port 8002 memverifikasi tab dan klik Simulasi sebagai Administrator Konfigurasi, serta penolakan HTTP 403 pada route kartu operasional. [Screenshot LAN](../../evidence/master-data-credit-card/2026-12-09/credit-tab-lan-admin-preview-1366x768.png)

Discovery, registry, tiga master, dan perluasan Dokumen Bank selesai. Jalur kartu yang didukung mencakup intake manual dan Gmail bertujuan eksplisit, scan, parsing format tabular, koreksi jenis detail, validasi, approval, dan snapshot terpisah. Format khusus penerbit, preview asli, OCR Windows dengan sampel riil, dan verifikasi Gmail live masih terbuka.

## Menjalankan fitur

1. Buka [FAROS lokal](http://127.0.0.1:8871/login). **Master Data** ada tepat setelah **Otorisasi & Audit**, sebelum **Gambar Referensi**. Entri **Laporan** tetap berada di posisi existing bila diizinkan.
2. Masuk sebagai Administrator Konfigurasi. Di **Master Data → Bank**, tekan **Tambah Bank** untuk membuat institusi. Gunakan **Edit Bank** untuk mengubah nama atau kode yang belum dipakai, dan **Aktifkan** atau **Nonaktifkan** untuk mengatur ketersediaan bank. Kode yang sudah dipakai rekening atau kartu dikunci karena menjadi bagian dari identitas asal.
3. Pilih sumber operasional di bagian atas, lalu buka **Master Data → Rekening Bank**. **Tambah Rekening** membuka form saat ada perusahaan dan bank aktif. **Edit Rekening** memperbarui tautan ke Master Bank sambil mempertahankan identitas rekening dan pemetaan GL SAP. Gunakan **Aktifkan** atau **Nonaktifkan** pada tabel untuk mengubah status sambil menyimpan histori. Peran dengan izin lihat saja dapat membuka daftar sesuai hak perusahaan.
4. Berikan hak akses perusahaan melalui Administrasi. Gunakan **Kartu Kredit** untuk memilih perusahaan dan bank penerbit serta mencatat alias, mata uang, dan empat digit terakhir. Pilih sumber SAP dan GL bila dibutuhkan.
5. Terapkan sumber operasional lalu buka **Dokumen Bank → Upload Manual**. Pilih **Rekening Koran** atau **Kartu Kredit**, pilih rekening atau kartu pada sumber yang aktif, lalu unggah PDF, CSV, atau XLSX hingga 10 MB. Gunakan berkas dengan identitas kartu yang disamarkan. Tautan **Kelola Master** berada di samping selector. Tombol **Upload Dokumen** pada tab Kartu Kredit membuka form yang sama dengan jenis Kartu Kredit terpilih. Status parsing dan hasil validasi kartu tersedia di detail dokumen. Pengunggah mengajukan review, reviewer memeriksa, dan approver independen menyetujui sesuai hak perusahaan dan Approval Matrix.
6. Untuk Gmail, siapkan koneksi read-only melalui Email Inbox. Hubungkan mailbox existing ke kartu dari tab Dokumen Kartu Kredit. Akun bank yang menjadi jangkar mailbox dan kartu wajib satu perusahaan, environment, dan sumber. Lampiran dengan kartu ambigu dilewati dan tercatat di histori, sehingga operator dapat mengambil dokumen yang telah dimasking dan memilih kartu secara manual.

MySQL FAROS lokal menggunakan port 3306. Dua migrasi sudah dijalankan pada database local dan testing. Untuk instalasi lain, jalankan `php artisan migrate` dengan akun migrasi yang berhak membuat trigger. Pada server dengan binary logging, gunakan prosedur admin MySQL untuk migrasi trigger sesuai konfigurasi server. Jalankan `php artisan serve --host=127.0.0.1 --port=8871` dari folder faros-app. Konfigurasi ClamAV sebelum menerima berkas riil. Worker existing melayani antrean `parsing` dan `email` sesuai proses yang diaktifkan pada instalasi. Periksa `php artisan faros:intake:health --scanner-check --json`.

## Arsitektur dan perubahan

| Bagian | Implementasi |
|---|---|
| Registry dan layout | `config/faros.php`, `WorkspaceController`, shell V3, toolbar, dan ikon `database` existing. Tab master dibaca dari registry, dan enam tab rekening koran mempertahankan route/query lama. |
| Master | `MasterDataController`, `Bank`, `CreditCardAccount`, relasi `BankAccount::bank`. Blade V3 menggunakan card, control tables, status pill, ikon tab, form registrasi rekening, dan lookup GL yang sama. |
| Dokumen | `CreditCardDocumentController`, `CreditCardDocuments`, `CreditCardParser`, `CreditCardStatement`, job `ParseCreditCardDocument`, dan Blade detail. |
| Reuse | `FileValidator`, `MalwareScanner`, `SourceExtractor` (termasuk Native OCR bila tersedia), `Decimal`, `AuditTrailService`, `AccessControl`, `ApplyGlobalSource`, worker parsing existing, `GmailFetch`, dan `ApprovalPolicy`. |
| JS | `bank-gl.js` menggunakan lookup existing untuk pemetaan opsional kartu dengan pemeriksaan ulang pada server. Sidebar dan global shell memakai perilaku V3 existing. |
| GET | `/workspace/master-data?tab=Bank`, `?tab=Rekening+Bank`, `?tab=Kartu+Kredit`; `/workspace/statements?tab=Kartu+Kredit` dan parameter `document` untuk detail. |
| POST | `/master-data/bank/{bank?}`, `/master-data/rekening/{account}`, `/master-data/kartu/{card?}`, `/credit-card-documents/upload`, `/credit-card-documents/mailbox/{mailbox}`, dan `/credit-card-documents/{document}/{action}`. |
| Izin | `master_bank.view/manage` bersifat global. `credit_card.master.view/manage`, `credit_card.statement.view/upload/review/approve` mengikuti grant perusahaan. Approval memerlukan grant persetujuan. `admin.companies` tetap mengelola rekening bank. |
| Approval Matrix | Tipe `credit_card_statement` menerapkan scope dan ambang berdasarkan nilai absolut saldo tagihan. Policy terpublikasi diikat ke dokumen. Bukti setiap perubahan state dan identitas reviewer diverifikasi. |
| Rollback | Pulihkan hanya hunks navigasi/fitur yang terkait bila diperlukan. Simpan tabel dan riwayat bukti yang sudah terpakai. Migrasi dokumen sengaja menolak penghapusan riwayat. |

## Tabel dan relasi

| Tabel | Isi dan relasi |
|---|---|
| `banks` | Kode, nama, status, dan timestamp. Menjadi induk untuk rekening dan kartu. |
| `bank_accounts` | FK `bank_id` nullable. ID, mapping GL, company, source, nomor terenkripsi, dan fingerprint lama dipertahankan. |
| `credit_card_accounts` | FK bank, company, sumber SAP opsional; environment, alias, empat digit terakhir, currency, GL opsional, status, versi. |
| `credit_card_statements` | FK kartu, bank, company, SAP; versi sumber, issuer dan last four pada waktu intake, checksum file, asal, bukti ekstraksi terenkripsi, periode, tanggal cetak/jatuh tempo, subtotal dan saldo, isu, status, versi, aktor, bukti audit. |
| `credit_card_parse_runs` | Log antrean dan hasil per dokumen, dengan aktor dan kode kegagalan. |
| `credit_card_transactions` | Rincian dan lokasi baris/halaman dokumen kartu. Nominal DECIMAL(20,4). |
| `approved_credit_card_snapshots` | Bukti publikasi, checksum konten, pemberi persetujuan, waktu dan referensi audit. Trigger melindungi snapshot serta detail approved. |
| `approval_policy_bindings` | FK tipe subjek baru, dengan constraint bahwa satu binding hanya untuk satu jenis subjek. |
| `mailbox_connections`, `mail_fetch_runs` | Target kartu opsional dan discriminator tipe dokumen. Default tetap rekening koran. |

Transaksi kartu mengikuti relasi kartu → dokumen → rincian → snapshot. Bank Matching dan Bank-to-GL tetap membaca tabel transaksi bank existing.

## Format yang didukung

Parser menerima CSV UTF-8 dengan delimiter koma, worksheet pertama XLSX, atau PDF dengan baris `key: value` dan detail yang dipisahkan `|`. PDF scan melewati ekstraksi OCR existing bila dibutuhkan. Gunakan tanggal ISO dan desimal bertitik tanpa pemisah ribuan. Empat digit terakhir di XLSX perlu format teks agar angka nol di depan tetap ada. Contoh sintetis CSV berikut menunjukkan skema yang sama untuk ketiga format.

```csv
issuer,SAMPLE
card_last_four,0073
currency,IDR
period_start,2026-11-01
period_end,2026-11-30
printed_at,2026-11-30
due_at,2026-12-15
previous_balance,100.0000
total_payment,30.0000
total_purchase,50.0000
statement_balance,120.0000
transaction_date,posting_date,description,reference,type,amount,currency
2026-11-08,,Belanja contoh,REF1,purchase,50.0000,IDR
2026-11-10,,Pembayaran contoh,REF2,payment,30.0000,IDR
```

Pembayaran dan refund mengurangi kewajiban. Pembelian, biaya, bunga, cicilan periode ini, dan tarik tunai dapat menambah kewajiban. Adjustment memakai tanda yang dibuktikan sumber. Nilai yang tidak terbaca tetap null. Jenis transaksi yang belum jelas dapat dikoreksi pada detail oleh maker. Koreksi dihitung ulang terhadap saldo sumber. Perbaiki atau susun ulang berkas sumber bila header/nominal belum dapat dibaca. Format bank yang berbeda masih perlu pemetaan ke template atau sampel aman untuk pengembangan parser.

## Kontrol data dan operasional

Pemindaian dan ekstraksi awal berjalan pada file unggahan sementara. Berkas yang kotor, tidak terbaca, berisi pola nomor kartu lengkap atau label data kartu sensitif, atau tidak sesuai identitas diblokir. FAROS menyimpan checksum berkas asli dan bukti ekstraksi yang disaring serta terenkripsi. File mentah, output OCR mentah, dan nama file tidak disalin ke penyimpanan permanen modul kartu. Antrean memproses bukti scan yang sudah ditandatangani dan memisahkan status parsing, validasi, dan approval. Data approval bersifat append only.

Duplikat byte untuk kartu yang sama dikembalikan ke dokumen existing. File yang sama untuk kartu berbeda dalam satu namespace ditahan. Dokumen berbeda pada periode sama dapat diperiksa, tetapi approval periode yang menumpuk ditahan. Penggantian snapshot approved karena revisi resmi membutuhkan pengembangan kebijakan revisi. Pada Gmail, pemilihan otomatis hanya berlaku untuk mailbox dengan tujuan kartu eksplisit dan kandidat tunggal. Isi lampiran yang ambigu tetap di mailbox untuk ditangani manual.

Bukti lapangan masih memerlukan ClamAV, mailbox OAuth, dan sampel format penerbit yang aman. ClamAV dan worker intake belum dikonfigurasi pada server lokal saat pemeriksaan. Integrasi SAP live, dokumen riil, OCR Windows, dan Gmail live belum diverifikasi. Pengujian format memakai file sintetis, termasuk PDF teks dan XLSX. Preview berkas mentah dan pemetaan kolom arbitrer belum tersedia di workspace kartu.

## Verifikasi

- Tiga tes fitur Master Data/Kartu Kredit dan satu tes format sintetis mencakup urutan sidebar, hak akses, CRUD, bank-account linkage, checksum, scanner fail closed, PAN, koreksi, validasi saldo, approval, bukti immutable, dan pemisahan ledger.
- Putaran regresi gabungan menjalankan 219 tes dengan 2.251 asersi dan tanpa kegagalan. Tiga tes ClamAV nyata dilewati karena scanner lokal belum dikonfigurasi. Cakupan termasuk Dokumen Bank, Gmail, intake, parsing, RBAC, Global Source, Approval Matrix, Bank Matching, Bank-to-GL, AR/AP, Working Capital, SAP, dan Dashboard. Pemeriksaan Blade, route, migrasi, audit lokal, dan Pint pada file PHP baru selesai.
- Putaran akhir 4 tes dengan 71 asersi lulus, termasuk penolakan file yang sama pada kartu berbeda dan routing Gmail dengan kandidat ambigu. Tes Gmail memakai respons tiruan dari provider.
- Verifikasi desktop Chrome dilakukan dengan akun konfigurasi lokal dan tanpa data perusahaan. Dua screenshot terdapat pada [1366 × 768](../../evidence/master-data-credit-card/2026-12-09/master-data-1366x768.png) dan [1920 × 1080](../../evidence/master-data-credit-card/2026-12-09/master-data-1920x1080.png).
