# Workflow rekonsiliasi dan matching

```mermaid
flowchart LR
    S[Statement approved] --> B[Matching Bank]
    P[Snapshot SAP] --> B
    B --> K[Kandidat dan kapasitas]
    K --> A[Draft review approval lokal]
    K -->|Mutasi perlu review| H[Handoff AR atau AP]
    P --> H
    H --> D[Analisis dokumen dan atribusi]
    D --> A
    A --> E[Evidence dan alokasi final FAROS]
```

Confidence menerangkan komponen nominal, tanggal, referensi dan kekuatan hubungan. Eligibility menegakkan arah, currency, source, cutoff, bukti relasi dan kapasitas. Kandidat exact dapat provisional. Kandidat ambigu, coverage kurang, atau hold memerlukan review.

Pada approval, server memeriksa ulang evidence, versi, aktor dan kapasitas bank/GL. Reversal Bank mengikuti jalur audit untuk koreksi hasil final. Kapasitas efektif dan relasi parent/child mencegah pemakaian kas berganda. Status approval lokal dibahas pada [pembayaran](payment-workflow.md).

Sumber [SmartBankMatching](../../faros-app/app/Services/Reconciliation/SmartBankMatching.php), [ReconciliationWorkflow](../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php), [BankReservations](../../faros-app/app/Services/Reconciliation/BankReservations.php).
