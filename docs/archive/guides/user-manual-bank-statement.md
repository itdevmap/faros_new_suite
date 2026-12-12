> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Latest behavior — progress and automatic submission

Parsing/validation percentages now shown separately;100/100 automatically submits to review with existing rights/policy. ExistingCSV1cf8ae3b259rows already submitted; no manual submit/reparse needed. Financial review and approval remain independent. See [user guide](parse-progress-auto-submit-user-guide.md). Older draft/manual-submit steps below are historical where automation now applies.

# Pembaruan CSV otomatis — 17 November 2026

CSV sekarang dibaca otomatis setelah scan bersih. Buka Rekening Koran → Riwayat → Lihat Hasil / Preview; manual mapping menjadi pengaturan lanjutan. Import pengguna1cf8ae3b sudah259transaksi/draft dan semua validasi lulus, tidak perlu upload/mapping ulang. [Panduan pengguna CSV otomatis](csv-auto-mapping-user-guide.md). Review/approval independen tetap wajib; tampilan draft belum berarti bank matched.

## Implementasi Phase04 terbaru

Upload privat/Gmail OAuth operasional telah tersedia; lihat USER_MANUAL_INTAKE_GMAIL.md. Parsing, koreksi dan approval pada langkah desain di bawah tetap milik Phase05 sampai delivery-nya tercatat.

# User Manual — Bank Statement Intake

1. Pilih Company dan akun bank.
2. Pada menu **Rekening Koran** pilih tab **Email Inbox** (Ambil Sekarang/Auto Schedule) atau **Upload Manual** (PDF, CSV, XLS, XLSX).
3. Email menampilkan daftar lampiran; pilih dokumen yang tepat; jangan percaya pengirim tanpa pemeriksaan.
4. PDF digital diekstrak dari text layer; PDF scan memakai OCR; CSV/XLSX memakai **Column Mapping** (tanggal, referensi, deskripsi, debit, kredit, saldo).
5. Masuk tab **Review & Validasi**: lihat dokumen asli, hasil baris transaksi, confidence dan bukti sumber.
6. Koreksi kesalahan; validasi saldo awal + total kredit - total debit = saldo akhir, dedupe, dan completeness.
7. Submit Review lalu approver setujui. **Approved for Reconciliation** hanya membuka penggunaan transaksi, tidak berarti matched SAP.
8. Monitoring task progress dan history/failed reasons; ulang proses hanya secara idempotent.

Exceptions: PDF password-protected, missing pages, inconsistent running balance, overlapping statements, sender spoofing, CSV wrong column delimiter, corrupted Excel, no bank owner mapping.


## Pemeriksaan keamanan upload (17 November 2026)

Buka **Rekening Koran → Riwayat** pada mode operasional dan pilih environment/rekening sesuai akses. Upload berhasil berarti file tersimpan privat, belum berarti bersih. Tabel menampilkan keamanan, status antrean, upload/mulai/selesai scan dalam WIB, pesan aman, dan hasil parser terpisah. Loader tanpa persentase muncul saat scanner berjalan; status diperbarui setiap lima detik tanpa reload penuh.

- **Menunggu scan**: antrean tersimpan; bila tertulis Worker berhenti, administrator menjalankan startup/worker. Upload ulang tidak diperlukan.
- **Sedang diperiksa**: jangan mengulang upload atau menekan proses lain.
- **Bersih**: download privat diizinkan dengan bukti scan/checksum yang sah; parser otomatis diminta. Mapping/validasi bank dapat tetap memerlukan penyesuaian melalui Spreadsheet Mapping/PDF OCR Review.
- **Berbahaya / ditolak**: file tidak diteruskan dan tidak boleh di-retry untuk membebaskannya. Hubungi administrator untuk tindak lanjut sumber file.
- **Pemeriksaan gagal**: file tetap di karantina; periksa timeout, akses storage atau integritas melalui administrator.
- **Scanner belum siap**: administrator memperbaiki executable/definisi virus terlebih dahulu.

**Ulangi Scan** muncul hanya untuk pengguna dengan bank.statement.upload pada perusahaan terkait, setelah scanner sehat dan scan gagal atau lease scan terputus sudah habis. Muat ulang setelah konfigurasi diperbaiki. Tombol terkunci saat pengiriman untuk mencegah double submit; server tetap memeriksa state dan izin terkini. File asli dipertahankan, bukan dihapus. Admin konfigurasi dapat melihat kode penyebab aman pada riwayat; path filesystem dan output antivirus tidak dibuka ke pengguna.

Status Bersih bukan approval keuangan dan tidak mengubah SAP. Tidak ada OCR/download untuk dokumen karantina. Panduan administrator: [Windows/runtime scanner dan worker](windows-intake-runtime.md).
