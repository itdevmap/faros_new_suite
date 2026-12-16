# Dokumen Bank dan rekening koran

**IMPLEMENTED** untuk upload, parsing dan approval. Cakupan OCR setiap penerbit **NOT VERIFIED**.

Dokumen Bank memiliki tiga tab utama. **Inbox Masuk** memuat daftar dokumen dan akses ke Kartu Kredit, Upload Manual, PDF OCR Review, serta Spreadsheet Mapping sesuai izin. **Review & Approval** memuat pemeriksaan dan persetujuan. **Riwayat** memuat status impor dan pemeriksaan keamanan.

1. Pilih rekening berizin dan unggah PDF, CSV atau XLSX sesuai batas intake. Attachment juga dapat berasal dari [Email Inbox](email.md).
2. Berkas masuk karantina privat dan dipindai. Parsing memakai bukti bersih. PDF dapat membutuhkan OCR. CSV/XLSX memiliki deteksi atau mapping sesuai kontrak parser.
3. Review memeriksa periode, tanggal, currency, rekening, running balance dan saldo awal/akhir. Approval memublikasikan snapshot dan mutasi canonical.
4. Fingerprint mutasi serta link snapshot melindungi ledger dari penghitungan ulang saat dokumen overlap. Mutasi approved menjadi input [Rekonsiliasi Bank](bank-reconciliation.md).

Gunakan status scan/parse dan Riwayat untuk melacak pekerjaan antre atau penolakan. Sumber [StatementIntake](../../faros-app/app/Services/Intake/StatementIntake.php), [StatementParsing](../../faros-app/app/Services/Parsing/StatementParsing.php), [StatementWorkflow](../../faros-app/app/Services/Parsing/StatementWorkflow.php). Lihat [konfigurasi scanner](../operations/configuration.md).
