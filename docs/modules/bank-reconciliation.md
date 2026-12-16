# Rekonsiliasi Bank

**IMPLEMENTED** untuk matching, approval, reversal lokal dan handoff. Paritas penuh workflow SAP-first **PARTIALLY IMPLEMENTED**.

Input berupa approved statement, rekening terpetakan ke GL, dan snapshot SAP sesuai scope. Bank-to-GL menampilkan gross in/out, selisih neto, opening/closing bila terbukti, dan saldo belum dialokasikan kedua sisi. Daftar GL dapat membuka konteks kandidat di workbench Bank. Neto nol tidak membuktikan rekonsiliasi selesai.

Di **Bank-to-GL → Pasangan mutasi bank dan SAP GL**, setiap baris memperlihatkan mutasi dan jurnal terkait, tanggal serta nominal di kedua sisi, nominal pasangan dan status. Alokasi final dan hasil Matching sementara ditampilkan sesuai bukti dan sumber yang dipilih. Jika hanya ada satu mutasi dan satu baris GL dengan tanggal, arah dan nominal sisa yang sama, pasangan terlihat sebagai **Kandidat · perlu review**. Jika nominalnya berulang, buka rincian sisa alokasi untuk meninjau referensi. Tautan mutasi dan jurnal membuka konteks Matching jika tersedia.

Tab Rekonsiliasi Bank terdiri dari **Matching**, **Selisih & Issue**, **Bank-to-GL**, dan **Laporan**. Halaman dibuka di Matching. Gunakan tautan **Ke bagian Transfer** di Bank-to-GL untuk membuat draft transfer antarbank atau antarcompany. Draft yang tersimpan membuka panel review di tab yang sama.

Pada environment produksi, persiapan bukti tampilan bank dijalankan lewat worker. Matching dan Bank-to-GL tetap bisa dibuka saat status persiapan tampil. Form transfer tersedia setelah sumber rekening dan cut-off terverifikasi, termasuk saat worker masih menyiapkan rincian GL.

Di **Rekonsiliasi Bank → Matching**, akun dengan izin membuat pencocokan dapat memilih **Cari Kandidat SAP** saat otomatisasi belum tersedia. Worker memproses rekening, snapshot, dan cut-off yang dipilih. Progres dan hasil muncul di tampilan Matching. Kandidat yang layak bisa diteruskan ke draft untuk review dan approval FAROS.

`FAROS_BANK_REFERENCE_SCORE_PREVIEW=true` menampilkan bobot referensi penuh sebagai poin sementara pada rincian kandidat. Contoh bobot 30 mengubah tampilan 60 menjadi 90 jika poin referensi tersimpan 0. Rincian tetap menampilkan total tersimpan. Status bukti, urutan rekomendasi, dan kelayakan mengikuti hasil yang diaudit. Ubah opsi ke `false` untuk kembali ke tampilan skor tersimpan.

Pengecualian referensi yang ditandatangani memberi bobot referensi penuh pada evaluasi baru, dengan hasil referensi asli tetap tercatat. Matching masih memeriksa cakupan tanggal, kapasitas, hubungan dokumen, dan keunikan kandidat. **Matched** pada hasil pencarian merupakan status pencocokan, dengan review dan approval FAROS pada tahap terpisah. Administrator dapat memulihkan pemeriksaan referensi dari banner pada tab Matching.

Pada 15 Desember 2026, pengecualian sementara diaktifkan pada runtime operasional dan opsi tampilan sementara dinonaktifkan. Audit konfigurasi `11c7a884-f527-4cac-9024-4da0d91f9d21`. Pencarian ulang rekening terkait hingga 10 Desember memproses 109 mutasi melalui run `a3c86a06-f970-4dd4-b4b7-b67f96698d92`. Dari 78 contoh dengan skor awal 60, seluruhnya memperoleh skor tersimpan 90 pada kandidat terkait. Sebanyak 39 menjadi Matched dan siap review, 36 menunggu cakupan data SAP yang lengkap, dan 3 tetap ambigu. Verifikasi integritas hasil dan 20 tes aturan lulus. Jumlah kasus, alokasi, dan approval sebelum serta sesudah pencarian sama.

Cakupan SAP untuk rekening terkait kemudian diperluas melalui sinkronisasi read-only 24 November–14 Desember 2026 dengan cut-off matching tetap 10 Desember. Snapshot `a610029e-c62e-41f9-9ffd-062c2bc7866b` memuat 3.082 record. Sebanyak 34 dari 36 mutasi tersebut langsung menjadi Matched. Dua lainnya memiliki masing-masing satu kandidat teratas yang layak dengan skor 90. Aturan pemilihan skor tertinggi yang sudah tersedia diaktifkan pada sumber 1 dengan ambang 90 dan dicatat pada audit `211cb114-1437-4c4d-bdae-e3be0ad5de7b`. Run `44905ca8-6f3f-4fda-a053-2a60eb975778` memproses 109 mutasi. Seluruh 36 mutasi yang sebelumnya tertahan cakupan kini berstatus Matched dan siap direview. Jumlah kasus, alokasi, dan approval tetap sama.

Di **Rekonsiliasi Bank → Selisih & Issue**, panel **Selisih Bank ↔ Dokumen SAP** membandingkan hasil Rekonsiliasi Bank dan Rekonsiliasi AR/AP per rekening dan cut-off. Panel kiri menampilkan Bank Matched dengan status AR/AP belum cocok, sebagian, perlu diperiksa, atau menunggu bukti. Panel kanan dimulai dari hasil AR/AP Matched dengan baris kas di GL rekening yang belum seluruhnya terhubung ke mutasi. Hasil yang Matched di kedua sisi keluar dari daftar. Kedua daftar tampil berdampingan di desktop dan tersusun atas–bawah di layar sempit.

**Periode halaman** mengarahkan fokus ke tanggal **Dari**. Ubah **Dari** dan **Sampai**, lalu pilih **Tampilkan selisih** di panel dokumen atau **Terapkan** di filter antrean. Rentang yang dikirim dipakai di kedua panel, termasuk saat antrean memakai **Semua rekening**. Jika snapshot SAP belum mencakup rentang tersebut, tanggal pilihan tetap tampil. **Periode tersedia** memilih kembali periode rekening koran yang tercakup snapshot SAP. Jika urutan tanggal terbalik atau rentang melebihi 366 hari, koreksi langsung di formulir pada halaman yang sama.

Tiap temuan menampilkan identitas customer atau supplier, dokumen SAP, tanggal dan nominal yang tersedia, serta rincian jurnal GL langsung di panel. Dokumen terkait memuat referensi invoice, down payment, atau credit memo dari alokasi SAP. Entri yang terbukti pada analisis Rekonsiliasi AR/AP mendapat label **Terverifikasi AR/AP**. Jika nomor dokumen tidak tersedia dalam bukti yang dibaca, FAROS menampilkan **DocEntry**.

Relasi memakai jenis dokumen, identitas SAP, dan jurnal sumber dalam cakupan yang sama. Sisi Bank memakai alokasi terverifikasi dan hasil Auto Matched yang sah. Sisi AR/AP mengutamakan analisis terbit pada cut-off Bank. Jika analisis itu belum tersedia di snapshot modul yang berlaku, analisis terverifikasi yang lebih baru hanya dapat mengonfirmasi status Matched jika dokumen dan seluruh bukti aplikasinya bertanggal sampai cut-off Bank. Perusahaan, sumber, mata uang, dan identitas jurnal harus sesuai. DP, CM dan JE yang punya aplikasi terverifikasi dapat terhubung melalui bukti invoice. Jurnal tanpa baris kas pada rekening terpilih berada di luar daftar. Pembacaan panel bersifat baca saja. Gunakan tautan dokumen untuk membuka bukti dalam modul pemiliknya.

| Jalur | Perilaku |
|---|---|
| Matching | Exact, partial, multi-allocation dan group proposal tunduk pada evidence, arah, currency, cutoff dan kapasitas. IP/OP dan baris jurnal terkait memakai satu cash leg |
| Review dan approval | Evidence divalidasi ulang. Approval menyimpan snapshot dan alokasi FAROS |
| Dismiss dan reversal | Dismiss melepas rekomendasi yang belum final. Reversal final memakai workflow Bank dengan evidence, audit dan kapasitas efektif |
| Handoff | `POST /bank/handoffs` menyampaikan konteks mutasi ke AR/AP. Detail invoice, pembayaran dan approval mengikuti domain tujuan |
| Transfer, biaya dan kartu | Transfer menautkan dua sisi yang terbukti. Kategori GL lawan dapat membantu klasifikasi biaya, bunga dan refund. Evidence kartu memerlukan proof tersendiri |

Sumber [BankReconciliation](../../faros-app/app/Services/Reconciliation/BankReconciliation.php), [BankCandidateGraph](../../faros-app/app/Services/Reconciliation/BankCandidateGraph.php), [BankAllocationReversal](../../faros-app/app/Services/Reconciliation/BankAllocationReversal.php), [BankDocumentHandoff](../../faros-app/app/Services/Reconciliation/BankDocumentHandoff.php). Lihat [workflow](../business-process/reconciliation-workflow.md). Lihat juga [layout dan pengujian keenam tab](../ui-ux/bank-workspace-refactor.md).
