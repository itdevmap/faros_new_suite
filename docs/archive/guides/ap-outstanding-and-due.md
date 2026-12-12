> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Outstanding dan jatuh tempo AP

Buka **Rekonsiliasi AP → Dashboard AP**, pilih perusahaan/database yang benar, lalu gunakan dasar **SAP saat snapshot (operasional)**. Muat ulang halaman yang sudah terbuka. KPI dan aging mengikuti tanggal ekstraksi yang ditampilkan pada pilihan dasar saldo, bukan tanggal komputer hari ini. Pilihan **Terbukti pada cut-off** tetap terpisah dan dapat menampilkan bukti historis yang belum lengkap.

Perbaikan 22 November 2026 mengenali saldo nol invoice beruang muka hanya apabila SAP menyatakan dokumen tertutup, mata uang/status pembatalan valid, serta `DocTotal` dan `PaidToDate` yang valid sama persis. Uang muka, Outgoing Payment dan Credit Memo tidak dikurangi ulang. Perbaikan ini tidak membuat FAROS Matched, approval, atau SAP Internal Reconciliation secara otomatis.

Hasil SMA Testing/IDR, snapshot 21 November 2026 23:42:43 WIB, dokumen sampai 18 November:

| Analisis | Nilai |
|---|---:|
| Outstanding 45 invoice | Rp277.061.257 |
| Overdue 7 invoice | Rp30.166.107 |
| Jatuh tempo pada tanggal snapshot, 1 invoice | Rp5.580.000 |
| Belum jatuh tempo, 37 invoice | Rp241.315.150 |
| Jatuh tempo dalam 7 hari berikutnya, 13 invoice | Rp28.343.874 |

Due Soon termasuk dalam belum jatuh tempo. Aging 0–30 hari mencakup hari nol; jatuh tempo hari snapshot tidak masuk overdue. Karena itu outstanding = overdue + jatuh tempo hari snapshot + belum jatuh tempo. Klik bucket aging atau terapkan filter Jatuh Tempo untuk membuka invoice terkait; **Outstanding AP** menampilkan invoice bersaldo positif serta saldo yang belum diketahui jika ada.

Jika bukti belum cukup pada invoice lain, KPI dapat menampilkan **Subtotal diketahui; total belum final**. Itu bukan saldo nol untuk invoice yang belum diketahui. Pilih sumber dengan tanggal ekstraksi yang sama untuk menghindari menjumlahkan saldo dari tanggal berbeda.

Angka di atas merupakan cakupan 328 invoice IDR dalam snapshot tersimpan, bukan sertifikasi seluruh buku utang SAP. Sumber belum mencakup AP lama yang terbuka/DP/IR secara menyeluruh; saldo historis 169 invoice dan residual 146 pembayaran masih memerlukan bukti. Saldo native invoice yang sudah diketahui tidak perlu ikut disembunyikan karena keterbatasan bukti historis. Tidak ada perubahan data SAP.
