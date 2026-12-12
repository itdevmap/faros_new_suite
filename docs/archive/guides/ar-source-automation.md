> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Rekonsiliasi AR otomatis dari SAP

Berlaku untuk enhancement 21 November 2026. FAROS membaca SAP secara read-only; tidak membuat pembayaran, jurnal, atau Internal Reconciliation di SAP.

1. Pilih perusahaan, database, periode dan mata uang sesuai hak akses. Buka Rekonsiliasi AR. Jika snapshot sudah ada dan analisis belum tersedia atau versi mesinnya berubah, FAROS mengantrekan analisis otomatis. Tidak perlu mencocokkan invoice satu per satu atau menekan Analisis Ulang untuk pemakaian rutin.
2. Setelah sinkronisasi SAP yang mencakup sumber AR selesai, analisis AR mata uang lokal juga mengantre otomatis jika operator memiliki izin ar.reconcile. Sinkronisasi sumber AR kini ikut mencari AR Down Payment. Snapshot lama tetap dibaca sesuai cakupannya; membuka halaman tidak memulai sinkronisasi penuh.
3. Tunggu pesan analisis otomatis. Halaman memperbarui hasil selama terlihat dan tidak sedang mengisi formulir. Pemantauan otomatis dibatasi dua menit untuk run yang sama. Jika worker belum berjalan, administrator menjalankan worker rekonsiliasi melalui launcher FAROS. Analisis gagal menampilkan masalah sistem; menu Analisis Ulang tersedia untuk percobaan ulang yang terkontrol.
4. Klik invoice. Panel Hasil Penelusuran Otomatis SAP menampilkan Incoming Payment, Credit Memo, AR Down Payment, Journal Entry dan Internal Reconciliation yang ditemukan dalam snapshot, beserta identitas dan dasar relasinya. Buka setiap relasi untuk rincian. Relasi sumber dan alokasi keuangan terbukti ditampilkan berbeda.
5. Matched berarti aplikasi asli SAP sudah membuktikan pelunasan pada cut-off. Tidak perlu klik Cocokkan lagi. FAROS tidak membuat ulang pembayaran/alokasi SAP, dan status approval lokal tetap terpisah.
6. Partial Match berarti pembayaran sebagian serta saldo tersisa sudah terbukti. Unmatched berarti saldo terbuka sudah terbukti tetapi aplikasi pembayaran belum ditemukan. Menunggu Data SAP berarti sistem belum memiliki bukti/cakupan yang cukup; status ini tidak berarti belum dibayar, saldo nol, atau tugas mencocokkan manual. Perlu Review dan Selisih ditangani untuk persoalan bisnis yang ditemukan, misalnya pembatalan/konflik pencatatan.

Satu pembayaran dapat dipakai beberapa invoice dan beberapa pembayaran dapat melunasi satu invoice berdasarkan relasi asli SAP. Pembayaran lintas akun kontrol diperiksa per kontrol sekaligus dibatasi total kas asli. Duplikasi, kelebihan alokasi, customer/mata uang berbeda, pembatalan dan tanggal setelah cut-off tidak dilewati.

Credit Memo yang memiliki relasi invoice dan bukti nominal/jurnal yang valid ikut dihitung otomatis. Manual JE memerlukan bukti rekonsiliasi asli SAP; kesamaan customer/nominal saja tidak membuat invoice lunas. ARDP ditelusuri termasuk rantai IP -> ARDP -> invoice. Kontrak penarikan ARDP bruto/neto/pajak yang belum terbukti tetap menunggu bukti, tidak dianggap kas baru. Internal Reconciliation hanya dibaca untuk identitas yang tersedia; API GET koleksi tidak tersedia pada kebijakan integrasi saat ini.

Skor rekomendasi bukan probabilitas dan bukan syarat tunggal Matched. Rumus AR existing: customer 25, aplikasi asli SAP 25, referensi 20, nominal tepat 20 atau parsial 10, tanggal 10 (kandidat investigasi memakai toleransi). Contoh aplikasi asli dengan customer cocok, nominal tepat dan tanggal valid tetapi referensi berbeda mendapat 80/100. Pelunasan otomatis ditentukan pemeriksaan relasi, kapasitas, jurnal, tanggal dan sumber, bukan memaksa skor menjadi 100. Pengecualian referensi Bank yang sebelumnya disetujui tidak mengubah aturan AR ini.

KPI nominal final tetap Belum tersedia bila sebagian saldo atau residual payment belum terbukti. Ringkasan aging dan exposure hanya menggunakan nilai yang diketahui. Angka pada gambar referensi bukan target saldo bisnis; jumlah Matched aktual berubah mengikuti bukti SAP dan cut-off.
