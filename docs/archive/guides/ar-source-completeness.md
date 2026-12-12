> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Melengkapi data Rekonsiliasi AR

Gunakan FAROS Laravel di http://127.0.0.1:8871. Dari root proyek jalankan `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1`; dari folder faros-app gunakan `..\START_FAROS_APP.ps1`. Startup kini menjalankan worker SAP terpisah dari worker intake dan rekonsiliasi. Jangan menjalankan worker duplikat secara manual.

## Refresh dan analisis otomatis

1. Pilih perusahaan/database Testing pada header dan terapkan konteks global.
2. Buka Rekonsiliasi AR. Pilih cut-off yang memang ingin dianalisis.
3. Buka **Periode, sumber & analisis → Kelengkapan sumber & pemeriksaan otomatis**.
4. Klik **Lengkapi Data AR**. Akun harus mempunyai izin ar.reconcile dan sap.sync.execute untuk perusahaan tersebut.
5. Sistem mengantrekan pembacaan SAP:aktivitas 90 hari sampai cut-off, invoice lama yang masih terbuka, Credit Memo, Down Payment dan dokumen referensi. Lihat progres aktual pada Riwayat SAP Sync. Hasil sementara tidak diterbitkan.
6. Setelah sync selesai, analisis AR berjalan otomatis. Halaman yang sedang menunggu melakukan refresh terbatas; setelah batas waktu tampilan berakhir, gunakan tombol muat ulang. Anda tidak perlu mencocokkan ulang setiap aplikasi native SAP yang sudah terbukti.

Halaman biasa memakai cache FAROS yang ditandatangani, bukan request SAP per baris. Jangan mengulangi refresh saat run sebelumnya masih aktif. Gagal karena perubahan sumber/timeout/resource limit tetap mempunyai riwayat; lakukan retry terkontrol, bukan membuat angka asumsi.

## Membaca hasil

**Saldo & aging:SAP saat snapshot** adalah saldo native invoice pada tanggal ekstraksi, untuk dokumen bertanggal sampai cut-off yang dipilih. Invoice lama yang terbuka kini ikut ditelusuri. Invoice setelah cut-off, saldo awal JE, kredit/pembayaran on-account di luar cakupan dan semua ledger perusahaan tidak otomatis termasuk. Saldo invoice bukan total net customer-ledger SAP. IP/CM tidak dikurangi ulang dari PaidToDate.

**Terbukti pada cut-off** adalah hasil aplikasi pembayaran/credit/IR yang dapat dibuktikan secara historis. Angka native saat ekstraksi tidak dipakai untuk menyatakan cut-off lama sudah terverifikasi. SAP CLOSED, FAROS MATCHED dan approval adalah status berbeda.

Matched berasal dari bukti native yang cukup. Menunggu Data SAP adalah pekerjaan kelengkapan sumber oleh sistem. Perlu Review/Selisih adalah pengecualian bisnis, termasuk pembatalan dan konflik nilai jurnal. Jangan mengubah status hanya agar jumlah matched bertambah.

Incoming Payments di halaman AR hanya pembayaran customer. Penerimaan bertipe akun G/L dan supplier tetap tersimpan pada sumber SAP tetapi dikeluarkan dari KPI pembayaran customer. Subtotal sisa aplikasi yang diketahui diberi label subtotal bila masih ada bukti residual/cancellation/IR yang belum lengkap; nilai tidak diketahui bukan nol. Pembayaran dibatalkan tetap terlihat untuk pemeriksaan historis dan tidak menjadi uang yang bisa dialokasikan.

Aging memakai due date terhadap tanggal basis yang ditampilkan. Day 0 berarti jatuh tempo pada tanggal basis, belum overdue. DueSoon adalah1–7hari sesudah tanggal basis dan sudah termasuk NotYetDue. Klik bucket, daftar Outstanding atau jadwal untuk membuka dokumen terkait. Jadwal tagihan 4 minggu bukan jaminan penerimaan kas dan bukan budget yang disetujui.

## Laporan pembanding SAP

Laporan resmi SAP belum disediakan pada saat delivery. Alat pembanding sudah tersedia untuk **baris open invoice** dalam basis ekstraksi yang sama; alat ini tidak mengesahkan GL, aging seluruh customer-ledger atau UAT Accounting.

Siapkan JSON dari laporan SAP yang sah:company_id dan sap_data_source_id berupa angka, environment, company_db, currency, as_of sama dengan tanggal ekstraksi, basis tepat `SAP_OPEN_INVOICE_ROWS`, serta rows berisi DocEntry,ObjectType 13,open decimal positif tanpa pemisah ribuan. Gunakan identitas DocEntry/ObjectType; jangan mengandalkan DocNum. Sertakan seluruh open invoice pada cakupan yang hendak dibandingkan, bukan sekadar menyesuaikan total. Native currency tidak boleh dicampur. Historical report18November tidak dapat dibandingkan dengan PaidToDate ekstraksi21November seolah tanggalnya sama.

Jalankan dari root proyek:

```powershell
php .\scripts\ar-compare-sap-report.php <analysis-uuid> "C:\lokasi\laporan-sap.json" <actor-id>
```

Aktor harus berhak melihat AR sumber tersebut. Hasil SCOPED_MATCH hanya berarti baris invoice dalam cakupan cocok. DIFFERENCE menunjukkan identitas/nilai tidak cocok; SOURCE_INCOMPLETE menunjukkan sumber masih unknown. Salah perusahaan, database, mata uang, tanggal, ObjectType atau DocEntry duplikat ditolak. Hasil rinci disimpan terenkripsi di storage privat per schema dan checksum-nya diaudit. Jangan mengirim kredensial SAP pada file laporan.

## Status delivery aktual

SMA Testing memakai snapshot21November2026 pukul23:42:43WIB, dokumen bertanggal sampai18November.250 open invoice/Rp1.881.500.251,94,120 overdue/Rp709.779.031,28,14 Due Soon.631 invoice FAROS matched otomatis.217 receipt akun dan6 supplier dikeluarkan dari AR.19 residual masih belum terverifikasi:17 cancellation dan2 relasi non-invoice. Angka dan tanggal ini adalah bukti delivery; gunakan hasil refresh terbaru untuk operasional berikutnya.

541 saldo historis masih belum terbukti pada populasi 1.172 invoice yang diperluas; pada 926 invoice lama, matched naik 530→531 dan tidak ada saldo historis yang sebelumnya diketahui menjadi unknown. Kenaikan jumlah unknown keseluruhan mencakup tambahan dokumen lama; jangan membandingkan dua populasi berbeda tanpa memperhatikan cakupan.12 perusahaan lain, laporan SAP historis dan UAT Accounting tetap menunggu data yang sedang disiapkan. Gmail tetap menunggu konfigurasi sesuai keputusan sebelumnya.

SAP tetap read-only. Source refresh juga dapat memicu otomasi Bank existing sesuai kebijakan yang sudah Anda setujui; pada delivery ini terjadi 2 match Bank tambahan. Tidak ada posting ke SAP atau pembuatan forecast/claim AR baru.
