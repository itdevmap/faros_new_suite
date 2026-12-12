> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Discovery Rekening dan Kartu Kredit dari CoA SAP

## Cakupan

Sesudah audit awal, enam kemampuan diimplementasikan dalam Master Data dan jalur publikasi snapshot SAP. Pengambilan CoA existing tetap menggunakan ChartOfAccounts yang dipaginasi dari Service Layer. Discovery memeriksa manifest, hash baris dan bundel, tanda tangan audit, versi sumber, dan kelengkapan run. Discovery membaca proyeksi CoA lokal dan memilih publikasi CoA terakhir yang sesuai dengan sumber. Sinkronisasi objek lain tidak menggantikan CoA yang digunakan untuk discovery.

| Capability | Sebelum | Sesudah | Bukti |
|---|---|---|---|
| Bank Name Detection | NOT IMPLEMENTED | IMPLEMENTED & TESTED | SapCoaAccount::bankTerms dan classify, SapCoaAccountTest |
| Credit Card Detection | PARTIAL, mapping manual memakai aturan Bank GL | IMPLEMENTED & TESTED | SapCoaAccount::eligible, mode kartu SapBankGl, SapAccountDiscoveryTest |
| Account Number Extraction | NOT IMPLEMENTED | IMPLEMENTED & TESTED | SapCoaAccount::bankNumber dan cardLastFour, SapCoaAccountTest |
| Automatic Account Creation | NOT IMPLEMENTED, form manual tersedia | IMPLEMENTED & TESTED | SapAccountDiscovery::evaluate, StatementIntake, CreditCardAccounts |
| Automatic CoA Mapping | PARTIAL, mapping manual tervalidasi | IMPLEMENTED & TESTED | SapAccountDiscovery::evaluate dan conflict, SapAccountDiscoveryConcurrencyTest |
| Post-Sync Account Discovery | NOT IMPLEMENTED | IMPLEMENTED & TESTED | SapSync::execute dan DiscoverSapAccounts |

## Alur

```mermaid
flowchart TD
    SAP["SAP read-only: GET ChartOfAccounts"] --> Sync["SapSync: hasil lengkap dan audit tanda tangan"]
    Sync --> S["Commit snapshot immutable"]
    S --> J["DiscoverSapAccounts di antrean sap"]
    M["Master Data → Sinkronisasi dari CoA"] --> D["SapAccountDiscovery"]
    J --> D
    D --> E["Verifikasi snapshot, sumber, kelengkapan, dan izin"]
    E --> C["Klasifikasi CoA dan identitas menggunakan Master Bank aktif"]
    C --> P["Pratinjau: rencana dan alasan tersamar"]
    C --> L["Simpan: kunci master dan sumber, periksa konflik"]
    L --> R["Register atau petakan master existing melalui aturan FAROS"]
    L --> A["Ringkasan audit dan kandidat review"]
    R --> A
```

## Aturan

- Master Bank aktif memasok kode dan nama. Pencocokan memakai token utuh, huruf kecil Unicode, dan pemisah yang dinormalisasi. Satu bank harus cocok secara unik. Perubahan nama bank dapat diuji kembali dari snapshot existing lewat pratinjau.
- Pengecualian nama biaya, bunga, pinjaman, clearing, pendapatan, dan suspense berjalan sebelum klasifikasi kartu. Kata kunci kartu dapat diatur dalam konfig SAP. Default memakai Kartu Kredit dan Credit Card. Tidak ada daftar alias tambahan karena kode dan nama mencakup fixture yang diperlukan. Untuk variasi seperti CIMB, Master Bank dapat memakai kode CIMB dan nama CIMB Niaga.
- Nomor rekening berupa satu token numerik yang masuk akal berdasarkan label dan bentuknya. Leading zero dipertahankan. Referensi cabang, tanggal, nomor tersamar, beberapa angka, dan identitas yang menyerupai Code atau FormatCode masuk review. Nomor rekening lengkap tidak dibawa ke hasil discovery, event audit, atau form kandidat.
- Kartu memerlukan indikasi kategori liabilitas yang eksplisit, flag aktif dan tidak beku, bukti mata uang, dan label empat digit terakhir yang eksplisit atau format tersamar yang menyatakan empat digit terakhir. Empat angka tanpa penanda dan beberapa kandidat kartu yang sama masuk review. Flag CashAccount tetap wajib bagi rekening bank. Selector kartu manual juga mendukung mapping kas lama yang masih memenuhi aturan kompatibilitas.
- Discovery menyimpan empat digit kartu saja. Respons sumber CoA mentah tetap berada dalam bukti SAP terenkripsi sesuai aturan snapshot existing.
- Mapping memakai Code internal, scope perusahaan, sumber, environment Testing, CompanyDB, dan versi snapshot. Mata uang ## masuk review. Rekening manual yang masih aktif, identitasnya sama, dan belum dipetakan dapat menerima mapping tanpa berganti ID maupun asal pembuatan. Master yang nonaktif atau berkonflik masuk review. Empat digit saja tidak cukup untuk memetakan ulang kartu existing yang GL-nya kosong.
- Pemrosesan satu sumber diserialisasi melalui transaksi dan lock baris sumber. Manual create bank memakai lock yang sama ketika menyimpan mapping. Identitas bank menggunakan HMAC dan unique index existing. Dua klaim atas identitas atau GL dalam satu CoA tidak dipilih berdasarkan urutan.
- Job dijadwalkan setelah commit pada antrean sap. Job memakai identitas peminta sync dan memerlukan izin sync perusahaan, admin.companies, serta sap.connection.manage. Hak credit_card.master.manage dan grant perusahaan diperiksa secara terpisah. Manual discovery memakai dua izin konfigurasi, sumber yang dipilih di workspace, dan grant kartu untuk mutasi kartu. Job gagal dapat diproses kembali secara independen. Bila snapshot job telah digantikan, gunakan snapshot CoA terakhir dari tombol manual.

## Panduan penggunaan

1. Buka **Master Data → Rekening Bank** atau **Master Data → Kartu Kredit** dan pilih sumber Testing yang relevan.
2. Klik **Sinkronisasi dari CoA**, pilih sumber, lalu pilih **Pratinjau**. Ringkasan menampilkan jumlah yang bisa dibuat, dipetakan, sudah ada, perlu dilengkapi, dilewati, dan gagal.
3. Buka **Lihat kandidat**. Tautan **Lengkapi manual** membuka form existing berisi scope, bank, dan GL yang boleh diprefill. Isi data yang masih kosong berdasarkan sumber yang dapat diverifikasi. Konflik mapping tetap menunggu resolusi manual.
4. Gunakan **Sinkronisasi** untuk menyimpan kandidat lengkap dari snapshot yang valid. Ulangi pratinjau setelah memperbaiki Master Bank atau mendapat data identitas yang lebih lengkap. Tabel master menampilkan **SAP Auto** atau **Manual**.

## Data, audit, dan rollback

| Tabel | Perubahan |
|---|---|
| bank_accounts | discovered_from_sap BOOLEAN NOT NULL DEFAULT FALSE. Identitas tersimpan terenkripsi, account_hash tetap unik per scope existing. |
| credit_card_accounts | discovered_from_sap BOOLEAN NOT NULL DEFAULT FALSE. last_four tetap empat digit, nama otomatis berasal dari Master Bank. |
| audit_events | Catatan registrasi, mapping, dan ringkasan discovery mereferensikan ID master, sumber, versi, snapshot, dan jumlah. |
| sap_snapshots / sap_snapshot_rows | Sumber bukti immutable, dibaca saja oleh discovery. |

Bank dan kartu tetap merujuk ke Master Bank, Company, dan sumber SAP melalui relasi existing. Snapshot dibuktikan oleh audit dan dipakai untuk menautkan alasan penciptaan atau mapping. Kandidat review dibentuk kembali saat pratinjau dan ditampilkan dalam halaman berisi 25 hasil tersamar. Snapshot CoA lama tetap utuh bila discovery gagal. Kegagalan tulis dan konflik izin membatalkan transaksi master.

Rollback runtime dapat dilakukan dengan mengembalikan delta fitur setelah rollout yang diotorisasi. Simpan master yang sudah dibuat, mapping, dan histori audit. Migrasi menambah dua kolom marker asal. Jika kolom dihapus melalui rollback schema, status asal SAP Auto hilang dari tampilan, sementara peristiwa audit tetap menyimpan jejaknya.

## Verifikasi

- MySQL lokal di port 3306 dengan schema pengujian yang dijaga oleh TestDatabaseGuard. Migrasi marker berhasil di schema Testing. Tidak ada migrasi, backfill, sinkronisasi, atau restart worker operasional pada pengerjaan ini.
- Pengujian fokus mencakup selector kartu liabilitas, data tersamar, pembuatan, mapping existing, status nonaktif, scope, menjaga histori dokumen, publish setelah commit, retry, dan dua subprocess MySQL yang mencoba membuat rekening yang sama.
- Hasil akhir pada `faros_phase01_testing` adalah **142 tes lulus dengan 1.460 asersi**, termasuk **32 tes discovery** dan regresi SAP, Master Data, Intake, Global Source, serta Rekonsiliasi Bank. Dua tes tentang akun runtime CRUD dan bootstrap admin awal lulus terpisah di `faros_stabilization_testing` dengan **16 asersi**.
- Lima regresi HTTP 500 pada percobaan sebelumnya berasal dari migrasi scope Gmail yang belum diterapkan pada schema Testing. Percobaan akhir lulus setelah schema Testing diselaraskan. Pemeriksaan route, kompilasi Blade, lint PHP dan JavaScript, serta Pint pada file PHP baru juga lulus.
- HTTP SAP memakai fake dan preventStrayRequests. Jumlah request terukur tetap tiga ketika sync satu halaman memakai login, CoA, dan logout. Job discovery menggunakan snapshot lokal.
- Bukti UI menggunakan HTML Laravel dari hasil tes sintetis dan aset aplikasi yang disajikan melalui loopback. Modal desktop diperiksa secara visual. Pemeriksaan browser mobile belum terverifikasi. [Modal kandidat desktop](../../evidence/coa-discovery/review-desktop.png).
- Ketersediaan kategori liabilitas yang dapat dipakai di SAP aktual, penamaan rekening bank, worker operasional, dan rollout Production masih perlu verifikasi terotorisasi. Untuk rollout, jalankan migrasi dengan akun migrator, deploy dan reload worker SAP sesuai prosedur, lalu tinjau pratinjau pada sumber Testing yang diotorisasi. Snapshot yang ada dapat diproses melalui tombol manual setelah otorisasi backfill.

## Ringkasan diff

- Service baru menangani aturan CoA, discovery per sumber, dan penyimpanan kartu bersama alur manual. File utama berada di `faros-app/app/Services/Sap/SapCoaAccount.php`, `SapAccountDiscovery.php`, dan `faros-app/app/Services/Intake/CreditCardAccounts.php`.
- Integrasi memakai job `DiscoverSapAccounts.php`, handler `AccountDiscoveryController.php`, dan route POST `master-data/coa-discovery`. Hunk existing menyambungkan `SapSync`, `SnapshotEvidence`, `SapBankGl`, `StatementIntake`, `IntakeController`, `MasterDataController`, dan `ApplyGlobalSource`.
- UI memakai `coa-discovery.blade.php` dan hunk di `master-data.blade.php`, `bank-master.blade.php`, `bank-account-form.blade.php`, dan `public/js/bank-gl.js`. Kata kunci kartu berada di `config/sap.php`.
- Migrasi `2026_12_10_000001_add_sap_discovery_origin_to_account_masters.php` menambah penanda pada dua tabel. Tes baru memakai `SapCoaAccountTest`, `SapAccountDiscoveryTest`, dan `SapAccountDiscoveryConcurrencyTest`. Hunk lain yang sudah ada di working tree dipertahankan.
