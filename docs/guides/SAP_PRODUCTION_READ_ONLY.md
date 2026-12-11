# Menggunakan SAP Production di FAROS

SMA Production sudah diaktifkan dan berhasil diuji pada 10 Desember 2026. Verifikasi sertifikat nonaktif untuk sumber ini sesuai instruksi pengguna; koneksi tetap HTTPS. FAROS hanya membaca SAP, lalu menyimpan snapshot pada MySQL FAROS. Matched/approval FAROS tidak membuat posting atau rekonsiliasi internal SAP.

1. Tekan Ctrl+F5. Pada toolbar atas pilih perusahaan SMA dan sumber **SAP SMA - Production**, lalu **Terapkan Global**.
2. Buka **Koneksi SAP & Sync**. Pilih **#2 SMA Production** pada konfigurasi jika belum terpilih. Pastikan status Aktif dan terakhir berhasil diuji tersedia. Pilihan konfigurasi tidak mengganti sumber global secara otomatis.
3. Buka **Sync Periode**, pilih tanggal awal/akhir dan kelompok dokumen yang diperlukan, lalu **Jalankan Sync Read-only**. Hak akses sap.sync.execute untuk perusahaan tetap diperlukan. Jika ada petunjuk sumber global berbeda, terapkan sumber yang sama terlebih dahulu.
4. Pantau **Riwayat** sampai selesai. Koneksi metadata yang berhasil belum berarti seluruh dokumen keuangan telah disinkronkan. Data Testing tetap terpisah dan tidak dipindahkan ke Production.

Sumber2 sudah memiliki snapshot periode 1 Januari sampai 31 Desember 2025: 35.641 record dari 11 objek, selesai pada 10 Desember 2026 pukul22:58WIB. Master rekening Production dan mapping mata uang lokal masih perlu dilengkapi berdasarkan bukti Production sebelum menyimpulkan saldo, outstanding, atau aging. Jangan menggunakan saldo Testing sebagai penggantinya.

Pengaturan sertifikat ada di **Test Koneksi > Pengaturan verifikasi TLS** untuk administrator sumber; perubahan dicatat dan mengharuskan uji koneksi ulang. Default adalah aktif. Opsi nonaktif Production hanya tersedia bila diizinkan konfigurasi server; TLS Testing tetap mengikuti pengaturan sumbernya sendiri.

Pengaturan operator server: FAROS_SAP_PRODUCTION_ENABLED mengizinkan integrasi Production; FAROS_SAP_PRODUCTION_TLS_OPT_OUT_ENABLED hanya mengizinkan pilihan nonaktif per sumber, tidak menonaktifkan verifikasi seluruh sumber. Keduanya default false pada instalasi lain. Menonaktifkan switch Production membuat konteks SAP Production tidak lagi berlaku; pilih Testing kembali. Restart hanya worker SAP yang dikelola untuk memuat perubahan konfigurasi. Jangan menghapus snapshot/audit saat rollback.

Bukti dan batas verifikasi: [laporan implementasi](../reviews/SAP_PRODUCTION_20261210.md).


Batas periode: maksimal selisih366hari antara tanggal awal/akhir per permintaan. Jika muncul SAP_WINDOW_TOO_LARGE, permintaan ditolak sebelum masuk antrean. Pecah riwayat beberapa tahun menjadi periode bulanan atau tahunan, lalu pantau hasil tiap proses. Pesan sebelumnya yang terlalu umum sudah diperjelas. Jangan mengulangi periode yang sama saat prosesnya masih mengantre/berjalan.


Untuk sinkronisasi tahunan berisi banyak dokumen, buffer sementara kini dikompresi sebelum dienkripsi. Data SAP yang tersimpan dan hash snapshot tetap memakai format aslinya. Server lokal menggunakan halaman100record, maksimum100000record per objek/2000halaman; batas penampungan terenkripsi tetap256MiB dan pemeriksaan memori/respons tetap berlaku. Jika proses sudah running, pantau baris terbaru di Riwayat dan jangan mengirim ulang permintaan yang sama. Baris failed lama tetap disimpan sebagai riwayat meskipun retry baru berhasil. Pesan batas penampungan kini dibedakan dari masalah izin/ruang disk.


Perbaikan volume besar sudah diuji ulang pada periode2025 yang sebelumnya gagal. Di Riwayat, baris baru1228747b berstatuscompleted/35.641record/11dari11objek. Barisfailed1b2d046d tetap disimpan; gunakan baris terbaru sebagai hasil retry. Hash semua35.641record dan snapshot utuh sudah diverifikasi; data Testing dan snapshot lama tetap. Tidak perlu mengirim ulang tahun2025 hanya karena baris kegagalan lama masih terlihat. Detail: [laporan perbaikan volume besar](../reviews/SAP_LARGE_SYNC_20261210.md).
