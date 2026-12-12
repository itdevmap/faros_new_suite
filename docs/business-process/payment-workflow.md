# Pembayaran SAP dan fingerprint

| Cakupan | Status |
|---|---|
| Baca dan rekonsiliasi Incoming Payment / Outgoing Payment existing | **IMPLEMENTED** |
| Approval, evidence signed dan claim FAROS | **IMPLEMENTED** untuk workflow lokal |
| Simulasi intent, attempt dan hasil posting | **PARTIALLY IMPLEMENTED** pada QA melalui autoload-dev |
| Posting live, UDF provenance, external confirmation dan closed loop | **PLANNED**. Menunggu kontrak, otorisasi dan sandbox |

Fingerprint rekening, checksum berkas, fingerprint mutasi, hash snapshot, dan identitas intent/attempt lokal punya cakupan berbeda. DocEntry/DocNum adalah identitas dokumen yang dibaca. Asal aplikasi pembuat payment membutuhkan provenance sendiri. Simulator dapat memverifikasi kontrak internal dan unknown outcome dengan fixture. Keberhasilan simulasi tidak mengonfirmasi perubahan di SAP.

Untuk fase live, tetapkan payload, scope company/source, izin aksi, live outstanding, idempotency, lookup existing, penanganan unknown outcome, konfirmasi DocEntry/DocNum dan refresh. Gunakan aturan SAP read-only saat ini sampai ada arsitektur yang disetujui.

Sumber [FarosPaymentIntent](../../faros-app/app/Models/FarosPaymentIntent.php), [FarosPaymentAttempt](../../faros-app/app/Models/FarosPaymentAttempt.php), [PaymentIntentPayload](../../faros-app/app/Services/Reconciliation/PaymentIntentPayload.php), [fixture posting](../../faros-app/tests/Fixtures/PaymentPosting), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php).
