> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Latest behavior — progress and automatic submission

Parsing/validation percentages now shown separately;100/100 automatically submits to review with existing rights/policy. ExistingCSV1cf8ae3b259rows already submitted; no manual submit/reparse needed. Financial review and approval remain independent. See [user guide](parse-progress-auto-submit-user-guide.md). Older draft/manual-submit steps below are historical where automation now applies.

# Membaca rekening koran CSV secara otomatis

1. Upload melalui **Rekening Koran → Upload Manual**, pilih rekening yang benar. Tidak perlu menentukan kolom atau format lebih dahulu.
2. Tunggu pemeriksaan keamanan dan pembacaan otomatis. Buka **Riwayat → Lihat Hasil / Preview** pada dokumen tersebut.
3. Periksa tabel transaksi dan panel **Validasi Sumber & Pemisahan Tugas**. Sistem menjelaskan bila DB/CR dipisah menjadi debit/kredit dan tahun diambil dari periode sumber.
4. Setelah sesuai file bank asli, lanjutkan **Submit Review**. Review/approval oleh pengguna berwenang yang berbeda tetap diperlukan. Preview/draft bukan hasil rekonsiliasi.

Untuk file yang sudah diupload, buka **Spreadsheet Mapping**, pilih dokumen dan **Buka Dokumen**. Jika belum mempunyai hasil, tekan **Baca CSV Otomatis & Tampilkan Preview**. Saat pekerjaan berjalan tombol terkunci; riwayat proses memperlihatkan hasil sebenarnya. Setelah selesai pilih **Lihat sumber & versi** jika preview belum diperbarui. Tidak perlu upload ulang.

CSV pengguna prefix1cf8ae3b sudah diproses ulang otomatis:259transaksi,draft,semua pemeriksaan sumber/saldo lulus. Cukup buka hasilnya; jangan menjalankan ulang hanya untuk melihat preview. File asli dan checksum tetap sama.

Pengaturan manual berada dalam **Pengaturan lanjutan**, bukan langkah wajib. Format yang tidak dikenal atau ambigu dihentikan dengan pesan yang aman. Jangan menebak arah transaksi, tahun, mata uang atau saldo; periksa dokumen sumber dan minta bantuan administrator bila diperlukan. Untuk gabungan nominal, DB=debit/uang keluar dan CR=kredit/uang masuk; hasil tetap diuji terhadap saldo berjalan.

Format tanggal tanpa tahun memerlukan periode eksplisit pada sumber. Missing header rekening/mata uang/saldo tidak diisi otomatis dari master akun. Status **Bukti sumber belum lengkap** berarti belum boleh dilanjutkan ke approval, meskipun baris preview sudah terbaca. Identitas rekening, mata uang, cutoff, saldo, duplikasi, scope dan pemisahan tugas selalu diperiksa.

Keamanan upload tetap mengikuti [panduan Windows/runtime](windows-intake-runtime.md). File karantina tidak boleh dibaca sebelum scan bersih. Tidak ada perubahan atau posting SAP.
