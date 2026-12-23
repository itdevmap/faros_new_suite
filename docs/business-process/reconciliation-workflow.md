# Workflow rekonsiliasi dan matching

```mermaid
flowchart LR
    S[Statement approved] --> B[Matching Bank]
    P[Snapshot SAP] --> B
    B --> K[Kandidat dan kapasitas]
    K --> M[Matching selesai jika memenuhi aturan]
    M --> Q[Pasangan dan alokasi otomatis Matched]
    K -->|Alokasi manual| A[Review dan approval alokasi manual]
    K -->|Mutasi perlu review| H[Handoff AR atau AP]
    P --> H
    H --> D[Analisis dokumen dan atribusi]
    D --> A
    A --> E[Evidence dan alokasi final FAROS]
```

Confidence menerangkan komponen nominal, tanggal, referensi dan kekuatan hubungan. Eligibility menegakkan arah, currency, source, cutoff, bukti relasi dan kapasitas. Kandidat exact dapat provisional. Kandidat ambigu, coverage kurang, atau hold memerlukan review.

Matching otomatis yang valid langsung Matched, termasuk nominal alokasinya, tanpa tindakan review. Alokasi manual yang menutup mutasi juga tetap Matched, sedangkan pemeriksaan manual ditunjukkan sebagai tindakan terpisah Review alokasi manual. Persetujuan, finalisasi finansial, evidence dan audit tetap mengikuti fakta serta kewenangan existing. Label Bank-to-GL tidak berubah hanya karena tahap approval berganti. Retry menggunakan engine bank-v2.7 dengan pelepasan cadangan provisional sebelum penyusunan grup, tanpa melepas keputusan manusia atau alokasi final.

Pada approval, server memeriksa ulang evidence, versi, aktor dan kapasitas bank/GL. Reversal Bank mengikuti jalur audit untuk koreksi hasil final. Kapasitas efektif dan relasi parent/child mencegah pemakaian kas berganda. Status approval lokal dibahas pada [pembayaran](payment-workflow.md).

Sumber [SmartBankMatching](../../faros-app/app/Services/Reconciliation/SmartBankMatching.php), [ReconciliationWorkflow](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php), [BankReservations](../../faros-app/app/Services/Reconciliation/BankReservations.php).
