> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Laporan implementasi rekonsiliasi FAROS

10 Desember 2026 WIB. Rekonsiliasi Bank sekarang dapat meneruskan mutasi approved yang unmatched ke kasus AR/AP. Kasus final Bank yang eligible dapat dikoreksi melalui reversal bertanda tangan. FAROS juga menguji lifecycle IP/OP mock dengan intent, klaim persisten, approval independen, verifikasi identitas dan recovery lookup. Tahap yang menulis ke SAP dan menutup rekonsiliasi dari hasil posting masih menunggu kontrak dan otorisasi.

## Status per fase

| Fase | Hasil |
|---|---|
| 00 · Selector | **WORKING.** Coverage objek, namespace, periode, pilihan eksplisit dan urutan publikasi sudah ditangani. Tie antara snapshot Bank dan AR/AP diregresi |
| 01 · Bank | **PARTIAL.** GL menggunakan kandidat tersimpan dari run yang sama. Reversal allocation approved yang eligible membuka kapasitas. Pembuat dapat membatalkan draft matching yang belum diajukan, termasuk draft stale yang menahan kapasitas. Paritas penuh group/workbench dari GL masih terbatas |
| 02 · Settlement | **PARTIAL.** Detail DP AR/AP membedakan gross draw dan paid native. Bukti IR yang tersedia dipakai oleh settlement existing. Histori DP/IR/FX kompleks tetap memerlukan evidence tambahan |
| 03 · Handoff | **WORKING untuk handoff lokal.** Workflow membawa mutasi canonical, namespace dan cutoff ke review AR/AP, dengan satu link aktif. Match existing, hasil ambigu dan cakupan tidak lengkap tertahan di Bank |
| 04 · Posting | **WORKING pada mock.** Validasi invoice terbuka dan kapasitas, approval independen, cakupan sumber, klaim persisten dan lookup yang wajib sebelum konfirmasi |
| 05 · Fingerprint | **WORKING pada mock.** UUID dan hash kanonik terkait case dan mutasi. Atribusi dan idempotency lintas SAP/gateway **BLOCKED** |
| 06 · Closed loop | **PARTIAL.** Timeout, mismatch dan recovery mock tercakup. Konfirmasi SAP, targeted sync pasca-posting, dan penyelesaian otomatis **BLOCKED** |
| 07 · Skenario tambahan | **PARTIAL.** Bukti pembayaran kartu yang tepat dapat dibuka dari Bank. Label fee, bunga dan refund bergantung pada GL lawan seimbang dan konfigurasi sumber. Refund ke BP/CM/DP dan settlement kartu parsial/agregat belum lengkap |
| 08 · Workspace | **PARTIAL.** Tautan GL, reversal, penerimaan atau pelepasan saran matching, handoff, bukti DP/kartu dan status approval tersedia di ruang kerja FAROS. Kontrol posting live, detail fingerprint operasional dan status sync belum tersedia |
| 09 · QA | **299 tes dan 2.496 assertion lulus** pada regresi akhir, termasuk 59 unit test dan 240 feature test. Enam kombinasi halaman/viewport lulus smoke test Chrome dari hasil render sintetis |
| 10 · Verifikasi | Sembilan temuan dipetakan ke implementasi, hasil uji dan pekerjaan tersisa |

## Perubahan source dan operasi

Path berikut relatif terhadap `faros-app`.

| Area | Perubahan |
|---|---|
| File baru | `app/Services/Reconciliation/{BankAllocationReversal,BankDocumentHandoff,CreditCardBankEvidence,DownPaymentEvidence,PaymentIntentPayload}.php`, `app/Models/{FarosPaymentIntent,FarosPaymentAttempt}.php`, `tests/Fixtures/PaymentPosting/{PaymentPosting,PaymentPostingGateway,MockPaymentPostingGateway}.php` |
| Pembaca snapshot | `SapSnapshot`, `SnapshotEvidence`, `SapActivityWindow`, `DocumentReconciliationController`, `ArWorkspace`, `ApWorkspace`, dashboard dan pembaca Bank/Working Capital memakai coverage dan/atau urutan publikasi sesuai jalurnya |
| Mesin keuangan | `BankReconciliation`, `ReconciliationWorkflow`, `BankCandidateGraph`, `BankMatchingWorkbench`, `SmartBankMatching`, `BankAllocationDocuments`, `HoldingReconciliation`, `CashEvidence`, `ArAnalysis`, `ApAnalysis`, `FinancialEvidenceProjection`, serta proposal AR/AP memakai evidence, handoff atau kapasitas yang diperbarui |
| Migrasi | `database/migrations/2026_12_10_180000_create_faros_payment_intents.php` menambah `faros_payment_intents` dan `faros_payment_attempts`. Handoff dan reversal memakai audit trail dan snapshot yang tersedia. Migrator dijalankan pada MySQL QA loopback |
| Route/controller | `POST /bank/handoffs` memakai `BankReconciliationController`. Reversal memakai `POST /bank/cases` dengan jenis reversal serta transisi case Bank. Parameter `gl_key` meneruskan kandidat ke workspace Bank existing. Simulasi dieksekusi melalui service QA |
| Permission | Fixture QA mendaftarkan `payments.mock.execute` pada katalog pengujian dan memberi grant eksplisit pada aktor sintetis. Handoff dan reversal mengikuti akses Bank dan AR/AP. Approval simulasi memakai permission approve domain serta aktor berbeda dari pembuat intent |
| Worker/scheduler | Matching, proses berbasis publikasi dan refresh read-only memakai worker yang tersedia. Otomasi dapat menyerahkan kandidat exact ke review independen. Adapter pembayaran belum terdaftar sebagai job. Trigger upload/parsing tetap merupakan tahap intake |
| UI | `bank-gl-analysis.blade.php`, `bank-workbench.blade.php`, `bank.blade.php`, workspace AR/AP dan `documents.blade.php`. Partial baru `bank-handoff-context`, `down-payment-evidence` dan `payment-posting-status`. Kasus approved menampilkan approval FAROS dan ketersediaan posting SAP |
| Pengujian | Ditambah `ReconciliationSnapshotSelectionTest`, `BankReconciliationCompletionTest`, `BankDocumentHandoffTest`, `DownPaymentEvidenceTest`, `PaymentPostingMockTest`, serta kasus klasifikasi pada `BankCandidateGraphV2Test` |

## Deployment, pemulihan dan pekerjaan tersisa

- Sebelum rilis, backup database dan audit stream, terapkan migrasi dengan akun migrator terpisah, lalu verifikasi route, Blade dan queue existing pada staging. Simulator dimuat oleh PHPUnit melalui autoload development dan wajib memakai schema QA. `FAROS_SAP_BANK_COUNTER_CATEGORIES_JSON` memetakan source ID → kode GL lawan → kategori `bank_fee`, `interest_income`, `interest_expense`, `refund_in`, atau `refund_out`. Default kosong. Hubungan dengan BP atau dokumen sumber refund masih memerlukan bukti tersendiri.
- Untuk rollback, gunakan diff milik pekerjaan ini, pertahankan tabel intent dan audit yang sudah berisi bukti. Code lama yang baru membaca alokasi bisa kehilangan pemahaman reversal. Jika reversal sudah dipublikasikan, pertahankan aturan kapasitas efektif atau hentikan tindakan matching pada scope terdampak sampai perbaikan diterapkan. Hindari rollback DDL destruktif pada evidence yang sudah disimpan.
- Untuk outcome ambigu, periksa identity yang sama melalui lookup. Klaim attempt, rujukan mutasi dan riwayat audit tetap tersedia. Untuk gangguan refresh kelak setelah pembayaran terkonfirmasi, ulangi tahap refresh dan verifikasi evidence menurut kontrak.
- Live posting memerlukan kontrak gateway resmi untuk IP/OP, mapping field dan UDF/provenance, sandbox dan otorisasi write terpisah, serta lookup dan semantik retry yang disepakati. Setelah tersedia, implementasikan adapter/worker live, recheck saldo live, verifikasi DocEntry/DocNum, refresh read-only terarah dan finalisasi rekonsiliasi. Uji posting ganda lintas proses dan aplikasi, timeout, cancellation, invoice close, kegagalan sync dan audit round trip.

## Bukti rilis QA

Putaran gabungan yang sebelumnya gagal membuka konflik selector snapshot, perubahan partisi di working tree, kebutuhan worker tampilan, dan draft yang menahan kapasitas setelah snapshot berubah. Regresi akhir dijalankan dengan PHPUnit 12.5.44 dan PHP 8.5.11 selama 3 menit 50,209 detik pada MySQL QA loopback port 3306. Query agregat setelah pengujian mengembalikan nol intent, attempt, kasus, alokasi Bank, dan job pada schema QA. Putaran awal, retry dan skenario yang masih parsial tercatat pada matriks uji. Migrasi hanya diterapkan pada schema QA dalam pekerjaan ini.

[Matriks temuan REC-01–REC-09](reconciliation-feature-matrix.md) · [Rencana](reconciliation-implementation-plan.md) · [Matriks uji](../testing/reconciliation-e2e-test-matrix.md) · [Arsitektur posting](../architecture/sap-payment-posting-architecture.md) · [Fingerprint](../architecture/faros-transaction-fingerprint.md)
