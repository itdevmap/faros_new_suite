> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Arsitektur posting pembayaran SAP

## Batas integrasi

`SapClient` dan `SapPolicy` tetap menjadi jalur **baca** FAROS. Kontrak Gatekeeper v1 yang tersedia mendeskripsikan dispatcher dan transaksi demonstrasi, termasuk invoice dan jurnal. Operasi resmi untuk membuat Incoming Payment atau Outgoing Payment, memverifikasi hasil, dan memulihkan timeout belum tersedia untuk FAROS. Live posting berstatus **BLOCKED**. [Kontrak Gatekeeper v1](../../../../gatekeeper/docs/contracts/v1/openapi.yaml)

## Implementasi saat ini

1. `BankDocumentHandoff` memverifikasi mutasi approved, status unmatched, cakupan pencarian, dan scope. Intent hanya menerima kasus `document_review` yang sudah approved serta terkait dengan mutasi itu.
2. `PaymentIntentPayload` membangun payload kanonik dari invoice terbuka dengan BP dan currency yang sama. Nominal dibatasi oleh outstanding native, outstanding berbukti, kapasitas invoice lintas intent, dan sisa kas bank. Ruang lingkup mock adalah alokasi kas ke invoice dengan evidence lengkap.
3. `PaymentPosting` menyimpan intent di `faros_payment_intents` dan satu klaim pengiriman di `faros_payment_attempts`. `VALIDATED` memerlukan approval dari pengguna lain. Pada `READY_TO_POST`, versi sumber, izin approver, bukti dan payload diperiksa lagi sebelum klaim diperoleh.
4. `PaymentPostingGateway` memiliki operasi `submit` dan `lookup`. `MockPaymentPostingGateway` menyimpan simulasi dalam memori untuk pengujian. Intent dan klaim FAROS tetap persisten. Success memerlukan lookup dengan identity dan payload identik, dokumen aktif, dan referensi mock. Timeout mengarah ke `UNKNOWN_OUTCOME`. Recovery menjalankan lookup dengan identity yang sama dan memakai klaim yang sudah ada.
5. Simulator dan kontraknya berada di `tests/Fixtures/PaymentPosting` dengan autoload development. PHPUnit mengaktifkannya melalui konfigurasi dalam proses uji, `APP_ENV=testing`, schema yang lolos `TestDatabaseGuard`, dan permission eksplisit `payments.mock.execute`. Hasil mock berhenti pada `MOCK_CONFIRMED`. Halaman kasus operasional menampilkan approval FAROS dan ketersediaan posting SAP. Referensi mock hanya tersedia dalam fixture uji.

## Alur yang ditargetkan

```mermaid
flowchart LR
  B[Mutasi bank canonical] --> P[Proposal pembayaran]
  E[Snapshot dan evidence SAP] --> P
  P --> A[Review dan approval FAROS]
  A --> I[Payment intent dan percobaan persisten]
  I --> G[Adapter gateway]
  G --> V[Verifikasi object, identity dan allocation]
  V --> S[Refresh SAP read-only]
  S --> F[Rekonsiliasi Bank dengan bukti GL]
  G --> U[Outcome tidak diketahui]
  U --> V
```

Proposal menggunakan data kanonik dan alokasi kas persis. Kontrak live harus menetapkan jenis BP dan dokumen, cash direction, mapping field, nominal per dokumen, currency dan kurs, rekening GL, dan cara mencari transaksi dari identity. CM dan draw DP diperlakukan sebagai evidence settlement, dengan nominal kas terpisah. Preview payload mock tidak dapat dipakai sebagai kontrak SAP.

Approval FAROS, konfirmasi payment, publish snapshot dan alokasi final Bank merupakan tahap terpisah. Pada unknown outcome, recovery mencari bukti atas identity yang sama dan dapat meminta pemeriksaan manual. Kegagalan sync setelah konfirmasi tidak memulai posting baru.

## Gate UAT live

- Kontrak IP/OP resmi dan sandbox yang diotorisasi, dengan pemisahan akses produksi.
- Semantik idempotency, outcome timeout, lookup transaksi, respons error, cancellation, dan aturan pemulihan yang disepakati.
- Mapping UDF atau provenance gateway yang terbukti write/read round trip.
- Uji saldo live, closed invoice, BP, currency, GL, periode posting, alokasi dan persetujuan pengguna sebelum menjalankan write.
- Implementasikan adapter HTTP, antrean, lookup dan verifikasi terhadap kontrak yang disetujui. Setelah hasil sah, simpan `SAP_CONFIRMED` dan data referensi secara persisten, lalu jadwalkan refresh read-only terarah. Pulihkan kegagalan sync melalui refresh yang sama. Selesaikan rekonsiliasi hanya setelah jurnal, cash leg, invoice, dan kapasitas alokasi diverifikasi. Uji restart worker, timeout sebelum/sesudah posting, reversal, dan duplicate lintas aplikasi di sandbox.
