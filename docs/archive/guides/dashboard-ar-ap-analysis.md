> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Ringkasan AR/AP pada Dashboard

Dashboard → **Monitoring Rekonsiliasi** dan **Kas & Laporan Keuangan** sekarang menampilkan ringkasan operasional AR/AP dari hasil analisis sumber yang sama dengan menu Rekonsiliasi AR/AP. Tidak perlu membuat approval akun kontrol agar saldo invoice operasional muncul.

Pilih perusahaan/database pada pilihan global. Pada tampilan Kas & Laporan Keuangan tanpa tanggal eksplisit, sistem memilih cut-off snapshot sumber terbaru yang tersedia; rentang aktivitas dimulai pada awal bulan tersebut. Jika Anda memilih tanggal sendiri, sistem mempertahankannya dan menunjukkan data belum tersedia bila snapshot/analisis belum mencakup tanggal itu. Tidak ada sinkronisasi SAP saat Dashboard dibuka.

Setiap panel AR/AP menampilkan outstanding, invoice lewat jatuh tempo, dan jatuh tempo7hari berikutnya. Buka **Aging, status pencocokan & cakupan bukti** untuk melihat bucket aging, Matched/Partial/Review/Menunggu Data SAP/Selisih serta saldo yang belum terbukti. Angka dan tanggal snapshot tercantum; contoh saldo nol terverifikasi berbeda dengan Belum tersedia. Jika sebagian saldo belum diketahui, subtotal diberi label **Subtotal diketahui; total belum final**. Tanggal ekstraksi antar sumber yang berbeda tidak dijumlahkan menjadi satu saldo final.

Klik nominal atau **Lihat Detail** untuk membuka Rekonsiliasi AR/AP dengan basis **SAP saat snapshot**, cut-off, currency, perusahaan dan database yang sama. Daftar overdue dimulai setelah tanggal jatuh tempo; aging0–30termasuk hari nol. Jatuh tempo7hari adalah bagian dari belum jatuh tempo, bukan tambahan outstanding.

Untuk SMA Testing/IDR pada snapshot21November2026 23:42WIB/dokumen sampai18November:

| Indikator | AR | AP |
|---|---:|---:|
| Outstanding | Rp1.881.500.251,94 /250invoice | Rp277.061.257 /45invoice |
| Lewat jatuh tempo | Rp709.779.031,28 /120invoice | Rp30.166.107 /7invoice |
| Jatuh tempo7hari berikutnya | Rp55.546.281,30 /14invoice | Rp28.343.874 /13invoice |
| Matched dari analisis sumber |631dari1172invoice|159dari328invoice|

Saldo mengikuti invoice yang tertangkap dalam snapshot, bukan sertifikasi seluruh buku piutang/utang atau saldo real-time. Kelengkapan historis/IR/DP dan perusahaan lain tetap mengikuti bukti sumber yang tersedia.

**Bank Difference, Projected Cash, budget, actual cash dan Closing Readiness mempertahankan pemeriksaan masing-masing.** Outstanding AR/AP yang sudah diketahui tidak otomatis menjadi penerimaan/pembayaran minggu berikutnya, saldo bank, approval, atau kesiapan tutup buku. Laporan historis yang pernah disimpan tetap memakai bukti dan definisinya saat dibuat; Dashboard baru tidak menulis ulang snapshot laporan.
