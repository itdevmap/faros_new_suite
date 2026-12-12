> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan kelanjutan FAROS — 20 November 2026

Kelanjutan ini meliputi pemulihan worker lokal, pemeriksaan koneksi SAP, penelusuran kekurangan bukti AR, serta pengujian kapasitas AR pada database Testing terpisah. Hasil dan batasannya dicatat di `docs/reviews/PENDING_CONTINUATION_DELIVERY_20261120.md`. SAP tetap read-only untuk seluruh dokumen bisnis.

## Menggunakan AR setelah pemulihan

1. Buka FAROS pada `http://127.0.0.1:8871`, masuk dengan akun berizin, lalu pilih SMA / Testing.
2. Buka Rekonsiliasi AR, pilih cut-off 18 November 2026 dan IDR untuk melihat snapshot aktual yang sudah tersedia. Pilihan perusahaan/database harus mengikuti sumber global dan hak akses.
3. Gunakan Dashboard AR, Daftar Invoice, Incoming Payments, dan AR Aging. Filter/pagination tidak menjalankan sinkronisasi SAP. Workflow FAROS tetap terpisah dari matching FAROS dan status SAP.
4. Periksa indikator kelengkapan bukti. Nilai **Belum tersedia** berarti saldo historis belum terbukti; jangan menganggapnya nol atau mengganti dengan angka mockup. Kredit/penerimaan yang sudah tercatat juga tidak otomatis merupakan penerimaan kas masa depan.
5. Gunakan Exception & Review untuk tindak lanjut. Koreksi dokumen bisnis dilakukan oleh pengguna berwenang di SAP, kemudian dibaca kembali FAROS melalui proses yang tersedia. Jangan menutup masalah hanya karena analisis dijalankan ulang atas snapshot yang sama.

## Memeriksa proses lokal

Dari `faros-app`, jalankan `php artisan faros:reconciliation:health` dan `php artisan faros:intake:health --scanner-check --json`. Worker SAP, rekonsiliasi, dan intake menggunakan database lokal port 3307. Jangan menjalankan salinan worker bila proses milik runtime masih hidup. Layanan MySQL 5.5 port 3306 berbeda dan tidak diubah oleh pekerjaan ini.

`scripts/pending-recover-workers.ps1` adalah alat pemulihan terjaga untuk kondisi worker tidak ada dan antrean kosong, bukan tombol restart rutin. Bukti PID pemulihan ada pada owner file runtime privat; verifikasi kembali PID, path dan command line sebelum menghentikan proses. Biarkan worker aplikasi berjalan setelah pengujian; proses browser/server QA sementara dihentikan oleh alat pengujiannya sendiri.

Kegagalan job lama tidak selalu berarti pekerjaan sekarang tertahan. Kegagalan sinkronisasi September–November sebelumnya memiliki run pengganti yang berhasil. Sinkronisasi jendela lebih luas yang berhenti pada batas halaman perlu dibagi/didesain melalui engine existing; jangan mengulang buta, menaikkan batas, atau mempublikasikan snapshot parsial sebagai saldo lengkap.

## Data yang masih diperlukan dari pemilik sumber

- Konfigurasi resmi dan izin baca 12 sumber/perusahaan lainnya. Saat pemeriksaan hanya SMA Testing aktif. Tiga belas perusahaan fixture pada pengujian kapasitas adalah sintetis dan sudah dinonaktifkan.
- Bukti saldo awal/historis dan Internal Reconciliation yang cukup untuk cut-off yang dipilih, berikut identitas rekonsiliasi yang sah. Jurnal SAP bermula 2020, sedangkan snapshot tersimpan paling awal Juni 2026. Jangan menebak nomor rekonsiliasi atau membuka endpoint yang diblokir kebijakan SAP.
- Bukti tanggal aplikasi pembayaran dan kontrak Down Payment yang terverifikasi. Field ada tidak otomatis berarti nilainya valid untuk perhitungan historis.
- Validasi keuangan bersama Accounting/Finance atas data riil. Lulus fixture teknis atau screenshot bukan lulus UAT bisnis.

Mailbox Gmail tetap **menunggu konfigurasi**, sesuai keputusan pengguna sebelumnya. Penghubungan memerlukan consent akun melalui Administrasi Email; pekerjaan ini tidak mengirim email atau mengganti keputusan tersebut.

## Batas pengujian performa dan rollback

Beban diuji dengan 15.000 invoice AR sintetis, 13 sumber terisolasi, dan 10 pengguna HTTP independen pada perusahaan terpilih masing-masing. Tampilan gabungan diuji terpisah oleh satu sesi. Ini bukan sertifikasi Production atau uji 10 pengguna pada agregasi seluruh perusahaan.

Optimasi hanya mengurangi kolom dan pembacaan ringkasan/workflow yang tidak diperlukan. Verifikasi penuh indeks, bukti, versi sumber, snapshot, hak akses, dan cut-off tetap berjalan setiap permintaan. Karena itu tampilan gabungan tetap menanggung biaya verifikasi seluruh sumber. Tidak ada cache yang melewati pemeriksaan tersebut.

Satu migration menambah indeks pembacaan `ar_doc_run_scan`, tanpa perubahan kolom, nilai atau relasi. Kedua schema kini30 migrations/68 tables. Untuk rollback kode, bandingkan manifest/delta lalu pulihkan hanya service/test yang dimiliki pekerjaan ini dari folder `rollback` pada bukti kelanjutan. Rollback schema hanya melepas indeks tambahan melalui migration tersebut dengan migrator terjaga; jangan memakai reset/fresh. Jangan memulihkan database, menghapus audit/history, menonaktifkan kebijakan finansial, atau menimpa perubahan lain. Diagram relasi existing tetap berlaku: sumber → snapshot → AR analysis → document result; kasus/alokasi/exception mengacu pada sumber dan bukti tersebut. Dictionary indeks: `docs/faros-v2/ar-reconciliation/16-performance-index-dictionary.md`.

Hasil final beban sintetis:60/60 respons berhasil, P95 2,384detik, agregasi13 sumber12,708detik. Ini membaik dari4,045detik/20,931detik, tetapi target P95<2detik belum tercapai. Semua identitas QA dinonaktifkan dan sepuluh server sementara dihentikan; data sintetis tidak muncul sebagai perusahaan operasional aktif.
