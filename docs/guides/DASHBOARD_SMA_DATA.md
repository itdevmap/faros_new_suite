# Membaca data Dashboard keuangan

Pilih perusahaan dan sumber SAP yang sesuai lalu Terapkan Global. Buka Dashboard keuangan. Ctrl+F5 memuat tampilan terbaru.

- Piutang/utang memakai hasil analisis invoice SAP pada sumber, IDR dan cut-off terpilih. Bila tertulis **Subtotal diketahui; total belum final**, sebagian invoice belum memiliki saldo native yang dapat diverifikasi. Buka Lihat Detail dan pilih basis saldo snapshot untuk rincian yang sama.
- Progres Bank menghitung hasil matching terakhir dalam periode, termasuk proposal yang menunggu review. Matching berbeda dari approval final; saldo kas atau readiness tidak mengikuti persentase matching secara otomatis.
- Bank Difference memerlukan saldo bank dan GL yang dapat dibandingkan pada tanggal yang sama. Rekening koran sampai10Desember tidak membuktikan saldo12Desember. Gunakan Filter periode & laporan rinci untuk memilih tanggal yang tercakup, atau lengkapi rekening koran yang benar.
- Saldo kas aktual, grafik mingguan dan forecast membutuhkan bukti cut-off/rangkaian aktual serta rencana kas atau budget yang disetujui. Invoice jatuh tempo tidak otomatis menjadi forecast atau approved budget.

Jika hasil analisis AR/AP belum terbentuk, panel menjelaskannya dan menyediakan Lihat Detail untuk membuka analisis modul terkait. Analisis yang mengantre/berjalan memerlukan worker rekonsiliasi; muat ulang sesudah selesai. Dashboard tidak memulai sync SAP atau memberi approval finansial pada saat dibuka. Sinkronisasi berikutnya memakai automation analisis existing ketika mata uang lokal dan cakupan objek sumber tersedia.

Verifikasi12Desember2026 SMA Production/IDR/cut-off12Desember: subtotal AR Rp2.533.420.577,67 dan AP Rp715.351.074;1AR/7AP saldo belum diketahui. Bank131/176matched,0final pada sumber/periode ini. Rekening koran approved tersedia sampai10Desember; saldo12Desember/forecast belum terbukti. Angka mengikuti snapshot captured12Desember dan cakupan invoice tahun2026, bukan sertifikasi seluruh buku atau historical settlement.
