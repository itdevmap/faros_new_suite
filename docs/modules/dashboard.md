# Dashboard dan laporan

**IMPLEMENTED** pada source. Tie-out report SAP terbaru dan PDF end-to-end **NOT VERIFIED**.

Dashboard utama menampilkan KPI keuangan, analisis piutang dan utang, progres rekonsiliasi, tindak lanjut, serta aktivitas terbaru. Angka mengikuti periode, sumber, perusahaan dan kelengkapan bukti. Rincian laporan dibuka dari Dashboard. Budget mingguan dan rincian arus kas dapat diakses di Working Capital, sedangkan kesiapan tutup buku tersedia di Laporan.

Filter kalender menerapkan **Dari** sampai **Sampai** secara inklusif. Kartu dan progres AR/AP memakai tanggal posting invoice pada rentang tersebut; saldo outstanding tetap berasal dari snapshot SAP yang terverifikasi. Tanggal jatuh tempo tetap menentukan aging dalam kumpulan invoice terpilih. Hasil analisis per rentang, termasuk beberapa rentang bersebelahan atau bertumpang tindih, dapat dipakai tanpa menghitung invoice yang sama dua kali. Kunjungan dengan rentang berbeda memakai hasil tampilan server yang berbeda. Tanggal awal dan akhir ditampilkan pada tombol kalender dan diteruskan saat membuka rincian AR/AP atau progres Bank. Jika cakupan analisis belum lengkap, Dashboard tetap memberi status belum tersedia dan tidak menggantinya dengan total dari rentang lain.


Dashboard Keuangan menyusun ringkasan native dari portfolio AR/AP, progres Bank dan aktivitas workflow terverifikasi. GET utama tidak menghitung laporan manajemen lengkap. Kartu Bank Difference memakai proyeksi yang sudah tersedia; jika belum siap, endpoint kartu existing memeriksanya terpisah setelah halaman tampil. Konsolidasi Saldo Bank dan endpoint kartu tetap membaca bukti lokal melalui reader existing. Cache terenkripsi mengikat perusahaan, sumber, environment, periode, izin, versi sumber dan kode. Halaman dan endpoint status/live tidak menjadwalkan job tampilan atau menyalakan worker. [Pengukuran request lengkap dan batas akses pertama](../reviews/full-request-performance-2026-12-24.md).

Analisis AR/AP yang belum tersedia tetap ditandai belum tersedia; kunjungan Dashboard tidak membuat atau mengulang analisis. Jalankan analisis dari workspace AR/AP. Sinkronisasi SAP, intake dokumen dan proses matching tetap memakai worker masing-masing untuk menghasilkan data baru. Hasil tampilan mengikuti bukti yang sudah dipublikasikan dan tidak mengubah saldo, alokasi, approval atau status SAP. Pembacaan pertama memerlukan waktu verifikasi sesuai volume bukti dan batas memori PHP web; cache berikutnya dapat dipakai kembali selama identitasnya valid.

Pilih rentang tanggal melalui kalender di bagian atas. Tautan **Laporan rinci** ada di pilihan kalender yang sama. Perhitungan rincian dan capture laporan tetap menggunakan workflow laporan existing.

Tiga KPI utama adalah **Bank Difference**, **Piutang Outstanding**, dan **Utang Outstanding**. Bank Difference memperbarui nilai, cakupan rekening, dan tautan Bank-to-GL langsung di kartu. Pemeriksaan berjalan setiap 5 detik saat persiapan bukti terdeteksi dan setiap 20 detik setelahnya saat tab terlihat. Server memeriksa izin dan konteks sumber pada setiap permintaan. Kartu tetap menandai subtotal parsial dan menampilkan tanggal saldo jika berbeda dari cut-off SAP.

**Progress Rekonsiliasi** mengikuti hitungan modul AR dan AP. Invoice batal dikeluarkan dari total progres. Invoice **Closed SAP · Belum Matched** ikut dihitung dalam progres dan ditandai **perlu dicek**. Daftar invoice kategori tersebut dapat dibuka dari rincian status pada kartu Analisis AR atau AP.

Report Center memiliki capture, view dan ekspor dengan izin per aksi. Bukti historis tersedia untuk XLSX dan print pada cakupan QA. Kasus PDF yang tertunda menunggu uji ulang.

Sumber [DashboardPage](../../faros-app/app/Support/DashboardPage.php), [OperationalDashboard](../../faros-app/app/Support/OperationalDashboard.php), [ReportCenterController](../../faros-app/app/Http/Controllers/ReportCenterController.php). Lihat [Working Capital](working-capital.md).


Pembaca versi dashboard mendukung hasil analisis bersama melalui query membership yang dibatasi run sebelum UNION. Digest hanya membaca identitas hasil dengan urutan deterministik; proyeksi indeks fisik yang kecil menghindari payload terenkripsi. Hint indeks ditempatkan pada tabel fisik, bukan logical view, sehingga tidak memicu SQL 1176 setelah migrasi shared records. Verifikasi bukti dan namespace tetap mengikuti pembaca asli. [Pengukuran DB server dan batas first-hit](../reviews/db-server-query-performance-2026-12-24.md).

Budget tampilan adalah 1.000 ms, dicatat terpisah untuk preparing dan ready pada Dashboard serta seluruh workspace. Budget bukan timeout dan bukan jaminan data baru siap dalam satu detik. Pembaca versi menggunakan count/sequence untuk audit dengan trigger immutable yang terverifikasi; state mutable, permission dan identitas sumber tetap diperiksa. Hasil dan keterbatasan pemeriksaan browser aktual ada pada [audit performa 22 Desember 2026](../reviews/workspace-one-second-2026-12-22.md).
