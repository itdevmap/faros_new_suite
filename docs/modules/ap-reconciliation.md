# Rekonsiliasi AP

Gunakan **Periode** di header untuk memilih **Bulanan** atau **Rentang tanggal**. Daftar dan ringkasan memakai tanggal posting dokumen. Pilihan terakhir ikut saat berpindah antara AR dan AP. Sematkan periode untuk menerapkannya juga ke Matching Bank. Gunakan **Hapus periode** atau **Lepas sematan** untuk kembali ke periode bawaan.

Jika masih ada pembayaran yang menunggu verifikasi dan belum ditemukan sisa positif terverifikasi, kartu menampilkan **Pembayaran menunggu verifikasi** dengan nilai dokumen yang tersedia. Nilai ini adalah total atau subtotal dokumen sumber. Sisa yang belum dialokasikan tetap menunggu bukti. Tautan pada kartu membuka daftar pembayaran terkait dengan periode yang sama dan mengecualikan pembayaran yang dibatalkan.

**IMPLEMENTED** untuk tagihan, Outgoing Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

AP menggunakan kerangka [AR](ar-reconciliation.md) dengan koleksi Purchase, pembayaran vendor, arah control GL supplier dan policy yang sesuai. Holding AP dapat memakai evidence Bank untuk atribusi pihak pembayar. Clearing supplier dan penghitungan kas tetap mengikuti evidence masing-masing.

**Periode** di header memakai hasil terverifikasi yang mencakup tanggal pilihan pada sumber, snapshot, cut-off, dan mata uang yang sama. Beberapa analisis dengan rentang yang bersebelahan atau bertumpang tindih dapat digabung untuk mencakup periode yang dipilih. Invoice dan pembayaran yang sama dihitung satu kali. Jika tanggal akhir melewati cut-off SAP, hasil tersedia sampai cut-off tersebut. Tombol **Jalankan Analisis** muncul saat pilihan tanggal masih membutuhkan hasil. Ringkasan dan aging langsung tampil di halaman.

**Dashboard AP** menampilkan satu Rangkuman Aging. **Lihat Detail** membuka tab **AP Aging**. Kartu **Invoice Open (SAP)** dan **Invoice Closed (SAP)** mengikuti status dokumen pada snapshot dan cakupan filter aktif. Donut progres menghitung invoice yang tidak dibatalkan. Invoice **Closed (Match belum bisa dibuktikan)** ikut dihitung selesai dalam progres. Klik kategori tersebut untuk membuka daftar invoice yang masih perlu diperiksa.

**Daftar Invoice** menempatkan pencarian, Supplier, dan Status invoice di area filter utama. Buka **Filter lanjutan** untuk jenis dokumen, tanggal pembayaran, jatuh tempo, aging, nominal, dan pengurutan. Pintasan di atas tabel menampilkan status yang memiliki hasil dan status yang sedang dipilih. Semua opsi status tersedia dari filter.

**Detail Dokumen** mengutamakan nomor, nilai, outstanding, dan status. Buka **Sumber dan Bukti SAP** untuk BU, DocEntry, identitas snapshot, dan angka per cut-off. Pada **Closed (Match belum bisa dibuktikan)**, **Penelusuran Otomatis SAP** terbuka ketika invoice memuat nomor jurnal, uang muka, atau referensi eksplisit ke pembayaran, credit memo, jurnal, atau Internal Reconciliation. Identitas yang tercatat tetap tampil dengan label **Detail belum tersedia** jika tujuan referensi belum terbaca. Alokasi dan nominal pelunasan tetap memerlukan bukti transaksi. Di luar Dashboard AP, kartu angka, progres, dan aging tersedia dalam **Ringkasan AP & aging**.

Gunakan **Daftar Invoice → Closed (Match belum bisa dibuktikan)** untuk invoice yang sudah ditutup di SAP dan masih memerlukan bukti alokasi. Invoice tersebut dihitung satu kali dalam kategori ini. Detail menampilkan sisa alokasi yang perlu dibuktikan bila nominalnya tersedia. Dari **Tugaskan / Investigasi**, pilih **Buka Exception** untuk membuat tugas tindak lanjut lokal dengan kategori yang sama.

Invoice berstatus Open di snapshot SAP yang masih menunggu bukti matching tampil sebagai **Open**. Invoice yang sudah ditutup dan memiliki bukti matching tampil sebagai **Closed (Matched)**. Pembatalan tampil sebagai **Cancelled**. **Temuan saldo** di daftar dan detail mengikuti basis saldo yang dipilih. **Sudah terbayar** memerlukan saldo nol dan pelunasan tercatat atau alokasi terbukti. Saldo positif tampil sebagai **Sudah terbayar sebagian ? Ada sisa** jika ada pelunasan tercatat, atau **Belum ada pembayaran** jika belum ada nominal pembayaran yang bisa dibuktikan.

Di atas tabel invoice, gunakan **Status pembayaran** untuk membuka kategori **Sudah terbayar**, **Sudah terbayar sebagian**, atau **Belum ada pembayaran**. Kategori terakhir memuat saldo positif tanpa nominal pelunasan yang bisa dibuktikan. Angka pada kategori mengikuti basis saldo, periode, dan filter daftar. Pilih **Semua** pada bagian Status pembayaran untuk kembali ke seluruh invoice dalam filter aktif.

Filter **Jenis dokumen SAP** menampilkan tagihan dengan relasi AP Down Payment, AP Credit Memo, atau Outgoing Payment langsung. Relasi yang masih menunggu bukti ikut ditampilkan sesuai jenisnya.

Di **Matching Workspace** dan **Daftar Invoice**, memilih invoice dari tabel mempertahankan halaman aktif. Jika tampilan yang disiapkan worker tersedia, pilihan invoice pada halaman yang sama memakai daftar dan bukti yang sudah diverifikasi. Ringkasan dan tabel memakai hasil pencarian relasi SAP yang sama.

Untuk invoice **Matched**, kolom **Nilai Invoice** pada daftar dan detail menampilkan nilai bruto yang sudah diverifikasi, termasuk komponen DP. **Outstanding** mengikuti basis saldo yang dipilih. Jika DP terbukti sudah menutup invoice saat posting dan jurnal akun kontrol bersaldo nol, Credit Memo yang terbit sesudahnya tetap terlihat sebagai relasi sumber. Aplikasi Credit Memo tetap diperhitungkan jika masih ada saldo invoice dan seluruh buktinya cocok.

Pada filter **Supplier**, ketik sebagian nama untuk melihat saran dari sumber yang sedang dibuka. Pilih supplier, lalu klik **Terapkan Filter**.

Kolom **Cari** juga menerima sebagian nomor invoice, nama atau kode supplier, dan referensi SAP. Pencarian mengikuti sumber, cut-off, dan filter yang sedang diterapkan. Kosongkan kolom lalu klik **Cari** untuk menghapus kata pencarian.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Portfolio AP memisahkan residual native dari rekonstruksi historis. Invoice closed dengan draw DP dapat memiliki residual nol bila nominal native yang valid membuktikannya. Credit memo, DP dan payment tidak dikurangkan ulang dari basis native. Proposal penggunaan pembayaran existing tunduk pada kapasitas dan approval lokal.

Invoice yang dibatalkan dan dokumen pembatalan SAP masuk **Perlu Review** untuk memeriksa jurnal pembatalan dan cut-off.

Untuk pembayaran dalam mata uang lokal, FAROS memisahkan kas yang dibayarkan dari potongan pajak SAP. Alokasi invoice memakai nilai pelunasan bruto setelah baris OP, nominal kas, nominal potongan, dan jurnal utang cocok. Satu OP dapat melunasi beberapa invoice. **Alokasi SAP** pada detail menampilkan pembayaran neto dan potongan pajak untuk setiap aplikasi yang terbukti. Ketidaksesuaian pada OP membuat bukti pelunasannya tetap menunggu verifikasi.

Validasi DP Invoice dan DP Request memakai kontrak bukti yang sama dengan AR, dengan arah jurnal supplier. **Lengkapi Data AP** mengambil dokumen dan jurnal DP lama yang dirujuk oleh tagihan sehingga bukti yang jatuh di luar periode snapshot dapat ikut dianalisis.

Saat detail tagihan dibuka, **Penelusuran Otomatis SAP** mencari dokumen dan jurnal DP yang masih menunggu bukti. Keputusan matching mengikuti snapshot yang sudah terbit.

Sumber [ApWorkspaceController](../../faros-app/app/Http/Controllers/ApWorkspaceController.php), [ApAnalysis](../../faros-app/app/Services/Reconciliation/ApAnalysis.php), [ApPortfolio](../../faros-app/app/Services/Reconciliation/ApPortfolio.php), [ApSourceSettlement](../../faros-app/app/Services/Reconciliation/ApSourceSettlement.php). Lihat [pembayaran](../business-process/payment-workflow.md).
