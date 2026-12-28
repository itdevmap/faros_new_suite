# Pemuatan progresif Dashboard dan Rekonsiliasi Bank

Scope: `faros_new_suite/faros-app`, kode lokal. Tidak commit/push/deploy, mengubah `.env`, menjalankan matching/analisis AR/AP, mengubah schema, atau mengakses DB QA. Pembacaan diagnostik memakai transaksi READ ONLY database aktif dengan audit append, pengiriman HTTP dan eksekusi queue dinonaktifkan khusus harness.

## Hasil implementasi

- Dashboard mengirim tampilan native sebelum membaca ringkasan finansial. Matching dan Bank-to-GL mengirim panel pemuatan sesudah validasi izin dan metadata rekening/periode.
- Isi lengkap tetap memakai controller, service, route, source scope, decimal formatting dan verifier existing. Belum ada angka/status yang dipercaya hanya karena halaman awal sudah tampil.
- GET isi mengikat revisi sumber dan tidak menambahkan parameter internal ke link/filter/export Bank. Pesan validasi dan hasil tindakan tetap dipertahankan ketika isi diganti.
- Sidebar/header tetap tersedia. Pembacaan Bank susulan melepas lock sesi melalui guard internal yang memeriksa route, autentikasi, sumber, session ID dan pemilik lock; respons terlambat tidak menyimpan sesi/cookie lama. Pilihan kembali ke Matching disimpan pada tahap awal sebagai state UI.
- Pembaca audit memakai head indeks kemudian range sequence unik dalam satu transaksi; signature/checksum tetap diverifikasi. Histori kasus yang tidak ditampilkan tidak diambil. MAX tanggal mutasi hanya dijalankan ketika dibutuhkan untuk fallback/periode kosong.
- Tidak mengganti pasangan, state alokasi, kandidat, rule, workflow, snapshot atau worker policy. Tidak ada dependency dan navigasi baru. Tombol tindakan native diaktifkan melalui mounting komponen existing setelah isi tiba.

## Verifikasi aktual

39 unit test / 169 assertion lulus, seluruhnya terisolasi tanpa bootstrap DB QA. PHP lint controller/middleware dan Pint reader/test terkait lulus; sintaks JavaScript diperiksa dengan Node. Blade native dirender melalui harness lokal dalam transaksi READ ONLY.

Chrome terisolasi memeriksa Dashboard pada 1366/1024/375 px dan Matching/Bank-to-GL pada ketiga viewport tersebut. Pemeriksaan mencakup satu GET isi per kunjungan normal, sidebar/header tetap, tidak ada overflow horizontal, retry 503, pengabaian respons sumber lama/navigasi, pesan tindakan tetap ada, modal Transfer dan mounting native. Uji tambahan memverifikasi cancelled read saat tab disembunyikan dapat dilanjutkan saat terlihat. Nol POST finansial; tidak ada error JavaScript. Browser menggunakan replay tertunda HTML native terotorisasi dengan revisi disamakan untuk simulasi satu sesi; bukan UAT web server deployment.

Perbandingan reader beku dan baru menghasilkan hash kontrak bisnis sama (scope/akun/snapshot, periode, ringkasan, label transaksi, alokasi dan kandidat). Waktu pembacaan sangat dipengaruhi cache dan beban DB: pembandingan hangat 557,33/551,34 ms, sedangkan pengamatan awal penuh Matching/GL dapat 28–34 detik. Tidak mengatribusikan seluruh selisih waktu observasi berurutan ke patch query.

Halaman awal saat hangat teramati Matching 188,59 ms dan GL 110,70 ms; recheck DB sibuk Matching masih 2.855,04 ms, GL 112,65 ms dan Dashboard 918,34 ms. Jadi masuk halaman dipisahkan dari pemuatan data penuh, tetapi SLA satu detik untuk seluruh data/semua kondisi belum terbukti. Login, reverse proxy, PHP worker pool dan HTTP server 248 tidak tercakup pengukuran ini.

Evidence: [Dashboard](../evidence/dashboard-progressive/2026-12-28/browser-results.json), [Bank](../evidence/bank-progressive/2026-12-28/browser-results.json), [lifecycle Dashboard](../evidence/dashboard-progressive/2026-12-28/lifecycle-results.json), [lifecycle Bank](../evidence/bank-progressive/2026-12-28/lifecycle-results.json), [pengukuran](../evidence/bank-progressive/2026-12-28/measurements.json). HTML, cookies dan token tidak disalin ke Git.

## File dan rollback

Controller: `ManagementReportController`, `WorkspaceController`, `BankReconciliationController`. Middleware: `RecoverableStartSession`. Reader/metadata: `MatchingEvidence` dan `config/display_code_equivalence.php`. JS: `dashboard-page`, `bank-page-display`, `control-v3`, ekspor mounting Bank pada `operations-v3`. Blade: halaman Dashboard/portfolio, halaman Bank/partial loading, marker/notices pada layout Bank dan marker kontrol periode header. Tes: `DashboardProgressiveLoadingTest`, `BankProgressiveLoadingTest`, penambahan batch proof pada `ColdReadOptimizationTest`.

Rollback dengan membalik patch pemuatan progresif dan reader terkait beserta metadata ekuivalensinya, tanpa reset histori/data. Perubahan Closing dan balance/report lain yang muncul bersamaan di workspace bukan bagian pekerjaan ini dan dipertahankan.

## Sesi saat membuka banyak tab

Pengguna mengonfirmasi halaman SESSION_BUSY muncul ketika membuka banyak tab lalu berpindah atau refresh. Semua route terautentikasi sebelumnya menahan owner lock sesi sampai respons selesai; pelepasan pada GET isi Dashboard/Bank saja belum mencakup AR/AP, halaman biasa, status dan laporan.

`ParallelDisplaySession` membatasi pelepasan ke GET pembacaan yang terdaftar, setelah autentikasi, user aktif dan validasi sumber oleh middleware existing. Workspace menunggu controller menyiapkan pilihan periode/rekening sebelum checkpoint. `RecoverableStartSession` menyimpan checkpoint singkat, mempertahankan flash yang sedang ditampilkan, kemudian melepas owner lock sebelum pembacaan berat. Handler sesi database tetap terenkripsi dan memakai tabel/cookie/session ID existing, dengan koneksi PDO terpisah agar penyimpanan checkpoint tidak ikut transaksi finansial panjang.

Respons pembaca tidak menyimpan ulang seluruh state sesi atau cookie lama. Pesan validasi dan URL navigasi yang relevan boleh digabungkan ke sesi terbaru memakai pengambilan owner lock tanpa menunggu, dengan pemeriksaan token, identitas login, sumber dan periode. Logout atau perubahan sumber/periode menggugurkan penggabungan tersebut. Redirect filter invalid mempertahankan URL valid sebelumnya. POST, login/logout, pergantian sumber, OAuth dan discovery yang menulis sesi tetap memakai serialisasi existing. Tidak ada force-unlock, penghapusan sesi, perubahan layout atau perintah matching/analisis.

Verifikasi tambahan: `ParallelDisplaySessionTest` memakai file session dan owner lock nyata dalam direktori temp terisolasi. Sepuluh tes meliputi pembaca bersamaan, writer yang tetap mengunci, perubahan sumber/cookie, logout, periode controller, koneksi sesi independen, allowlist, flash validasi, navigasi dan pesan writer terbaru. Digabung lima suite pembacaan terkait: **49 tes / 213 assertion lulus**. Pint dua file baru dan PHP lint sepuluh file terkait lulus. Urutan middleware runtime diperiksa; route cache lokal tidak aktif. Tidak mengakses DB QA, menjalankan operasi finansial atau mengubah server untuk verifikasi sesi ini. Uji multi-tab HTTP terhadap deployment server belum dijalankan.

File tambahan: `ParallelDisplaySession`, `ParallelDisplaySessionTest`, pemasangan middleware pada `routes/web.php`, checkpoint pada controller AR/AP dan Intake, serta perluasan checkpoint controller Workspace/Management/Bank. Rollback bagian sesi ini dengan membalik delta tersebut dan perubahan checkpoint/handler pada `RecoverableStartSession`; tidak memerlukan migrasi atau reset data. Writer yang memang masih berjalan dan kepadatan DB/server tetap dapat menunda permintaan; patch ini menghilangkan serialisasi panjang pada pembaca yang tercakup, bukan menaikkan batas waktu atau mengabaikan perlindungan writer.
