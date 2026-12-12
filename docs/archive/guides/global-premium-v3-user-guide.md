> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan UI Premium V3 global

1. Buka FAROS di http://127.0.0.1:8871 dan login seperti biasa. Tekan Ctrl+F5 sekali setelah pembaruan asset.
2. Pilih Perusahaan dan Sumber, lalu Terapkan Global. Halaman dan tab dipertahankan; pilihan rekening/dokumen/filter sumber sebelumnya direset. Tunggu status pemuatan selesai sebelum tindakan lain.
3. Simulasi lokal hanya contoh tampilan. Untuk upload, parsing, review, approval atau laporan riil pilih sumber operasional sesuai hak akses. Pilihan sumber tidak menambah permission.
4. Dashboard memakai komposisi yang sama. “Belum tersedia” berarti bukti belum lengkap, bukan angka nol. Filter & laporan rinci mempertahankan akses snapshot/riwayat existing.
5. Rekening Koran: Email Inbox memakai tiga panel; Upload Manual mempertahankan pilihan beberapa rekening dan master terenkripsi; PDF OCR Review, Spreadsheet Mapping, Review & Approval dan Riwayat tetap terpisah. Quarantine/scan/parsing/validasi dan approval tidak digabung oleh redesign.
6. Rekonsiliasi Bank: pilih mutasi, tinjau kandidat, alokasi beberapa invoice, sisa dan insight. Simpan/submit/review/approval tetap tindakan existing dengan validasi server.
7. AR/AP: invoice, aplikasi/payment/credit, Aging dan GL tetap mengikuti bukti sumber. Insight cakupan tidak membuktikan invoice lunas. Clearing Holding tetap pada AP → Alokasi.
8. Working Capital: gunakan Saldo Cut-off, Budget Mingguan, Rencana AR/AP, Forecast, Funding Holding, Budget vs Actual dan Laporan. Shortcut Periode mengarahkan ke filter halaman; cut-off Minggu tetap wajib.
9. Koneksi SAP & Sync serta Otorisasi & Audit memakai formulir existing. Tidak ada tes koneksi/sync/ubah role otomatis dari perpindahan sumber.
10. Laporan tetap mengikuti izin jenis laporan dan perusahaan. Simulasi dapat meninjau struktur; snapshot/ekspor nyata memerlukan sumber, bukti dan hak terpisah.
11. Cari menu menyaring navigasi. Tombol Periode mengarahkan ke filter tanggal jika ada; halaman konfigurasi tidak mempunyai periode finansial global.
12. Jika sumber ditolak atau berubah, pilih ulang di Sumber Global. Jika akses ditolak, minta admin memeriksa role dan company grant. Jangan mengulang transaksi sebelum memeriksa Riwayat.

Pengujian pengguna: gunakan docs/guides/FAROS_UAT_END_TO_END.md dan checklist JSON/Markdown. Pembaruan UI ini tidak menandai67kasus fungsional sebagai lulus. “checklist pengujian” tetap merujuk checklist yang sama. Uji menu yang diubah dan hubungan langsungnya pada setiap perbaikan berikutnya.

Untuk verifikasi nyata berikutnya: pilih SMA–Testing dengan akun pengguna, periksa Dashboard → Rekening Koran → Bank → AR/AP → Working Capital → Laporan. Bandingkan komposisi dengan galeri bukti sintetis; isi/angka boleh berbeda. Catat hasil manual terpisah dari browser QA. Jangan aktifkan Production atau membuat transaksi hanya untuk screenshot.
