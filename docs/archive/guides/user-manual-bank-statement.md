> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

## MAYBANK CSV tanpa header

Dokumen PMI #48780d22 sudah diproses ulang tanpa upload ulang:1transaksi, parsing100/validasi100, otomatis diajukan review. Buka PMI/Production > Rekening Koran > Riwayat Import > Lihat Hasil / Preview. Refresh Ctrl+F5 bila masih menampilkan attempt lama. Review dan approval keuangan tetap terpisah.

Untuk file MAYBANK23kolom tanpa judul kolom, buka bagian CSV MAYBANK tanpa judul kolom, periksa urutan yang ditampilkan terhadap sumber/M2E, centang konfirmasi, lalu Konfirmasi Mapping & Proses MAYBANK. Persetujuan arti kolom tercatat hanya pada dokumen/mapping tersebut. Baca Otomatis berikutnya pada dokumen yang sama mempertahankan mapping terkonfirmasi. File bank lain atau format berbeda tidak otomatis memakai mapping ini. Sistem menolak tanggal ambigu, perubahan struktur atau saldo yang tidak sesuai. Ekspor dengan header tetap menggunakan pengenalan CSV biasa.

## Konfirmasi tanggal dan perbedaan nol rekening

PANIN PMI yang dikonfirmasi DD/MM/YYYY sudah diproses ulang. DANAMON yang dikonfirmasi memiliki dua nol tambahan pada sumber diterima melalui bukti konfirmasi khusus sumber, bukan penghapusan nol secara umum. Panel review menjelaskan asal konfirmasi. Kedua dokumen parsing/validasi100 otomatis masuk review; pilih perusahaan PMI dan Production lalu buka Riwayat Import > Lihat Hasil / Preview. Review dan approval keuangan tetap dilakukan melalui tindakan terpisah sesuai izin. Upload asli tidak perlu diulang.

Konfirmasi identitas membutuhkan admin.companies dan bank.statement.upload pada perusahaan terkait, audit sah dan dokumen bersih. Konfirmasi terikat nomor lengkap, rekening/perusahaan/environment/currency dan checksum sumber; nomor/lingkup lain tidak ikut diloloskan. MAYBANK tanpa header memerlukan ekspor berjudul kolom atau layout resmi terverifikasi.

<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->
Nomor rekening pada tampilan FAROS kini disamarkan dengan **6 digit terakhir**, misalnya `••••000123`. Berlaku pada pilihan upload, identitas rekening, riwayat/filter, rekonsiliasi, pilihan rekening AR, Working Capital/funding dan laporan baru. Angka nol di depan akhiran tetap tampil. Tekan Ctrl+F5 jika masih melihat4digit; tidak perlu mendaftarkan ulang rekening atau mengupload dokumen lagi. Pilih juga perusahaan/bank/environment yang benar; akhiran6digit tidak selalu unik. Nomor lengkap tetap terenkripsi dan tidak ditampilkan. Rekening pendek lama tidak ditambah angka buatan; jika sumber identitas tidak tersedia, UI menampilkan??????. Arsip laporan immutable yang dibuat sebelumnya mempertahankan label aslinya.
<!-- /SIX_DIGIT_ACCOUNT_DISPLAY -->

## Pembacaan Excel ? 12 Desember 2026

Upload dan baca otomatis `.xls` serta `.xlsx` kini memakai alur scan, mapping, persentase dan Submit Review existing. Panduan lengkap: [BANK_EXCEL_IMPORT.md](BANK_EXCEL_IMPORT.md). Approval tetap terpisah; gunakan file bank asli, jangan sekadar mengganti ekstensi.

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

Status Bersih bukan approval keuangan dan tidak mengubah SAP. Tidak ada OCR/download untuk dokumen karantina. Panduan administrator: [Windows/runtime scanner dan worker](WINDOWS_INTAKE_RUNTIME.md).


### 12 Desember 2026 - saldo Excel hasil perhitungan

XLS/XLSX tanpa label saldo dapat dihitung dari saldo berjalan jika total dan frekuensi debit/kredit pada laporan bank membuktikan kelengkapan. Lihat label **Dihitung dari mutasi** pada Preview. Saldo awal bukan saldo setelah transaksi pertama; sistem memakai saldo pertama + debit - kredit. File/attempt lama tetap utuh. Parsing dan validasi 100% mengajukan review sesuai guard existing; approval keuangan terpisah. Petunjuk lengkap: [BANK_EXCEL_IMPORT.md](BANK_EXCEL_IMPORT.md#saldo-hasil-perhitungan-dari-laporan-tanpa-label-saldo).


## 12 Desember2026 - Mengaktifkan scan dan parsing

Buka **Rekening Koran**. Panel **Scan & Parsing** menampilkan status worker yang terpisah dari SAP. Admin dapat menekan **Aktifkan Scan & Parsing** saat tidak aktif, atau **Aktifkan Penjaga Worker** untuk worker lama. Penjaga mengaktifkan kembali worker sesudah recycle memori/waktu dengan percobaan gangguan yang dibatasi. Pengguna lain melihat status dan menghubungi Admin. Gunakan **Periksa status** atau Ctrl+F5 setelah perubahan. Dokumen yang sudah tersimpan tidak perlu diupload ulang hanya karena worker berhenti.

Parsing100%, validasi100%, sudahdireview dan sudahdisetujui merupakan tahap berbeda. Dua BCA PMI yang dilaporkan (111444e0 dan4a1dd181) kini selesai parsing/validasi setelah konfirmasi format tanggal dari pengguna; approval tetap mengikuti kewenangan terpisah. Ketidaksesuaian nomor rekening Danamon dan format Maybank tanpa judul tetap membutuhkan bukti bank. Lihat [panduan lengkap dan hasil per dokumen](INTAKE_WORKER_AUTOMATIC_RECOVERY.md).
