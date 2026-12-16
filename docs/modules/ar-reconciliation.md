# Rekonsiliasi AR

**IMPLEMENTED** untuk invoice, Incoming Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

Workspace memilih company/source, periode, currency dan filter status. Refresh read-only memuat invoice, IP, credit memo, DP dan jurnal sesuai cakupan. Analisis, bukti aplikasi dan list/detail bertumpu pada snapshot yang diverifikasi. Handoff Bank dapat membawa evidence mutasi ke review AR. Proposal memakai hubungan native atau kapasitas unapplied yang dapat dibuktikan.

Filter **Jenis dokumen SAP** menampilkan invoice dengan relasi AR Down Payment, AR Credit Memo, atau Incoming Payment langsung. Relasi yang masih menunggu bukti ikut ditampilkan sesuai jenisnya.

Pada filter **Customer**, ketik sebagian nama untuk melihat saran dari sumber yang sedang dibuka. Pilih customer, lalu klik **Terapkan Filter**.

Kolom **Cari** juga menerima sebagian nomor invoice, nama atau kode customer, dan referensi SAP. Pencarian mengikuti sumber, cut-off, dan filter yang sedang diterapkan. Kosongkan kolom lalu klik **Cari** untuk menghapus kata pencarian.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Saldo native memakai total dikurangi paid dari snapshot dengan field LC/FC yang sesuai. Historical cutoff memakai bukti aplikasi bertanggal. Payment, credit memo dan hasil IR yang setara dihitung sekali. Approval menyimpan hasil internal FAROS.

Invoice yang dibatalkan dan dokumen pembatalan SAP muncul di **Dikecualikan (Cancel)**. Invoice aktif yang sudah closed dengan saldo snapshot nol dapat tetap **Selisih** ketika nominal alokasi melampaui kapasitas pembayaran yang terbukti. Untuk incoming payment via transfer, biaya bank hanya menambah nominal pelunasan invoice jika transfer bersih, biaya bank, dan kredit akun kontrol piutang cocok dengan jurnal SAP. Nilai penerimaan bank tetap ditampilkan sebesar transfer bersih.

Di **Daftar Invoice**, filter **Closed SAP · Belum Matched** menampilkan invoice Closed dengan status FAROS menunggu bukti, belum cocok, atau baru cocok sebagian. Daftar dan hitungan **Menunggu Data SAP** mengecualikan invoice yang masuk filter Closed SAP. Detail menunjukkan sisa nilai invoice yang belum didukung alokasi, apabila bisa dihitung. Saldo SAP sesuai snapshot dan saldo historis berdasarkan bukti tetap terlihat di kolomnya masing-masing. Invoice keluar dari filter saat analisis terbaru membuktikan status Matched.

Untuk menindaklanjuti per invoice, buka **Tugaskan / Investigasi** dan pilih **Closed SAP · Belum Matched**. Tugas muncul di **Exception & Review** dan dapat diberi penanggung jawab atau lampiran bukti. Permintaan ulang untuk dokumen, sumber dan kategori yang sama membuka tugas yang sudah tercatat. Resolusi memakai analisis Matched yang terverifikasi.

Pemakaian DP dibuktikan melalui identitas invoice dan DP, kapasitas nominal yang sudah dibayar, serta jurnal invoice dan jurnal DP sumber. Untuk DP Request, pembayaran dan jurnal pendanaannya harus tercatat paling lambat pada tanggal pemakaian. DP yang sama dapat dipakai di beberapa invoice selama total pemakaian tidak melebihi kapasitas terverifikasi.

Analisis cut-off memakai total gross dan menambahkan pemakaian DP sebagai satu aplikasi sumber. Saldo portofolio memakai nilai invoice neto. Pembayaran langsung dan credit memo mengurangi sisa neto sesuai bukti masing-masing. Jika dokumen asal tidak tercakup, **Lengkapi Data AR** mengambil DP dan jurnal berdasarkan identitas SAP.

Saat detail invoice dibuka, **Hasil Penelusuran Otomatis SAP** ikut mencari DP yang masih menunggu bukti berdasarkan identitas dokumen. Hasil pencarian menunjukkan kondisi saat dicek. Saldo dan keputusan matching mengikuti snapshot yang sudah terbit. Pencarian langsung berjalan untuk pengguna dengan akses rekonsiliasi dan pembacaan SAP di perusahaan terkait.

Sumber [ArWorkspaceController](../../faros-app/app/Http/Controllers/ArWorkspaceController.php), [ArAnalysis](../../faros-app/app/Services/Reconciliation/ArAnalysis.php), [ArPortfolio](../../faros-app/app/Services/Reconciliation/ArPortfolio.php), [DownPaymentEvidence](../../faros-app/app/Services/Reconciliation/DownPaymentEvidence.php). Lihat [pembayaran](../business-process/payment-workflow.md).
