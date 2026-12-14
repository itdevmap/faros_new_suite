# Rekonsiliasi Bank

**IMPLEMENTED** untuk matching, approval, reversal lokal dan handoff. Paritas penuh workflow SAP-first **PARTIALLY IMPLEMENTED**.

Input berupa approved statement, rekening terpetakan ke GL, dan snapshot SAP sesuai scope. Bank-to-GL menampilkan gross in/out, selisih neto, opening/closing bila terbukti, dan saldo belum dialokasikan kedua sisi. Daftar GL dapat membuka konteks kandidat di workbench Bank. Neto nol tidak membuktikan rekonsiliasi selesai.

Di **Rekonsiliasi Bank → Matching**, akun dengan izin membuat pencocokan dapat memilih **Cari Kandidat SAP** saat otomatisasi belum tersedia. Worker memproses rekening, snapshot, dan cut-off yang dipilih. Progres dan hasil muncul di tampilan Matching. Kandidat yang layak bisa diteruskan ke draft untuk review dan approval FAROS.

| Jalur | Perilaku |
|---|---|
| Matching | Exact, partial, multi-allocation dan group proposal tunduk pada evidence, arah, currency, cutoff dan kapasitas. IP/OP dan baris jurnal terkait memakai satu cash leg |
| Review dan approval | Evidence divalidasi ulang. Approval menyimpan snapshot dan alokasi FAROS |
| Dismiss dan reversal | Dismiss melepas rekomendasi yang belum final. Reversal final memakai workflow Bank dengan evidence, audit dan kapasitas efektif |
| Handoff | `POST /bank/handoffs` menyampaikan konteks mutasi ke AR/AP. Detail invoice, pembayaran dan approval mengikuti domain tujuan |
| Transfer, biaya dan kartu | Transfer menautkan dua sisi yang terbukti. Kategori GL lawan dapat membantu klasifikasi biaya, bunga dan refund. Evidence kartu memerlukan proof tersendiri |

Sumber [BankReconciliation](../../faros-app/app/Services/Reconciliation/BankReconciliation.php), [BankCandidateGraph](../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php), [BankAllocationReversal](../../faros-app/app/Services/Reconciliation/BankAllocationReversal.php), [BankDocumentHandoff](../../faros-app/app/Services/Reconciliation/BankDocumentHandoff.php). Lihat [workflow](../business-process/reconciliation-workflow.md). Lihat juga [layout dan pengujian keenam tab](../ui-ux/bank-workspace-refactor.md).
