> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Latest behavior — progress and automatic submission

Parsing/validation percentages now shown separately;100/100 automatically submits to review with existing rights/policy. ExistingCSV1cf8ae3b259rows already submitted; no manual submit/reparse needed. Financial review and approval remain independent. See [user guide](parse-progress-auto-submit-user-guide.md). Older draft/manual-submit steps below are historical where automation now applies.

# Pembaruan CSV otomatis — 17 November 2026

CSV sekarang dibaca otomatis setelah scan bersih. Buka Rekening Koran → Riwayat → Lihat Hasil / Preview; manual mapping menjadi pengaturan lanjutan. Import pengguna1cf8ae3b sudah259transaksi/draft dan semua validasi lulus, tidak perlu upload/mapping ulang. [Panduan pengguna CSV otomatis](csv-auto-mapping-user-guide.md). Review/approval independen tetap wajib; tampilan draft belum berarti bank matched.

# Parsing, OCR dan approval rekening koran — Phase05

Buka profil → Rekening Koran Operasional, atau `/workspace/statements?mode=operational`. Preview lokal yang sebelumnya diterima tetap terpisah. Semua data operasional dibatasi company grant dan environment. Admin konfigurasi tidak otomatis berhak membaca dokumen atau melakukan approval.

1. Daftarkan company/rekening yang benar, termasuk mata uang dan identitas header sumber. Upload PDF, UTF8 CSV atau XLSX; tunggu scanner malware. Scanner yang belum tersedia/gagal tetap karantina. Jangan mengubah status database untuk meloloskan dokumen.
2. Pilih dokumen pada PDF OCR Review atau Spreadsheet Mapping. Download asli hanya melalui akses privat. PDF ditampilkan sebagai gambar PNG autentikasi, bukan URL publik. Periksa semua halaman asli.
3. Pilih delimiter, tanggal, locale angka, arah urutan, sheet dan mapping header. Klik Jalankan Parsing. Worker `php artisan queue:work --queue=parsing,intake,gmail,sap,default --timeout=600` dan scheduler `php artisan schedule:work` diperlukan. Progress adalah halaman aktual; gagal menyediakan kode error dan dapat diminta ulang dengan request baru. Approval interpretasi lama tetap terlindungi.
4. CSV/XLSX mengikuti angka asli: perbaiki mapping atau minta export resmi pengganti. Jangan mengedit angka agar saldo cocok. PDF/OCR memungkinkan koreksi transkripsi oleh maker, dengan alasan, versi dan riwayat sebelum/sesudah terenkripsi. Koreksi bukan bukti independen bahwa source benar. OCR Windows tidak menyediakan confidence numerik; periksa O/0 dan I/1 pada referensi.
5. Header asli harus memberikan rekening, currency, periode, saldo awal/akhir. Semua halaman/baris harus terbaca, tanggal valid, saldo berjalan dan persamaan closing cocok. Nilai hilang tetap belum tersedia. Layout bank yang belum didukung harus diperbaiki parser/template-nya; jangan menganggap extraction parsial lengkap.
6. Maker Submit Review; reviewer berbeda memeriksa source dan Review Bukti atau Kembalikan ke Maker; approver ketiga dengan approval company grant memilih Approve for Reconciliation. Versi stale, perubahan source, review unsigned, role dicabut, parse pending dan bukti tidak lengkap diblokir server.
7. Approval membuat snapshot immutable dan transaksi bank kanonik. Dokumen resmi bertumpang tindih menghubungkan transaksi sama, bukan menggandakan mutasi. Konflik periode/saldo/transaksi diblokir. Approval ini belum Bank Matched, AR/AP settled atau saldo cut-off Working Capital terverifikasi.

Kemampuan lokal: Smalot PDFParser untuk text layer; Windows.Data.Pdf/Windows.Media.Ocr untuk scanned PDF bila tersedia, maksimum50 halaman/10.000 baris/2MB teks/10MB file sesuai validasi intake. Windows en-US telah dieksekusi pada fixture sintetis, bukan bank live. Linux perlu adapter OCR/render lain sebelum digunakan; jangan menganggap dependency tersedia. Angka DEC20,4 exact; presisi lebih dari4 ditolak, bukan dibulatkan diam-diam.

Preview gagal menyediakan pesan dan download source bersih. Periksa renderer native, izin cache/temp dan path. Source checksum gagal membutuhkan investigasi/restore backup oleh Admin, bukan overwrite file yang telah diaudit. Populated snapshot/audit tidak boleh dihapus untuk rollback.

SAP Testing, Gmail consent dan malware scanner nyata belum tersedia. Positive scanner contract hanya digunakan pada automated/isolated Testing fixture dan dicatat sebagai `qa.scanner_contract`; itu bukan hasil antivirus nyata atau bukti bank live. Data sintetis diberi label pada halaman review. Jangan memasukkan fixture ke production.
