# Membuka Laporan dan status persiapan

1. Tekan Ctrl+F5 setelah pembaruan, pilih perusahaan/sumber global yang benar, lalu buka Laporan.
2. Pilih tab dan filter tanggal, currency dan sumber yang berizin. Saat pertama dibuka, ?Menyiapkan laporan terverifikasi? berarti worker memeriksa bukti. Nilai dan detail belum tersedia sampai selesai. Halaman memperbarui otomatis selama tab terlihat.
3. Setelah siap, periksa waktu persiapan dan scope. Pergantian halaman detail/riwayat memakai hasil terverifikasi yang sama. Perubahan filter, sumber, bukti atau hak akses dapat memerlukan persiapan ulang.
4. Untuk cakupan besar, pilih satu rekening bila diperlukan. Jika persiapan lama, buka System dan periksa/aktifkan worker Rekonsiliasi sesuai hak Anda. Setelah kegagalan, tunggu satu menit sebelum mencoba lagi. Tombol Coba muat ulang melanjutkan pemeriksaan halaman; tidak mengirim ulang Simpan Snapshot atau approval. Polling berhenti setelah maksimal 120 percobaan dan dapat dicoba kembali.
5. Simpan Snapshot muncul setelah laporan siap dan hanya bagi pemilik izin capture. Aksi ini tetap menghitung dan memverifikasi bukti terbaru; dapat lebih lama daripada tampilan laporan. Snapshot tersimpan dibuka melalui riwayat. Excel/PDF/cetak tetap memerlukan hak ekspor dan pemeriksaan snapshot terpisah.

Bukti yang belum lengkap tetap ?Belum tersedia?. Status laporan siap dibaca bukan approval rekonsiliasi, approval budget atau tutup buku, dan bukan bukti SAP live. PMI dengan snapshot besar memerlukan waktu persiapan di belakang layar; jangan membuat permintaan filter berulang hanya karena sedang menunggu.

Untuk deployment selain local, aktifkan FAROS_REPORT_ASYNC_DISPLAY dan database reconciliation worker. Jangan mengganti queue menjadi sync, menaikkan memory/timeout tanpa investigasi atau menghapus snapshot sebagai cara mempercepat laporan. Admin dapat memeriksa audit report_center.viewed, report_center.rejected dan report_center.display_prepared serta status worker. Tidak ada migrasi baru.
