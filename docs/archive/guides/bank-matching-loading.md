> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Matching: pemuatan dan worker

22 November 2026. Buka **Rekonsiliasi Bank → Matching** setelah Ctrl+F5 untuk memuat JavaScript terbaru. Tidak perlu menghapus cache browser, cookie, session, data import atau hasil rekonsiliasi.

Daftar mutasi dan status rekonsiliasi dapat digunakan ketika bukti Bank-to-GL/dokumen masih disiapkan. Jika cache bukti belum tersedia, kartu selisih menampilkan status persiapan dengan indikator proses; worker melakukan pemeriksaan sumber lengkap di belakang layar. Hasil akan muncul otomatis setelah siap, tanpa memuat ulang seluruh halaman. Nominal yang belum terbukti tetap **Belum tersedia**, bukan nol.

Multiple Allocation menampilkan pemuatan sambil menunggu bukti. **Simpan Draft** tetap nonaktif selama proses atau ketika pemuatan gagal. Setelah siap, centang dokumen seperti biasa. Penggantian sumber/halaman membatalkan penggunaan respons lama; pilihan sumber dan approval tidak diubah oleh persiapan tampilan ini.

Jika proses belum selesai dalam batas percobaan otomatis, gunakan **Coba lagi**. Jika tetap menunggu, administrator perlu memeriksa worker rekonsiliasi dan failed jobs. Jangan klik proses matching baru hanya untuk memperbaiki pemuatan tampilan.

```powershell
cd faros-app
php artisan faros:reconciliation:health --env=local
```

Worker harus sehat, memakai connection `database`, dan mendengarkan `bank_matching,reconciliation_batches`. `START_FAROS_APP.ps1` sudah memiliki pengelolaan worker existing; gunakan startup tersebut bila layanan belum berjalan. Jangan menjalankan worker kedua jika health menunjukkan worker aktif. Job tampilan baru bernama `App\Jobs\WarmBankWorkspaceProjection`, pada queue `reconciliation_batches`; job ini tidak membuat matching run, draft atau approval.

Konfigurasi `FAROS_BANK_ASYNC_DISPLAY` default aktif pada runtime local. Testing teknis dapat mengaktifkannya secara eksplisit; compatibility path synchronous tetap tersedia untuk caller lama. Connection `sync` ditolak untuk build async agar proses berat tidak diam-diam kembali berjalan di GET. Perubahan kode worker memerlukan restart kooperatif setelah pekerjaan aktif selesai, menggunakan prosedur runtime existing. Task ini sudah melakukan reload worker rekonsiliasi local secara kooperatif; web/SAP/intake dipertahankan.

Persiapan pertama masih membutuhkan waktu untuk memeriksa seluruh snapshot; perbedaannya, pekerjaan tersebut tidak lagi menahan pembukaan halaman Matching. Lama aktual bergantung ukuran sumber, antrean dan komputer. Ini bukan klaim SLA Production atau bukti data SAP live terbaru.
