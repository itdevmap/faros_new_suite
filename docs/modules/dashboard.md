# Dashboard dan laporan

**IMPLEMENTED** pada source. Tie-out report SAP terbaru dan PDF end-to-end **NOT VERIFIED**.

Dashboard menampilkan portofolio dokumen, ringkasan bank dan indikator periode sesuai scope. Kas dan laporan memakai evidence yang dapat diverifikasi. Basis tanggal, source, company dan kelengkapan menentukan angka yang tersedia. Unknown tetap terlihat sebagai data belum terbukti.

Report Center memiliki capture, view dan ekspor dengan izin per aksi. Bukti historis tersedia untuk XLSX dan print pada cakupan QA. Kasus PDF yang tertunda menunggu uji ulang.

Sumber [DashboardPage](../../faros-app/app/Support/DashboardPage.php), [OperationalDashboard](../../faros-app/app/Support/OperationalDashboard.php), [ReportCenterController](../../faros-app/app/Http/Controllers/ReportCenterController.php). Lihat [Working Capital](working-capital.md).
