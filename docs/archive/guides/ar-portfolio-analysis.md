> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Analisis menyeluruh AR: outstanding, aging dan jatuh tempo

Buka Rekonsiliasi AR. Dasar tampilan operasional sekarang SAP saat snapshot. FAROS menganalisis seluruh invoice yang tersedia dalam snapshot dan filter, bukan hanya invoice yang sudah terverifikasi matching. Tanggal ekstraksi dan cakupan harus dibaca sebelum memakai total. Angka ini adalah portofolio invoice, bukan otomatis total seluruh buku customer atau laporan resmi SAP Aging.

Klik Saldo & aging untuk memilih basis:
- SAP saat snapshot: nilai invoice dan paid-to-date native SAP pada saat ekstraksi; saldo terbuka = nilai native dikurangi paid-to-date native dalam mata uang yang sama. Pembayaran, Credit Memo dan Internal Reconciliation yang sudah diterapkan SAP tidak dikurangi ulang. Status pembatalan/reversal, nilai tidak wajar, currency dan penerapan DP diperiksa.
- Terbukti pada cut-off: saldo yang dapat dibuktikan dengan relasi aplikasi dan riwayat FAROS pada cut-off. Nilai yang belum terbukti tetap belum tersedia. Pilihan ini mempertahankan pengendalian rekonsiliasi historis. Status Matched dan approval tidak berubah hanya karena saldo saat snapshot tersedia.

Piutang Outstanding menampilkan saldo invoice snapshot sesuai filter. Invoice Jatuh Tempo menampilkan saldo overdue, jumlah invoice, dan tagihan Due Soon tujuh hari. Rangkuman Aging memuat belum jatuh tempo,0-30,31-60,61-90 dan>90hari. Hari0 berarti jatuh tempo hari ini, belum terlambat. Klik bucket untuk membuka invoice terkait. Klik customer untuk melihat outstanding dalam cakupan sumber yang sama.

Buka Analisis Outstanding, Aging & Jatuh Tempo (terbuka otomatis di Outstanding AR dan AR Aging):
1. Lewat jatuh tempo: saldo yang due date-nya sudah lewat; klik untuk daftar invoice.
2. Tanggal snapshot: tagihan yang jatuh tempo pada tanggal ekstraksi yang ditampilkan.
3. Due Soon: tagihan hari1 sampai7 berikutnya; termasuk dalam Belum Jatuh Tempo.
4. Jadwal Tagihan4Minggu: hari0-6,7-13,14-20,21-27 dari tanggal snapshot. Ini jadwal kontraktual, bukan kepastian uang diterima.
5. Prioritas Penagihan: urut hari keterlambatan, kemudian saldo overdue. Buka invoice untuk melihat customer, aplikasi SAP dan bukti.
6. Kualitas Data: saldo tidak wajar, rincian cicilan/tanggal belum lengkap atau kontrak DP yang belum terbukti dipisahkan, tidak menjadi nol.

Detail invoice kini membedakan Outstanding SAP, dibayar/diterapkan SAP, Days Overdue, saldo terbukti cut-off dan tanggal snapshot. SAP Closed/settled saat ekstraksi dan FAROS Matched adalah status berbeda. Seluruh pengambilan keputusan dan approval keuangan existing tetap mengikuti bukti historis; forecast Working Capital tidak otomatis ditambah seluruh outstanding.

Jika invoice memiliki beberapa cicilan, tiap sisa cicilan memakai due date sendiri. Jumlah dan paid cicilan harus cocok dengan header; jika properti PaidToDate cicilan belum tersedia pada versi SAP, saldo invoice masih dapat ditampilkan tetapi alokasi aging yang belum terbukti masuk Tanggal belum lengkap. SAP mengekspos paid per installment mulai feature package10.0/2502; FAROS tidak menganggap field hilang sebagai nol.

Seluruh nominal tetap dipisahkan menurut currency, sumber/perusahaan dan environment. Snapshot dari tanggal ekstraksi berbeda tidak dijadikan satu total saldo/as-of yang seolah sama; pilih sumber untuk analisis tanggal yang konsisten. Sumber di luar cakupan snapshot dan kredit/pembayaran yang belum diterapkan belum termasuk saldo invoice. Rencana collection dan saldo GL customer penuh membutuhkan bukti tambahan.

Contoh aktual SMA Testing, snapshot18November2026 pukul14:55:18WIB, periode dokumen1September-18November2026:199 invoice terbukaRp1.758.399.527,71;55 invoice overdueRp524.483.130,66;5 jatuh tempo hari ituRp25.201.984,38;17 Due SoonRp28.711.538,58.715 invoice bersaldo nol,12 dokumen pembatalan dikecualikan. Ini berbeda dari530 invoice dengan pelunasan yang telah dibuktikan oleh rekonsiliasi FAROS. Data setelah waktu ekstraksi dan invoice di luar rentang dokumen belum termasuk.
