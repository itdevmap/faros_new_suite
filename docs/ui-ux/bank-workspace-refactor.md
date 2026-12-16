# Refactoring workspace Rekonsiliasi Bank

10 Desember 2026

Per 16 Desember 2026, workspace memakai empat tab. Lihat [panduan Rekonsiliasi Bank](../modules/bank-reconciliation.md) untuk penempatan Transfer dan navigasi aktif.

## Cakupan

Enam tab `/workspace/bank` menggunakan header modul dan navigasi yang sama. Perubahan mencakup Blade, CSS, pemilihan view, serta query baca untuk daftar tugas dan opsi filter. Approval, matching, confidence, allocation, alur transfer, perhitungan finansial, SAP, schema dan route publik memakai jalur yang sebelumnya digunakan. QA memakai schema stabilisasi yang sudah tersedia.

## Penyebab

- `bank.blade.php` merender header, ringkasan Matching, lalu navigasi. `bank-command-center.blade.php` merender `v2.header`, yang menempatkan navigasi langsung setelah judul. Kedua sumber navigasi memakai konvensi ikon yang berbeda. Tampilan Matching V2 juga menarik header kedua itu.
- `BankReconciliationController::page` mengarahkan Command Center dan Selisih & Issue melalui `BankMatchingController::center`. Kedua tab sebelumnya memakai view yang sama dan hanya menukar active state. Keduanya menampilkan monitoring rekening, antrean tugas, filter tugas, tren dan riwayat. URL, nama route dan otorisasi berada di jalur yang tepat. Pemilihan view saat data siap menyamakan kedua fungsi.
- Pada fixture desktop 1440 px, posisi atas nav sebelum refactoring diukur pada 134 px untuk Command Center dan Selisih & Issue, serta 278 px untuk halaman dengan ringkasan di atas nav. Pada 390 px, posisi yang sama berada pada 127 dan 652 px. Variasi berasal dari urutan render, bukan dari algoritme atau hasil matching.
- Filter perusahaan, rekening, bank dan periode sebelumnya bercampur dengan filter tugas. Rincian task beserta assignee dihitung sekalipun user sedang melihat monitoring. Dashboard Financial Command Center masih memakai view sebelumnya karena termasuk workspace Dashboard.

## Implementasi

| Komponen | Sebelum | Sesudah |
|---|---|---|
| Layout dan tab | Dua markup header/nav dengan urutan berbeda | Satu `layouts/bank-workspace.blade.php` di atas layout global FAROS. Enam tab satu baris berikut ikon registry. Tab dapat digulir di mobile. |
| Matching | Ringkasan mendahului tab. Fallback manual punya panel tips permanen | Ringkasan matched, review, unmatched, dan selisih Bank-to-GL di bawah tab. Workbench, candidate evidence, filter, confidence dan alokasi tetap tersedia. Grid fallback manual memakai dua kolom di desktop agar mutasi dan kandidat mendapat ruang. |
| Command Center | Monitoring rekening dan antrean issue dalam satu halaman | Enam KPI dari projection dan readiness existing. Tabel menampilkan statement, coverage SAP dan progres matched per rekening. Angka progres menggunakan status matched; finalisasi dan pending approval ditampilkan terpisah. Ada ringkasan tugas dengan tautan. |
| Selisih & Issue | Tampilan sama dengan Command Center | Tabel tugas yang sudah tercatat dengan tanggal, rekening, referensi, alasan, nominal Bank, status, prioritas dan aksi. Detail memakai dialog native dan handler existing. Tautan ke Matching membuka bukti dan approval, sementara Bank-to-GL menyediakan pembanding SAP pada basis yang sesuai. |
| Transfer | Form transfer berbagi ringkasan Matching | Form transfer dengan navigasi seragam. Riwayat dapat dibuka. Input, validasi dan aksi draft tetap tersedia. |
| Bank-to-GL | Perbandingan GL berada setelah ringkasan Matching umum | Navigasi seragam dan panel perbandingan yang sudah ada. Saldo opening/closing dibedakan dari mutasi neto dan detail per periode. |
| Laporan | Riwayat dan teks penjelasan umum | Riwayat tetap ditampilkan. Shortcut menuju laporan Bank meneruskan perusahaan, rekening, sumber, mata uang dan periode jika akses report diizinkan. Capture dan ekspor memakai Report Center. |

### Data dan akses

- Command Center memakai agregat `BankMonitoringProjection` dan `StatementCoverage`. Status rekening dibaca dalam grant dan sumber global. Nol berarti nol pada data yang tersedia. Periode tanpa mutasi menampilkan keadaan kosong dan periode statement yang tersedia bila ada. Bukti receipts yang gagal diverifikasi ditandai. Progress rekening tanpa mutasi tidak dihitung.
- Selisih & Issue hanya memuat `ReconciliationTask` existing. Filter meliputi perusahaan, bank, rekening, periode, alasan, state, prioritas, penanggung jawab, tipe kandidat, nominal, usia, referensi tepat dan awalan ID. Referensi menggunakan HMAC yang sudah disimpan pada mutasi. Query transaksi untuk setiap halaman tugas dilakukan per kumpulan dan tetap dalam scope yang sama. UI tidak membuat task dari unmatched, menjumlahkan selisih lintas sumber, atau mengisi nominal SAP saat tidak ada pembanding tunggal.
- Bentuk data, permission task, pemeriksaan audit dan server actions tetap dilayani `/bank/tasks/{task}/{action}`. Nominal SAP dan selisih dijelaskan di evidence Matching atau Bank-to-GL. Detail task dapat dibuka lewat dialog tanpa mengalihkan pengguna dari antrean. Command Center memakai count antrean yang sudah tersedia dan melewati query detail tugas serta assignee.
- Cakupan snapshot, kasus, dan data Bank-to-GL masih diperiksa server. URL tab meneruskan rekening, snapshot dan periode yang diberikan. Perubahan filter tertentu meminta provider menentukan ulang pilihan yang valid. Route Dashboard mempertahankan view monitoring sebelumnya.

### Perubahan teknis

- Layout dan gaya modul baru berada di `layouts/bank-workspace.blade.php` serta `public/css/bank-workspace.css`. View `bank.blade.php` dan `bank-matching-v2.blade.php` memakai layout ini. Markup nav Bank duplikat di `v2/header.blade.php` serta card tips statis fallback dihapus. CSS global, sidebar, framework dan JavaScript global tidak diedit.
- `BankMatchingController` memilih `bank-monitoring.blade.php`, `bank-issues.blade.php` atau view Dashboard existing. `bank-center-filters.blade.php` memuat filter bersama dan kontrol khusus issue. `bank-blocked.blade.php` tetap menampilkan nav pada respons 409 di modul Bank. File lama tetap dipakai sesuai peran, tanpa penghapusan file.
- `BankCommandCenter` membedakan data baca halaman monitoring dan detail task. `BankV3Test` memeriksa posisi markup, pemisahan halaman, tautan dan pencarian terscope. `UiReverificationTest` memperbarui ekspektasi view.
- Rollback cukup mengembalikan delta controller, Blade, CSS dan ekspektasi tes dalam scope refactoring. Tidak ada migrasi, backfill, atau rollback data untuk perubahan UI ini.

## Verifikasi

| Pemeriksaan | Ekspektasi | Hasil | Status | Bukti |
|---|---|---|---|---|
| Shared layout dan nav | Satu header modul, satu nav, enam ikon dan tab aktif tepat | Seluruh 42 keadaan Chrome memenuhi struktur workspace dan active state | PASS | [Matriks browser](../evidence/bank-workspace-refactor/after-browser-results.json) |
| Posisi nav | Sama antar-tab dan muncul sebelum summary | Y 122 px di semua ukuran desktop yang diuji, Y 115 px di 390 px untuk seluruh tab | PASS | [Matriks sebelum](../evidence/bank-workspace-refactor/before-browser-results.json) · [Sesudah](../evidence/bank-workspace-refactor/after-browser-results.json) |
| Matching | Mutasi, kandidat, alokasi dan approval tersedia | Workbench, pemilihan/alokasi dokumen, handoff dan reversal diperiksa melalui regresi Laravel | PASS | `BankV3Test`, `BankMultipleAllocationTest`, `BankDocumentHandoffTest`, `BankReconciliationCompletionTest` |
| Command Center | KPI dan monitoring rekening | Tabel akun dan filter tersedia. Form tindakan tugas tidak dirender pada tab ini | PASS | Chrome dan `BankV3Test` |
| Selisih & Issue | Tabel exception dan dialog | Pencarian issue positif/negatif dan buka-tutup dialog diverifikasi, dengan route dan field versi tindakan existing | PASS | Chrome dan `BankV3Test` |
| Header dan responsive | Tiap header satu baris, tab tersedia, tanpa overflow body | 42 keadaan lulus. Tab terakhir dapat dijangkau dengan scroll lokal. Tidak ada exception JavaScript pada replay | PASS | [Matriks browser](../evidence/bank-workspace-refactor/after-browser-results.json) |
| Source dan otorisasi | Account, snapshot, period, global source dan guard tetap berlaku | Navigasi klik Chrome mempertahankan parameter. Tes HTTP meliputi sumber, pengguna tanpa izin dan guard kasus | PASS | Chrome, `UiReverificationTest`, `BankV3Test` |
| Transfer dan Bank-to-GL | Basis dan validasi existing berjalan | Regresi transfer, saldo, selisih, dan GL evidence diuji di QA. Tidak ada perubahan service perhitungan | PASS | `BankTransferPhase06Test`, `BankGlAnalysisTest`, `BankWorkspaceSummaryTest` |
| Laporan, XLSX dan print | Laporan dapat dibuka dan ekspor terotorisasi | Workspace Bank dan Report Center dirender. Tes XLSX dan print serta penolakan akses ekspor berjalan | PASS | `UiReverificationTest`, `ReportCenterRbacTest` |
| Ekspor PDF | HTTP 200 untuk akun berizin | PHP 8.5.11 x86 menghasilkan HTTP 500 di `php-font-lib/BinaryStream::writeUInt32` saat mengemas float di luar integer 32 bit. Perubahan modul ini tidak menyentuh exporter atau pustaka. Runtime PHP 64 bit yang memenuhi requirement aplikasi tidak tersedia secara lokal | FAIL | `ReportCenterRbacTest::test_real_private_pdf_export_preserves_scope` |
| Business logic | Perhitungan, skor, approval dan SAP tetap | Diff pada provider mencakup query baca dan pemilihan view. Regresi finansial terkait berjalan dengan fixture yang sama | PASS | Suite Laravel QA terfokus |
| Operasional produksi | UAT finansial live | Pengujian memakai QA dan render sintetis | NOT VERIFIED | Batas cakupan |

Regresi akhir pada MySQL QA lulus **80 tes dan 1.652 asersi**, dengan skenario PDF x86 yang sudah diperiksa terpisah dikecualikan. Render enam tab pada schema QA E2E lulus **1 tes dan 10 asersi**. Kompilasi Blade dalam direktori sementara dan lint PHP lulus. Percobaan awal suite laporan mencatat satu kegagalan PDF. Fixture ringkasan Bank memakai direktori runtime di storage QA sementara pada percobaan akhir.

### Bukti browser

Chrome 158 menguji enam render Laravel pada 1920 × 1080, 1440 × 900, 1366 × 768, 1280 × 720, 1024 × 768, 768 × 1024 dan 390 × 844. HTML berasal dari fixture QA yang hanya memuat data sintetis. Aset aktual dimuat dari loopback. Approval fixture berjalan di transaksi QA dan pemasok SAP disimulasikan. UAT finansial produksi belum dilakukan.

| Tab | Sebelum | Sesudah |
|---|---|---|
| Matching | [Desktop](../evidence/bank-workspace-refactor/before-matching-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-matching-1440.png) |
| Command Center | [Desktop](../evidence/bank-workspace-refactor/before-monitoring-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-monitoring-1440.png) · [Mobile](../evidence/bank-workspace-refactor/after-monitoring-390.png) |
| Transfer | [Desktop](../evidence/bank-workspace-refactor/before-transfer-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-transfer-1440.png) |
| Selisih & Issue | [Desktop](../evidence/bank-workspace-refactor/before-issues-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-issues-1440.png) · [Mobile](../evidence/bank-workspace-refactor/after-issues-390.png) |
| Bank-to-GL | [Desktop](../evidence/bank-workspace-refactor/before-bank-to-gl-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-bank-to-gl-1440.png) |
| Laporan | [Desktop](../evidence/bank-workspace-refactor/before-reports-1440.png) | [Desktop](../evidence/bank-workspace-refactor/after-reports-1440.png) |

[Pengukuran sebelum](../evidence/bank-workspace-refactor/before-browser-results.json) · [Pengukuran sesudah](../evidence/bank-workspace-refactor/after-browser-results.json).
