# Dashboard 2 — Konsolidasi Saldo Bank

Konsolidasi Saldo Bank menggunakan header, sidebar, dan kontrol sumber workspace FAROS V3. Tombol menu di header menciutkan sidebar pada desktop dan membuka panel navigasi pada ponsel. Tanggal cut-off dan mata uang tersedia pada info di sebelah judul serta filter rekening.

Panduan penggunaan, arti saldo/status, filter, ekspor dan tindak lanjut: [UI dan operasional](../faros-v2/dashboard-2/05-ui-implementation.md).

Dasar perhitungan dan batas bukti: [Kontrak saldo konsolidasi](../faros-v2/dashboard-2/04-consolidation-calculation.md). Laporan perubahan, hasil pengujian dan keterbatasan: [Laporan implementasi](../faros-v2/dashboard-2/09-final-implementation-report.md).

Saldo bank terverifikasi tidak berarti semua transaksi sudah final. Saldo sementara tidak masuk saldo valid. Periksa tanggal cut-off, mata uang, jumlah rekening yang tercakup dan sumber sebelum menggunakan angka untuk keputusan kas. Pengambilan bukti GL yang belum tersedia dilakukan melalui alur Bank-to-GL / SAP Sync existing sesuai izin; Dashboard 2 tidak melakukan sinkronisasi otomatis.

Jika ringkasan sedang disiapkan, daftar perusahaan dan jumlah rekening aktif tetap terlihat. Nilai saldo tetap N/A sampai bukti diperiksa. Halaman memeriksa hasil worker otomatis selama masih terbuka dan terlihat. Jika koneksi terputus atau batas pemantauan tercapai, tekan **Coba lagi**; **Muat ulang** juga tersedia. Bila status worker bermasalah, periksa worker rekonsiliasi di System. Percobaan ini hanya membaca hasil, tanpa mengulang persetujuan atau transaksi.

Pada cut-off 12 Desember 2026 di lingkup lokal Production yang diperiksa, tersedia 9 rekening di 3 perusahaan, dengan saldo sementara Rp1.150.973.606,25. Bukti terakhir belum tepat pada cut-off tersebut, sehingga saldo terverifikasi N/A merupakan informasi kelengkapan bukti. Angka ini bukan saldo terverifikasi tanggal 12 Desember. Pilih cut-off sesuai kebutuhan laporan dan lengkapi bukti melalui alur rekening koran yang berlaku.

Setelah pembaruan tampilan dipasang, gunakan Ctrl+F5 sekali untuk memuat JavaScript terbaru. Bukti pengujian dan tangkapan layar: [perbaikan pemuatan](../reviews/DASHBOARD_2_LOADING_REPAIR_20261213.md).

Pembaruan14Desember2026: hasil parsial yang selesai langsung dimuat walaupun rekening/GL lain masih diproses. Saat refresh, hasil terakhir dengan scope/bukti/izin yang sama dapat tetap terlihat maksimal24jam, disertai waktu persiapan dan label sementara/N/A. Ini tidak mengubah saldo sementara menjadi terverifikasi. Bila sumber, izin, bukti, mata uang atau cut-off berubah, hasil lama tidak dipakai. Tekan Ctrl+F5 sekali untuk memuat modul browser terbaru.

Pada 16 Desember 2026, pembacaan GL Dashboard 2 disatukan per snapshot SAP. Worker memverifikasi publikasi sekali, menyimpan jurnal yang menyentuh rekening terpetakan, dan menghitung saldo per rekening pada cut-off yang dipilih. Bila hasil gabungan melampaui batas memori pembaca, FAROS memakai pembacaan bertahap per rekening. Pesan **Worker menunggu memori server** muncul jika RAM fisik yang tersedia kurang dari 512 MiB saat proses worker akan dimulai. Antrean dilanjutkan otomatis saat RAM tersedia.

Verifikasi pada Production untuk SMA, cut-off 10 Desember 2026, menghasilkan 6 dari 6 saldo GL. Satu rekening mempunyai rekening koran approved tepat pada cut-off dan selisihnya Rp 0.
