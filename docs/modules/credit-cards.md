# Kartu Kredit

**IMPLEMENTED** untuk master, intake dan workflow dokumen kartu. Kualitas semua format penerbit dan settlement kompleks **PARTIALLY IMPLEMENTED**.

Di **Dokumen Bank → Inbox Masuk**, pilih **Kartu Kredit** pada filter **Jenis dokumen** untuk melihat daftar tagihan. Pilih baris tagihan untuk membuka detail dalam dialog. CSV, XLSX, dan PDF harus lolos pemeriksaan format, scanner dan parser. Review, koreksi dan approval menyimpan dokumen, parse run, transaksi serta snapshot kartu tersendiri. PDF gambar membutuhkan OCR yang sesuai.

Master Kartu Kredit memakai issuer/bank, company, currency, identitas terbatas dan GL opsional. Evidence kartu dapat membantu Rekonsiliasi Bank jika scope dan proof memenuhi syarat. Lihat [Master Data](master-data.md) dan [Bank](bank-reconciliation.md).

Sumber [CreditCardDocumentController](../../faros-app/app/Http/Controllers/CreditCardDocumentController.php), [CreditCardDocuments](../../faros-app/app/Services/Intake/CreditCardDocuments.php), [CreditCardParser](../../faros-app/app/Services/Parsing/CreditCardParser.php), [CreditCardBankEvidence](../../faros-app/app/Services/Reconciliation/CreditCardBankEvidence.php).
