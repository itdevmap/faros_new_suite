> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Perpindahan transaksi Bank - 19 November 2026

1. Di aplikasi http://127.0.0.1:8871, tekan **Ctrl+F5 sekali** agar JavaScript terbaru dimuat.
2. Buka **Rekonsiliasi Bank > Matching**. Sumber, rekening, snapshot dan cut-off tetap sesuai pilihan Anda. Perbaikan berlaku pada Daftar Mutasi Bank untuk alokasi manual/grup serta daftar Smart Matching.
3. Pilih transaksi. Tunggu nominal/detail/kandidat yang sesuai pilihan muncul; status loading berakhir setelah respons server diterima. Saat masih memuat, Anda dapat memilih transaksi lain; pilihan terakhir diproses dan respons sebelumnya tidak mengganti pilihan terakhir tersebut.
4. Jika jaringan gagal, bukti sebelumnya tetap ditampilkan dengan pesan kesalahan. Tekan **Coba lagi** untuk mengambil transaksi yang diminta. Jangan menganggap detail lama sebagai hasil transaksi baru sebelum loading berhasil.
5. Memilih transaksi hanya membaca bukti. **Gunakan/Simpan Draft**, submit, review dan approval tetap tindakan terpisah dengan izin dan pemeriksaan kapasitas/bukti terbaru. Tidak ada posting bisnis ke SAP.

Perpindahan berulang tidak lagi membuka ulang semua dokumen SAP pada setiap klik. Pembukaan pertama pada snapshot/rekening/cut-off baru, perubahan mapping/versi sumber atau setelah cache tampilan habis (maksimal 15 menit) masih dapat lebih lambat. Hasil kapasitas/alokasi dan hak akses tidak disimpan di cache tampilan. Bila sumber berubah atau sync baru sedang berjalan, hasil lama ditolak sampai bukti sesuai tersedia.

Bukti waktu aktual, hasil tes dan batas pengujian ada di [laporan](../reviews/bank-switch-performance-delivery.md). Screenshot menggunakan fixture sintetis; status business UAT tidak diubah.
