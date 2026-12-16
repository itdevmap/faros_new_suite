# Rekonsiliasi AP

**IMPLEMENTED** untuk tagihan, Outgoing Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

AP menggunakan kerangka [AR](ar-reconciliation.md) dengan koleksi Purchase, pembayaran vendor, arah control GL supplier dan policy yang sesuai. Holding AP dapat memakai evidence Bank untuk atribusi pihak pembayar. Clearing supplier dan penghitungan kas tetap mengikuti evidence masing-masing.

Filter **Jenis dokumen SAP** menampilkan tagihan dengan relasi AP Down Payment, AP Credit Memo, atau Outgoing Payment langsung. Relasi yang masih menunggu bukti ikut ditampilkan sesuai jenisnya.

Pada filter **Supplier**, ketik sebagian nama untuk melihat saran dari sumber yang sedang dibuka. Pilih supplier, lalu klik **Terapkan Filter**.

Kolom **Cari** juga menerima sebagian nomor invoice, nama atau kode supplier, dan referensi SAP. Pencarian mengikuti sumber, cut-off, dan filter yang sedang diterapkan. Kosongkan kolom lalu klik **Cari** untuk menghapus kata pencarian.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Portfolio AP memisahkan residual native dari rekonstruksi historis. Invoice closed dengan draw DP dapat memiliki residual nol bila nominal native yang valid membuktikannya. Credit memo, DP dan payment tidak dikurangkan ulang dari basis native. Proposal penggunaan pembayaran existing tunduk pada kapasitas dan approval lokal.

Invoice yang dibatalkan dan dokumen pembatalan SAP masuk **Perlu Review** untuk memeriksa jurnal pembatalan dan cut-off.

Validasi DP Invoice dan DP Request memakai kontrak bukti yang sama dengan AR, dengan arah jurnal supplier. **Lengkapi Data AP** mengambil dokumen dan jurnal DP lama yang dirujuk oleh tagihan sehingga bukti yang jatuh di luar periode snapshot dapat ikut dianalisis.

Saat detail tagihan dibuka, **Hasil Penelusuran Otomatis SAP** mencari dokumen dan jurnal DP yang masih menunggu bukti. Keputusan matching mengikuti snapshot yang sudah terbit.

Sumber [ApWorkspaceController](../../faros-app/app/Http/Controllers/ApWorkspaceController.php), [ApAnalysis](../../faros-app/app/Services/Reconciliation/ApAnalysis.php), [ApPortfolio](../../faros-app/app/Services/Reconciliation/ApPortfolio.php), [ApSourceSettlement](../../faros-app/app/Services/Reconciliation/ApSourceSettlement.php). Lihat [pembayaran](../business-process/payment-workflow.md).
