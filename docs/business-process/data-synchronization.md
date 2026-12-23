# Sinkronisasi sumber

1. Pilih company dan source sesuai izin. Lakukan Test Koneksi untuk menyimpan mata uang lokal SAP yang terverifikasi, atau otorisasi mailbox untuk Gmail.
2. SAP sync memvalidasi scope dan rentang lalu mengantrekan run. Collector membaca objek yang diizinkan menurut periode, halaman, atau identitas dokumen. Publikasi snapshot dan hash dilakukan atomik.
3. Job setelah commit dapat mempersiapkan analisis AR/AP, GL opening, CoA discovery atau matching sesuai bukti dan konfigurasi. Approval tahap baru memerlukan aktor independen.
4. Gmail menyimpan hasil fetch, status dan cursor. Attachment yang dapat diproses masuk alur dokumen sesuai tipe.

Sync, analisis, matching dan approval mempunyai status masing-masing. Jika pembacaan mata uang lokal gagal, jalankan Test Koneksi lagi lalu buka AR/AP pada snapshot yang sesuai. Analisis dapat menggunakan snapshot yang sudah dipublikasikan. Tinjau run dan reason code untuk error transport, data parsial atau scope berubah. Lihat [SAP](../modules/sap.md), [Gmail](../modules/email.md) dan [worker](../technical/background-jobs.md).

Sync `period` lanjutan memperluas tanggal awal ke publikasi aktif yang bersambung dan kompatibel, lalu membaca ulang seluruh jendela efektif. `period_start`/`period_end` pada run dan snapshot adalah cakupan aktual; `requested_start` menyimpan tanggal awal asli ketika diperluas. Event `sync.window_expanded` mencatat identitas pendahulu serta checksum permintaan. Coverage bertanda `period_extension.strategy=fresh_cumulative_read`, dengan `historical_rows_reused=false`. Request key yang sama dibandingkan terhadap tanggal permintaan asli, sehingga retry tidak berubah hanya karena histori sumber bertambah. Worker memverifikasi checksum antrean sebelum membaca sumber, termasuk untuk mode period. Tidak ada perubahan schema.

Discovery boleh mengikuti publikasi CoA lengkap dengan perubahan pada input identifikasi. Publikasi transaksi yang mengulang CoA identik tetap menyediakan bukti jurnal bagi Bank-to-GL dan Working Capital tanpa mengantrekan discovery kedua. Publikasi CoA-only tetap tersedia untuk pengelolaan master. Pemilihan saldo dan pembanding GL memerlukan objek jurnal dan periode yang sesuai.

Sumber [SapSync](../../faros-app/app/Services/Sap/SapSync.php), [GmailHistory](../../faros-app/app/Services/Gmail/GmailHistory.php), [SnapshotEvidence](../../faros-app/app/Services/Reconciliation/SnapshotEvidence.php).
