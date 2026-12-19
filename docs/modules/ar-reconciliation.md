# Rekonsiliasi AR

Gunakan **Periode** di header untuk memilih **Bulanan** atau **Rentang tanggal**. Daftar dan ringkasan memakai tanggal posting dokumen. Pilihan terakhir ikut saat berpindah antara AR dan AP. Sematkan periode untuk menerapkannya juga ke Matching Bank. Gunakan **Hapus periode** atau **Lepas sematan** untuk kembali ke periode bawaan.

**IMPLEMENTED** untuk invoice, Incoming Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

Workspace memilih company/source, periode, currency dan filter status. Refresh read-only memuat invoice, IP, credit memo, DP dan jurnal sesuai cakupan. Analisis, bukti aplikasi dan list/detail bertumpu pada snapshot yang diverifikasi. Handoff Bank dapat membawa evidence mutasi ke review AR. Proposal memakai hubungan native atau kapasitas unapplied yang dapat dibuktikan.

**Periode** di header memakai hasil terverifikasi yang mencakup tanggal pilihan pada sumber, snapshot, cut-off, dan mata uang yang sama. Beberapa analisis dengan rentang yang bersebelahan atau bertumpang tindih dapat digabung untuk mencakup periode yang dipilih. Invoice dan pembayaran yang sama dihitung satu kali. Jika tanggal akhir melewati cut-off SAP, hasil tersedia sampai cut-off tersebut. Tombol **Jalankan Analisis** muncul saat pilihan tanggal masih membutuhkan hasil. Ringkasan dan aging langsung tampil di halaman.

**Dashboard AR** menampilkan satu Rangkuman Aging. **Lihat Detail** membuka tab **AR Aging**. Kartu **Invoice Open (SAP)** dan **Invoice Closed (SAP)** mengikuti status dokumen pada snapshot dan cakupan filter aktif. Donut progres menghitung invoice yang tidak dibatalkan. Invoice **Closed (Match belum bisa dibuktikan)** ikut dihitung selesai dalam progres. Klik kategori tersebut untuk membuka daftar invoice yang masih perlu diperiksa.

**Daftar Invoice** menempatkan pencarian, Customer, dan Status invoice di area filter utama. Buka **Filter lanjutan** untuk jenis dokumen, tanggal pembayaran, jatuh tempo, aging, nominal, dan pengurutan. Pintasan di atas tabel menampilkan status yang memiliki hasil dan status yang sedang dipilih. Semua opsi status tersedia dari filter.

Invoice berstatus Open di snapshot SAP yang masih menunggu bukti matching tampil sebagai **Open**. Invoice yang sudah ditutup dan memiliki bukti matching tampil sebagai **Closed (Matched)**. Pembatalan tampil sebagai **Cancelled**. **Temuan saldo** di daftar dan detail mengikuti basis saldo yang dipilih. **Sudah terbayar** memerlukan saldo nol dan pelunasan tercatat atau alokasi terbukti. Saldo positif tampil sebagai **Sudah terbayar sebagian ? Ada sisa** jika ada pelunasan tercatat, atau **Belum ada pembayaran** jika belum ada nominal pembayaran yang bisa dibuktikan.

Di atas tabel invoice, gunakan **Status pembayaran** untuk membuka kategori **Sudah terbayar**, **Sudah terbayar sebagian**, atau **Belum ada pembayaran**. Kategori terakhir memuat saldo positif tanpa nominal pelunasan yang bisa dibuktikan. Angka pada kategori mengikuti basis saldo, periode, dan filter daftar. Pilih **Semua** pada bagian Status pembayaran untuk kembali ke seluruh invoice dalam filter aktif.

**Detail Dokumen** mengutamakan nomor, nilai, outstanding, dan status. Buka **Sumber dan Bukti SAP** untuk BU, DocEntry, identitas snapshot, dan angka per cut-off. Pada **Closed (Match belum bisa dibuktikan)**, **Penelusuran Otomatis SAP** terbuka ketika invoice memuat nomor jurnal, uang muka, atau referensi eksplisit ke pembayaran, credit memo, jurnal, atau Internal Reconciliation. Identitas yang tercatat tetap tampil dengan label **Detail belum tersedia** jika tujuan referensi belum terbaca. Alokasi dan nominal pelunasan tetap memerlukan bukti transaksi. Di luar Dashboard AR, kartu angka, progres, dan aging tersedia dalam **Ringkasan AR & aging**.

Filter **Jenis dokumen SAP** menampilkan invoice dengan relasi AR Down Payment, AR Credit Memo, atau Incoming Payment langsung. Relasi yang masih menunggu bukti ikut ditampilkan sesuai jenisnya.

Di **Matching Workspace** dan **Daftar Invoice**, memilih invoice dari tabel mempertahankan halaman aktif. Jika tampilan yang disiapkan worker tersedia, pilihan invoice pada halaman yang sama memakai daftar dan bukti yang sudah diverifikasi. Ringkasan dan tabel memakai hasil pencarian relasi SAP yang sama.

Untuk invoice **Matched**, kolom **Nilai Invoice** pada daftar dan detail menampilkan nilai bruto yang sudah diverifikasi, termasuk komponen DP. **Outstanding** mengikuti basis saldo yang dipilih. Jika DP terbukti sudah menutup invoice saat posting dan jurnal akun kontrol bersaldo nol, Credit Memo yang terbit sesudahnya tetap terlihat sebagai relasi sumber. Aplikasi Credit Memo tetap diperhitungkan jika masih ada saldo invoice dan seluruh buktinya cocok.

Pada filter **Customer**, ketik sebagian nama untuk melihat saran dari sumber yang sedang dibuka. Pilih customer, lalu klik **Terapkan Filter**.

Kolom **Cari** juga menerima sebagian nomor invoice, nama atau kode customer, dan referensi SAP. Pencarian mengikuti sumber, cut-off, dan filter yang sedang diterapkan. Kosongkan kolom lalu klik **Cari** untuk menghapus kata pencarian.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Saldo native memakai total dikurangi paid dari snapshot dengan field LC/FC yang sesuai. Historical cutoff memakai bukti aplikasi bertanggal. Payment, credit memo dan hasil IR yang setara dihitung sekali. Approval menyimpan hasil internal FAROS.

Invoice yang dibatalkan dan dokumen pembatalan SAP muncul di **Cancelled**. Invoice aktif yang sudah closed dengan saldo snapshot nol dapat tetap **Selisih** ketika nominal alokasi melampaui kapasitas pembayaran yang terbukti. Untuk incoming payment via transfer, biaya bank hanya menambah nominal pelunasan invoice jika transfer bersih, biaya bank, dan kredit akun kontrol piutang cocok dengan jurnal SAP. Nilai penerimaan bank tetap ditampilkan sebesar transfer bersih.

Di **Daftar Invoice**, filter **Closed (Match belum bisa dibuktikan)** menampilkan invoice Closed dengan status FAROS menunggu bukti, belum cocok, atau baru cocok sebagian. Invoice tersebut dihitung satu kali dalam kategori Closed SAP pada ringkasan progres dan filter status. Detail menunjukkan sisa nilai invoice yang belum didukung alokasi, apabila bisa dihitung. Saldo SAP sesuai snapshot dan saldo historis berdasarkan bukti tetap terlihat di kolomnya masing-masing. Invoice keluar dari filter saat analisis terbaru membuktikan status Matched.

Untuk menindaklanjuti per invoice, buka **Tugaskan / Investigasi** dan pilih **Closed (Match belum bisa dibuktikan)**. Tugas muncul di **Exception & Review** dan dapat diberi penanggung jawab atau lampiran bukti. Permintaan ulang untuk dokumen, sumber dan kategori yang sama membuka tugas yang sudah tercatat. Resolusi memakai analisis Matched yang terverifikasi.

Pemakaian DP dibuktikan melalui identitas invoice dan DP, kapasitas nominal yang sudah dibayar, serta jurnal invoice dan jurnal DP sumber. Untuk DP Request, pembayaran dan jurnal pendanaannya harus tercatat paling lambat pada tanggal pemakaian. DP yang sama dapat dipakai di beberapa invoice selama total pemakaian tidak melebihi kapasitas terverifikasi.

Analisis cut-off memakai total gross dan menambahkan pemakaian DP sebagai satu aplikasi sumber. Saldo portofolio memakai nilai invoice neto. Pembayaran langsung dan credit memo mengurangi sisa neto sesuai bukti masing-masing. Jika dokumen asal tidak tercakup, **Lengkapi Data AR** mengambil DP dan jurnal berdasarkan identitas SAP.

Saat detail invoice dibuka, **Penelusuran Otomatis SAP** ikut mencari DP yang masih menunggu bukti berdasarkan identitas dokumen. Hasil pencarian menunjukkan kondisi saat dicek. Saldo dan keputusan matching mengikuti snapshot yang sudah terbit. Pencarian langsung berjalan untuk pengguna dengan akses rekonsiliasi dan pembacaan SAP di perusahaan terkait.

Sumber [ArWorkspaceController](../../faros-app/app/Http/Controllers/ArWorkspaceController.php), [ArAnalysis](../../faros-app/app/Services/Reconciliation/ArAnalysis.php), [ArPortfolio](../../faros-app/app/Services/Reconciliation/ArPortfolio.php), [DownPaymentEvidence](../../faros-app/app/Services/Reconciliation/DownPaymentEvidence.php). Lihat [pembayaran](../business-process/payment-workflow.md).
