# Membaca status review dan approval rekening koran

Buka **Rekening Koran → Riwayat**. Kolom **Review & Approval** menunjukkan tahap persetujuan setiap dokumen, terpisah dari pemeriksaan keamanan dan validasi parsing. Ringkasan di atas tabel hanya menghitung dokumen pada halaman yang sedang ditampilkan, sesuai filter dan hak akses.

| Informasi | Artinya | Langkah berikutnya |
| --- | --- | --- |
| Belum siap review | Belum ada hasil statement yang dapat diajukan | Selesaikan pemeriksaan keamanan dan parsing |
| Belum diajukan | Hasil masih draft | Maker melengkapi pemeriksaan dan mengajukan review |
| Menunggu review | Pengajuan tercatat, belum selesai direview | Reviewer memeriksa bukti dan memilih Review Bukti |
| Menunggu approval | Review sudah selesai, belum disetujui | Approver memeriksa dan menyetujui untuk rekonsiliasi |
| Disetujui untuk rekonsiliasi | Review, approval, dan snapshot persetujuan tercatat | Dokumen dapat dipakai pada proses rekonsiliasi |
| Perlu perbaikan | Dokumen dikembalikan ke maker | Perbaiki dan ajukan ulang sesuai alur existing |
| Arsip versi lama | Hasil lama sudah digantikan | Buka hasil terbaru dari Riwayat |
| Status perlu diverifikasi | Bukti tahap atau snapshot belum dapat diautentikasi | Periksa riwayat bersama administrator; jangan memaksa approval |

Klik **Lihat tahap & tindakan** atau **Lihat jejak persetujuan**. Halaman hasil menampilkan tiga tahap: pengajuan review, review bukti, dan approval untuk rekonsiliasi. Tahap selesai memuat nama pengguna dan waktu WIB; tahap yang belum selesai tetap ditandai jelas. Dokumen yang sudah disetujui menampilkan informasi penyelesaian tanpa tombol approval ulang.

Gunakan **Perbarui Status** untuk membaca perubahan dari pengguna lain. Nama/waktu pada panel berasal dari jejak tindakan yang sesuai dengan versi dokumen. Jika pembuat, reviewer dan approver harus berbeda, panel memberi petunjuk akun independen; izin dan pemeriksaan server tetap menentukan apakah tindakan dapat dilakukan.

Approval ini adalah persetujuan **dokumen untuk digunakan pada rekonsiliasi**. Hasil pencocokan transaksi bank/SAP berada pada **Rekonsiliasi Bank**. Validasi sumber, approval, hasil pencocokan, pelunasan AR/AP dan saldo cut-off Working Capital merupakan informasi berbeda.

Setelah pembaruan, tekan **Ctrl+F5** untuk memuat tampilan terbaru. Dokumen aktual `#6f42fb5c` sudah memiliki pengajuan, review12Desember10:00WIB dan approval10:11WIB; pembaruan UI ini hanya menampilkan jejaknya.
