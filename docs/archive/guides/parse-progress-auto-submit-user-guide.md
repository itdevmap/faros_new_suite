> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Update: configurable single-account Testing review

Role super_user now has Testing single-account mode enabled. See [current testing guide](testing-single-actor-user-guide.md). Automatic Submit Review at100/100 remains unchanged; review and approval are still separate stages, now usable by same opted-in tester on Testing data. Earlier distinct-account instructions remain for ordinary roles/Production.

# Persentase proses dan pengajuan review otomatis

Buka **Rekening Koran → Riwayat → Lihat Hasil / Preview**, atau pilih dokumen pada Spreadsheet Mapping/PDF OCR Review. Tampilan kini menunjukkan:

- **Parsing**: persentase dan jumlah transaksi/baris/halaman yang diproses. Saat jumlah belum diketahui, indikator bergerak tanpa angka penyelesaian palsu.99%dapat berarti finalisasi hasil;100%berarti hasil tersimpan dengan bukti integritas yang sah.
- **Validasi**: persentase pemeriksaan wajib yang lulus, misalnya12/13=92%atau13/13=100%. **Belum dinilai** berarti proses belum selesai mengevaluasi, bukan jaminan valid atau kesalahan.
- **Status pengajuan**: otomatis diajukan review setelah parsing dan semua validasi100%, dengan hak akses/kebijakan tetap sah. Tidak perlu menekan Submit Review pada hasil yang sudah diajukan.

CSV Anda1cf8ae3b sudah **259/259transaksi, parsing100%, validasi13/13=100%, Diajukan review otomatis**. Refresh halaman untuk melihatnya. Tidak perlu upload ulang atau menjalankan parser lagi.

Jika tertulis **Perlu diperiksa**, lihat pemeriksaan yang belum lulus. Jika tertulis **Pengajuan otomatis tertahan**, administrator perlu memeriksa izin/perusahaan/kebijakan atau worker; jangan menebak/mengubah data agar angka menjadi100%. Pemeriksaan tidak tersedia/ambigu tidak dihitung lulus. Pengaturan teknis/manual hanya dipakai bila sumber memang memerlukan klarifikasi.

Setelah submitted, reviewer yang berbeda tetap memeriksa bukti; approver yang berbeda melanjutkan persetujuan keuangan sesuai aturan existing. Otomatisasi tidak menyetujui transaksi, tidak berarti Bank Matched, dan tidak mengubah SAP. Persentase validasi adalah kelulusan pemeriksaan sistem, bukan probabilitas kebenaran bisnis.

Untuk administrator: feature default aktif. FAROS_AUTO_SUBMIT_ON_VALID=false hanya untuk rollback/maintenance yang terkontrol; restart worker sesudah perubahan. Dokumen yang sudah diajukan tidak dibatalkan otomatis. Cache progress bukan bukti atau izin submit; jika cache gagal, original/result/audit tetap diproses melalui pemeriksaan normal.
