# Dashboard dan laporan

**IMPLEMENTED** pada source. Tie-out report SAP terbaru dan PDF end-to-end **NOT VERIFIED**.

Dashboard utama menampilkan KPI keuangan, analisis piutang dan utang, progres rekonsiliasi, tindak lanjut, serta aktivitas terbaru. Angka mengikuti periode, sumber, perusahaan dan kelengkapan bukti. Rincian laporan dibuka dari Dashboard. Budget mingguan dan rincian arus kas dapat diakses di Working Capital, sedangkan kesiapan tutup buku tersedia di Laporan.

Tiga KPI utama adalah **Bank Difference**, **Piutang Outstanding**, dan **Utang Outstanding**. Bank Difference memperbarui nilai, cakupan rekening, dan tautan Bank-to-GL langsung di kartu. Pemeriksaan berjalan setiap 5 detik saat persiapan bukti terdeteksi dan setiap 20 detik setelahnya saat tab terlihat. Server memeriksa izin dan konteks sumber pada setiap permintaan. Kartu tetap menandai subtotal parsial dan menampilkan tanggal saldo jika berbeda dari cut-off SAP.

**Progress Rekonsiliasi** mengikuti hitungan modul AR dan AP. Invoice batal dikeluarkan dari total progres. Invoice **Closed SAP · Belum Matched** ikut dihitung dalam progres dan ditandai **perlu dicek**. Daftar invoice kategori tersebut dapat dibuka dari rincian status pada kartu Analisis AR atau AP.

Report Center memiliki capture, view dan ekspor dengan izin per aksi. Bukti historis tersedia untuk XLSX dan print pada cakupan QA. Kasus PDF yang tertunda menunggu uji ulang.

Sumber [DashboardPage](../../faros-app/app/Support/DashboardPage.php), [OperationalDashboard](../../faros-app/app/Support/OperationalDashboard.php), [ReportCenterController](../../faros-app/app/Http/Controllers/ReportCenterController.php). Lihat [Working Capital](working-capital.md).
