# Pembayaran SAP dan fingerprint

| Cakupan | Status |
|---|---|
| Baca dan rekonsiliasi Incoming Payment / Outgoing Payment existing | **IMPLEMENTED** |
| Approval, evidence signed dan claim FAROS | **IMPLEMENTED** untuk workflow lokal |
| Usulan IP/OP dari Temuan | **IMPLEMENTED** sampai persetujuan lokal FAROS |
| Simulasi intent, attempt dan hasil posting | **PARTIALLY IMPLEMENTED** pada QA melalui autoload-dev |
| Posting melalui middleware IP ke CompanyDB dummy Z | **IMPLEMENTED** melalui submit manual setelah approval dan konfigurasi sumber |
| Posting OP, UDF provenance dan closed loop | **PLANNED**. Menunggu kontrak dan tahap integrasi terkait |

Fingerprint rekening, checksum berkas, fingerprint mutasi, hash snapshot, dan identitas intent/attempt lokal punya cakupan berbeda. DocEntry/DocNum adalah identitas dokumen yang dibaca. Asal aplikasi pembuat payment membutuhkan provenance sendiri. Simulator dapat memverifikasi kontrak internal dan unknown outcome dengan fixture. Keberhasilan simulasi tidak mengonfirmasi perubahan di SAP.

Untuk fase live, tetapkan payload, scope company/source, izin aksi, live outstanding, idempotency, lookup existing, penanganan unknown outcome, konfirmasi DocEntry/DocNum dan refresh. Gunakan aturan SAP read-only saat ini sampai ada arsitektur yang disetujui.

## Usulan IP/OP dari Temuan

Alur ini tersedia di **Rekonsiliasi AR/AP - Bank → IP/OP Otomatis** dan **Rekonsiliasi Bank → Temuan → Usulan IP/OP**. Pilih rekening dan periode mutasi. Pembaca memverifikasi rekening koran, pasangan bank–JE, dan invoice dalam snapshot FAROS dari sumber SAP yang sama. Mutasi masuk yang melunasi invoice A/R menjadi usulan **Incoming Payment (IP)**. Mutasi keluar yang melunasi invoice A/P menjadi usulan **Outgoing Payment (OP)**. Satu usulan mencakup satu invoice, satu rekening terpilih, dan satu atau beberapa mutasi beserta baris JE dan nominal alokasi.

### Riwayat IP/OP terkonfirmasi SAP

Panel riwayat memakai tanggal konfirmasi API dalam WIB. Hanya respons final yang membuktikan pembayaran SAP boleh menghasilkan baris riwayat. Pembaca mengambil konfirmasi tersimpan dan bukti usulan yang sudah disetujui, termasuk invoice AR/AP, mutasi, baris JE, dan nominal saat diajukan. JE pembayaran yang dikonfirmasi API ditampilkan sebagai field tersendiri jika tersedia. Approval lokal, timeout, dan status kirim yang belum pasti tidak menjadi riwayat pembayaran SAP.

Konektor IP memanggil `PaymentApiHistory::recordConfirmed` setelah menerima respons HTTP sukses dengan `returncode` 200, `companydb` yang sama, identitas `NoIP`, customer dan invoice yang sesuai pada `json_sap`, serta `docentry` dan `docnum` yang valid. Bentuk internal mencakup ID request FAROS, CompanyDB terverifikasi, tipe IP/OP, DocEntry, DocNum dan JE pembayaran jika tersedia. Respons mentah tidak ditampilkan atau disimpan sebagai log.

Migrasi `2026_12_30_210000_create_payment_api_receipts` menambah relasi satu-ke-satu dari `payment_api_receipts.proposal_id` ke usulan. Receipt mencatat `sap_data_source_id`, `module`, `request_id`, `sap_doc_entry`, `sap_doc_number`, `sap_journal`, `confirmed_at` (UTC), dan `content_hash`. ID request unik per sumber, identitas dokumen SAP unik per sumber dan modul, dan replay konfirmasi yang identik memakai baris pertama. Audit `payment.api_posting_confirmed` mengikat receipt ke hash usulan. Rollback tabel hanya tersedia saat tabel kosong.

### Syarat usulan

- Setiap mutasi berasal dari rekening koran approved dan memiliki pasangan Bank–GL yang masih berlaku. JE manual memerlukan `DocumentReferences` ke JE pada invoice dan kode partner yang cocok. JE asli invoice memerlukan `Invoice.TransNum` serta origin invoice yang cocok. Relasi ambigu, referensi teks, dan kemiripan nominal tidak menjadi bukti untuk draft.
- Alokasi berasal dari satu rekening terpilih, company dan sumber yang sama, dengan mata uang, arah serta partner yang sesuai. Penggabungan lintas rekening belum tersedia.
- Jumlah alokasi, dihitung dengan desimal, harus tepat sama dengan saldo outstanding yang terverifikasi dan lebih besar dari nol. Invoice yang batal, sudah tertutup, punya saldo belum terbukti, atau memiliki alokasi yang tumpang tindih tetap menjadi Temuan untuk diperiksa. Untuk fase awal, pembayaran sebagian atau lebih tidak menghasilkan usulan otomatis.
- Mutasi yang terhubung ke JE asal IP/OP atau ke JE yang dirujuk IP/OP yang masih berlaku tidak dibuatkan usulan baru. Referensi invoice ke IP/OP yang belum dapat dijelaskan juga menahan usulan. Pembayaran terdahulu aman jika aplikasi ke invoice yang sama, mitra, mata uang, dan nominal terbukti, tanggal aplikasi mendahului mutasi pertama, serta nominalnya sudah tercermin pada `PaidToDate`. Perlakuan clearing untuk kas yang sudah dicatat perlu disepakati sebelum membuka tahap pengiriman.

Rincian temuan menunjukkan status invoice Open, outstanding, total alokasi, dan selisih. Invoice Open dengan selisih nominal tetap terhitung pada pesan pemeriksaan, tanpa tindakan membuat usulan.

### Review dan approval lokal

1. FAROS menyiapkan draft dari bukti yang terkunci. Draft mencatat invoice, saldo outstanding, setiap mutasi dan baris JE, total, mata uang, snapshot sumber, serta identitas usulan.
2. Reviewer memeriksa identitas invoice dan alokasi. Approver menyetujui versi yang sudah direview. Pembuat, reviewer, dan approver harus tiga pengguna berbeda dengan hak `ar.*` atau `ap.*` dan akses ke company terkait.
3. FAROS membaca ulang bukti saat review dan approval. Jika snapshot, alokasi atau saldo berubah, pembuat membatalkan usulan lama dan menyiapkan draft kembali. Pembatalan menyimpan audit dan melepas klaim draft. Satu invoice dan kaki alokasi yang sama hanya dapat diklaim sekali untuk satu sumber.
4. **Disetujui di FAROS** mencatat keputusan lokal. Pengguna berizin membuka **Siapkan pengiriman IP**, memilih Cash Flow, lalu mengirim secara eksplisit. Riwayat SAP bertambah setelah API mengonfirmasi dokumen.

### Bentuk data internal sementara

Pratinjau payload tersedia bagi pengguna berhak approval setelah usulan disetujui. `DocDate`, `DocDueDate`, `TaxDate`, dan `TransferDate` memakai tanggal berjalan saat pratinjau dibentuk di zona Asia/Jakarta. `Project` berisi string kosong dan `Remarks` memakai `Comments` invoice AR/AP di snapshot yang terikat pada usulan. Jika `Comments` tidak tersedia, remark berisi string kosong. `WTax`, `Disc`, dan `FeeTransfer` memakai angka `0` sesuai format contoh API. `User` memakai `users.nik` milik pengguna pada sesi yang melakukan aksi. Nilainya bertipe string agar nol di depan tetap utuh. Bila akun belum punya NIK, pratinjau menampilkan `User: null` dan mencatat `User` di `pending`.

Pratinjau IP menampilkan data sumber sebelum pemilihan Cash Flow. Saat submit, `NoIP` stabil dengan format `IP.FAROS.` diikuti UUID usulan tanpa tanda hubung, `TipeIncoming` memakai `FAROS_Z_PAYMENTS_IP_TYPE` dengan nilai awal `2`, dan `TransferAccount` memakai `FormatCode` CoA terverifikasi atau kode GL rekening yang terverifikasi jika format tidak tersedia. Nominal dikirim sebagai angka desimal JSON eksak. Pratinjau OP hanya menampilkan field bersama sampai skema request OP diterima.

Contoh berikut memakai dua mutasi sintetis untuk satu invoice A/R. Ini rancangan data internal dari langkah persiapan FAROS. Nama field, autentikasi, URL, metode HTTP, respons, dan pemetaan ke API existing ditentukan saat kontrak API tersedia.

```json
{
  "schemaVersion": 1,
  "proposalRef": "DEMO-IP-001",
  "companyDb": "Z_FAROS_DUMMY",
  "environment": "Testing",
  "paymentType": "IP",
  "currency": "IDR",
  "partnerRef": "ZCUSTOMER01",
  "invoiceRef": "ZAR-101",
  "expectedOutstanding": "1000000.0000",
  "amount": "1000000.0000",
  "bankAllocations": [
    {
      "mutationRef": "ZBANK-001",
      "bankAccountRef": "ZACCOUNT-01",
      "journalRef": "ZJE-301",
      "journalLine": 0,
      "amount": "450000.0000"
    },
    {
      "mutationRef": "ZBANK-002",
      "bankAccountRef": "ZACCOUNT-01",
      "journalRef": "ZJE-302",
      "journalLine": 0,
      "amount": "550000.0000"
    }
  ]
}
```

### Isolasi uji dan status implementasi

Temuan, draft, review, dan approval lokal mengikuti izin rekonsiliasi serta pemetaan company dan sumber SAP di FAROS. Temuan dibaca dari snapshot tersimpan. Setelah penyimpanan usulan dimigrasikan, pembuat, reviewer, dan approver dapat bekerja pada sumber yang diizinkan masing-masing.

Pembatasan awalan `Z` berlaku untuk **pengiriman API berdasarkan CompanyDB SAP asli yang terpetakan pada rekening**. `FAROS_Z_PAYMENTS_ENABLED` mengaktifkan pemeriksaan allowlist pengiriman dan `FAROS_Z_PAYMENTS_COMPANY_DBS` berisi nama persis CompanyDB dummy, dipisahkan dengan koma.

| Jenis pembayaran | Rute internal FAROS | URL API middleware di `.env` |
|---|---|---|
| IP untuk invoice AR | `POST /bank/z-payment-proposals/{proposal}/submit/ip` | `FAROS_Z_PAYMENTS_IP_API_URL` |
| Pilihan Cash Flow IP | `GET /bank/z-payment-proposals/{proposal}/cash-flows` | `FAROS_Z_PAYMENTS_CASH_FLOW_API_URL` |
| OP untuk invoice AP | `POST /bank/z-payment-proposals/{proposal}/submit/op` | `FAROS_Z_PAYMENTS_OP_API_URL` |

Rute membutuhkan sesi aktif, CSRF, UUID usulan, dan `account_id`. Pemeriksaan memakai rekening dan usulan yang tersimpan serta hak approval perusahaan. Rute mengembalikan `403 PAYMENT_API_SOURCE_BLOCKED` untuk sumber di luar daftar, `409 PAYMENT_APPROVAL_REQUIRED` untuk usulan belum disetujui, dan `409 PAYMENT_TYPE_MISMATCH` untuk jenis pembayaran yang berbeda dari usulan. Rute lama `POST /bank/z-payment-proposals/{proposal}/submit` memilih jenis dari usulan untuk kompatibilitas.

URL tujuan dibaca dari konfigurasi server. URL pembayaran yang kosong mengembalikan `503 PAYMENT_API_UNCONFIGURED`. Pengirim tanpa NIK menerima `409 PAYMENT_SENDER_NIK_REQUIRED`. Nilai `User` dari klien diabaikan. Rute OP tetap mengembalikan `503 PAYMENT_API_ADAPTER_UNAVAILABLE` sampai kontrak OP tersedia.

FAROS mengambil Cash Flow lewat `POST` JSON `[ { "DB": "Z_PMI3" } ]`. CompanyDB berasal dari usulan. Respons harus mengembalikan `returncode` 200, `companydb` yang sama, dan `data` berisi `CFWId` serta `CFWName`. FAROS memuat daftar ketika pengguna membuka persiapan IP dan memvalidasi ulang `cash_flow_id` ketika submit. ID yang terverifikasi menjadi `CashFlowID` dalam payload IP. URL Cash Flow kosong mengembalikan `503 PAYMENT_CASH_FLOW_UNCONFIGURED` pada submit.

Sebelum POST pembayaran, FAROS memeriksa kembali bukti invoice, saldo, alokasi serta klaim yang tersimpan. Audit `payment.api_submission_started` menyimpan checksum payload dan identitas pengguna sebelum jaringan dipanggil. Satu usulan hanya boleh memulai satu POST. Jika koneksi terputus atau respons tidak meyakinkan, rute mengembalikan `409 PAYMENT_SUBMISSION_UNCONFIRMED` pada percobaan tersebut dan pada submit berikutnya. Operator perlu memverifikasi hasil berdasarkan `NoIP`; FAROS tidak membuat konfirmasi dari respons yang belum terbukti. Replay setelah konfirmasi membaca receipt lama.

Migrasi aditif memakai koneksi MySQL FAROS yang sudah dikonfigurasi. `z_payment_proposals` menyimpan namespace, rekening, snapshot, status, versi, tiga aktor dan bukti terenkripsi. `z_payment_claims` menyimpan kunci invoice dan kaki mutasi–JE unik per sumber, dengan relasi banyak-ke-satu ke usulan. Audit `payment.z_proposal_changed` mengikat isi usulan dan versinya. Rollback migrasi hanya tersedia untuk tabel usulan yang kosong.

Validasi fitur memakai schema QA FAROS yang sudah ada dan bukti sintetis. Tes memakai respons HTTP sintetis sesuai kontrak untuk Cash Flow dan IP. Pemeriksaan outstanding sebelum submit memakai bukti FAROS tersimpan. Penolakan berdasarkan saldo terkini, clearing dan lookup hasil eksternal mengikuti kemampuan middleware. Pengiriman sungguhan hanya diizinkan setelah CompanyDB dummy didaftarkan dan URL IP serta Cash Flow diisi.

Sumber [FarosPaymentIntent](../../faros-app/app/Models/FarosPaymentIntent.php), [FarosPaymentAttempt](../../faros-app/app/Models/FarosPaymentAttempt.php), [PaymentIntentPayload](../../faros-app/app/Services/Reconciliation/PaymentIntentPayload.php), [fixture posting](../../faros-app/tests/Fixtures/PaymentPosting), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php).
