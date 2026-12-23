# Dashboard dan laporan

**IMPLEMENTED** pada source. Tie-out report SAP terbaru dan PDF end-to-end **NOT VERIFIED**.

Dashboard utama menampilkan KPI keuangan, analisis piutang dan utang, progres rekonsiliasi, tindak lanjut, serta aktivitas terbaru. Angka mengikuti periode, sumber, perusahaan dan kelengkapan bukti. Rincian laporan dibuka dari Dashboard. Budget mingguan dan rincian arus kas dapat diakses di Working Capital, sedangkan kesiapan tutup buku tersedia di Laporan.

Filter kalender menerapkan **Dari** sampai **Sampai** secara inklusif. Kartu dan progres AR/AP memakai tanggal posting invoice pada rentang tersebut; saldo outstanding tetap berasal dari snapshot SAP yang terverifikasi. Tanggal jatuh tempo tetap menentukan aging dalam kumpulan invoice terpilih. Hasil analisis per rentang, termasuk beberapa rentang bersebelahan atau bertumpang tindih, dapat dipakai tanpa menghitung invoice yang sama dua kali. Kunjungan dengan rentang berbeda memakai hasil tampilan server yang berbeda. Tanggal awal dan akhir ditampilkan pada tombol kalender dan diteruskan saat membuka rincian AR/AP atau progres Bank. Jika cakupan analisis belum lengkap, Dashboard tetap memberi status belum tersedia dan tidak menggantinya dengan total dari rentang lain.


Di Production, dashboard utama menampilkan halaman sambil worker dashboard menyiapkan ringkasan dari data tersimpan sesuai sumber dan periode aktif. Angka tampil otomatis setelah siap. Analisis AR/AP yang belum tersedia tetap dapat dimulai dari workspace masing-masing. Untuk kembali ke pemuatan sinkron, setel `FAROS_DASHBOARD_ASYNC_DISPLAY=false`.

Pilih rentang tanggal melalui kalender di bagian atas. Tautan **Laporan rinci** ada di pilihan kalender yang sama. Dashboard menampilkan satu pemberitahuan singkat saat ringkasan disiapkan. FAROS memeriksa kembali secara otomatis jika terjadi gangguan sementara. Worker mendahulukan ringkasan dashboard dari pekerjaan tampilan bank yang masih mengantre.

Supervisor menjalankan pekerjaan yang siap di antrean tanpa memeriksa ambang RAM kosong host. Ringkasan Dashboard dan Temuan diprioritaskan dengan batas PHP 256 MiB. Worker pembacaan penuh memiliki batas PHP 512 MiB. Dashboard menampilkan data yang sudah diperiksa untuk sumber, periode, dan izin yang sama selama pembaruan. Setiap worker pembacaan keluar setelah memproses satu pekerjaan.

Antrean ini juga menyiapkan ringkasan native AR/AP untuk Dashboard. Job Temuan dapat memakai worker ringan yang sama setelah ringkasan Dashboard diprioritaskan. Pemeriksaan status berjalan lebih sering saat worker aktif dan dilanjutkan segera saat pengguna kembali ke tab. Indeks audit tetap mencakup seluruh bukti yang relevan dengan tampilan.

Tiga KPI utama adalah **Bank Difference**, **Piutang Outstanding**, dan **Utang Outstanding**. Bank Difference memperbarui nilai, cakupan rekening, dan tautan Bank-to-GL langsung di kartu. Pemeriksaan berjalan setiap 5 detik saat persiapan bukti terdeteksi dan setiap 20 detik setelahnya saat tab terlihat. Server memeriksa izin dan konteks sumber pada setiap permintaan. Kartu tetap menandai subtotal parsial dan menampilkan tanggal saldo jika berbeda dari cut-off SAP.

**Progress Rekonsiliasi** mengikuti hitungan modul AR dan AP. Invoice batal dikeluarkan dari total progres. Invoice **Closed SAP · Belum Matched** ikut dihitung dalam progres dan ditandai **perlu dicek**. Daftar invoice kategori tersebut dapat dibuka dari rincian status pada kartu Analisis AR atau AP.

Report Center memiliki capture, view dan ekspor dengan izin per aksi. Bukti historis tersedia untuk XLSX dan print pada cakupan QA. Kasus PDF yang tertunda menunggu uji ulang.

Sumber [DashboardPage](../../faros-app/app/Support/DashboardPage.php), [OperationalDashboard](../../faros-app/app/Support/OperationalDashboard.php), [ReportCenterController](../../faros-app/app/Http/Controllers/ReportCenterController.php). Lihat [Working Capital](working-capital.md).


Pembaca versi dashboard mendukung hasil analisis bersama melalui logical view. Hint indeks tabel fisik digunakan hanya pada jalur legacy, sedangkan logical view tetap mengikat seluruh identitas hasil dengan urutan deterministik. Ini mencegah kegagalan SQL 1176 saat membuka Dashboard setelah migrasi shared records.

Budget tampilan adalah 1.000 ms, dicatat terpisah untuk preparing dan ready pada Dashboard serta seluruh workspace. Budget bukan timeout dan bukan jaminan data baru siap dalam satu detik. Pembaca versi menggunakan count/sequence untuk audit dengan trigger immutable yang terverifikasi; state mutable, permission dan identitas sumber tetap diperiksa. Hasil dan keterbatasan pemeriksaan browser aktual ada pada [audit performa 22 Desember 2026](../reviews/workspace-one-second-2026-12-22.md).
