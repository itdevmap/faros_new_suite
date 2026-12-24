# Workflow rekonsiliasi dan matching

```mermaid
flowchart LR
    S[Statement approved] --> B[Matching Bank]
    P[Snapshot SAP] --> B
    B --> K[Kandidat dan kapasitas]
    K --> M[Matching selesai jika memenuhi aturan]
    M --> Q[Pasangan dan alokasi otomatis Matched]
    K -->|Alokasi manual| X[Simpan alokasi dan periksa kapasitas]
    X --> Q
    K -->|Mutasi perlu review| H[Handoff AR atau AP]
    P --> H
    H --> D[Analisis dokumen dan atribusi]
    D --> A[Review dan approval modul AR/AP]
    A --> E[Evidence dan alokasi final FAROS]
```

Confidence menerangkan komponen nominal, tanggal, referensi dan kekuatan hubungan. Eligibility menegakkan arah, currency, source, cutoff, bukti relasi dan kapasitas. Kandidat exact dapat provisional. Kandidat ambigu, coverage kurang, atau hold memerlukan review.

Matching otomatis yang valid langsung Matched. Pada Matching, alokasi manual penuh selesai ketika **Simpan Alokasi** berhasil; tidak ada tahap Batch Approval atau review berikutnya. Kasus `matched`, state `ALLOCATED` dan audit `recon.matched` mencatat keputusan tersebut tanpa membuat approval finansial fiktif. Rincian tujuan alokasi tetap tersedia pada detail dan Bank-to-GL. Selisih atau alokasi sebagian tetap ditampilkan. Persetujuan dokumen, modul AR/AP, publikasi finansial, reversal dan historinya tetap mengikuti fakta serta kewenangan masing-masing.

Pada approval, server memeriksa ulang evidence, versi, aktor dan kapasitas bank/GL. Reversal Bank mengikuti jalur audit untuk koreksi hasil final. Kapasitas efektif dan relasi parent/child mencegah pemakaian kas berganda. Status approval lokal dibahas pada [pembayaran](payment-workflow.md).

Sumber [SmartBankMatching](../../faros-app/app/Services/Reconciliation/SmartBankMatching.php), [ReconciliationWorkflow](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php), [BankReservations](../../faros-app/app/Services/Reconciliation/BankReservations.php).
