# Dashboard dan Temuan: pembacaan langsung

Delivery lokal 24 Desember 2026. [Scope, acceptance dan rollback](plan.md).

## Implementasi

- `InlineDisplayRead` membatasi mode pembacaan pada request terkait, mendukung scope bersarang dan memulihkan state dalam `finally`.
- `ManagementReportController` menerapkan mode ini pada ringkasan Dashboard, status ringkasan dan live Bank Difference. `BankConsolidationController` menerapkannya pada halaman, status dan ekspor. `BankMatchingController` menerapkannya pada Temuan serta dashboard monitoring bank.
- `DashboardDisplayProjection` membangun cache dingin langsung pada mode ini, memakai namespace berbeda dari mode antrean, dan tidak memanggil ensure atau preflight analisis AR/AP. Cache terenkripsi, otorisasi, versi, expiry, limit, lock dan audit tetap digunakan.
- `DashboardDocumentPortfolio` membaca analisis yang sudah tersedia tanpa menjadwalkan analisis baru. Bukti yang belum tersedia tetap null/berstatus sesuai sumber. `BankBalanceOverview` memakai pembacaan saldo per snapshot; `BankWorkspaceProjection` menghitung langsung bila proyeksi yang diperlukan belum tersimpan.
- Temuan memakai `displayInvoiceLinks` langsung dengan `deferEvidence=false` dan `cacheOnly=false`. Halaman tidak lagi bergantung pada penanda atau error job `WarmBankIssueEvidence`. Filter, pagination, respons parsial, batas periode, scope perusahaan/sumber dan penelusuran invoice dipertahankan.
- Job dan runtime existing tetap tersedia untuk pekerjaan lama dan proses lainnya. Tidak ada penghapusan antrean, perubahan alokasi, approval, rematch, migrasi atau perubahan `.env` aktual.

## Verifikasi

QA memakai PHP 8.5.12 dan runner terjaga pada schema `faros_stabilization_testing`, dengan fixture SAP, dokumen dan scanner. Tes menguji cache dingin/hangat, flag async lama true/false, tidak ada dispatch/ensure pada halaman terkait, polling kartu bank, scope global/izin, cache rusak dan cutoff berbeda, hasil analisis AR/AP bersama, nilai tidak tersedia, Temuan dengan penanda antrean lama, tautan invoice/JE, ekspor dan pembatasan sumber. Hasil akhir: **94 tes, 1.062 assertions lulus**, 0 gagal/error, 4 menit 5,548 detik, memori 88 MiB. Referensi otomatis: [JUnit](phpunit.xml) dan [ringkasan hasil](results.json).

Tes regresi lama disesuaikan dengan perilaku halaman langsung. Uji integritas memakai tabel hasil fisik dan penolakan membership publikasi tersegel; tidak mencoba memutasi logical view lalu mengasumsikan insert tanpa tanda tangan masih diizinkan. Larangan ensure pada tes Temuan dibatasi pada request Temuan; navigasi lanjutan ke Matching/AR/AP diuji dengan konfigurasi QA asal.

Pemeriksaan tambahan: PHP lint pada 13 file PHP delivery lulus; Pint pada helper dan tes baru lulus; kedua route dashboard terdaftar; `view:cache` lulus; seluruh migrasi QA berstatus Ran; tidak ada migrasi baru. FAROS menggunakan aset CSS/JS publik existing dan tidak mempunyai package.json/Vite build pada checkout ini; delivery ini tidak mengubah aset visual.

## Batasan dan deployment

Ini verifikasi HTTP/Blade dan service pada QA, bukan UAT data operasional atau deployment server. Tidak ada worker OS yang dijalankan, proses operasional yang dihentikan, sinkronisasi SAP, transaksi eksternal atau analisis ulang data operasional. Job kompatibilitas yang dieksekusi tes hanya menggunakan fixture QA.

Deploy source backend lengkap, termasuk helper baru, menggunakan prosedur hosting existing. Tidak perlu perubahan `.env`, migrasi atau penghapusan job. Sinkronisasi, intake, matching dan analisis AR/AP tetap membutuhkan proses masing-masing untuk menghasilkan data baru. Request pertama memverifikasi bukti lokal sesuai volume serta batas memori/waktu PHP web; cache mengurangi pembacaan selanjutnya dan tidak mengubah bukti gagal menjadi saldo nol.

Perubahan aset frontend yang sudah ada sebelum delivery dipertahankan. Saat pengerjaan terdapat perubahan terpisah pada `.gitattributes`, fingerprint AR/AP, helper/tes `SourceCodeFingerprint`, serta evidence performa database; perubahan tersebut bukan bagian implementasi workerless dan tidak dikembalikan. Tidak ada commit, push atau deploy oleh delivery ini.
