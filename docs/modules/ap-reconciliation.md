# Rekonsiliasi AP

AP mengikuti penghapusan kandidat aktif yang sama dengan AR: analisis baru tidak membangun ranking, dan pembaca workspace menghilangkan rekomendasi serta skor lama setelah verifikasi bukti. `DocumentCandidateVisibility` menjaga kode versi analisis dan seluruh angka/relasi asli. Bukti analisis historis tetap dipertahankan; rekomendasi lama tidak dikembalikan ke workspace.

Saat pertama masuk, daftar langsung memakai periode aktif pada header. Jika belum ada pilihan tersimpan, halaman memakai bulan dari cut-off atau publikasi SAP yang tersedia, dengan tanggal akhir paling lambat hari ini. Pilihan tanggal ikut saat berpindah AR/AP dan ditentukan sebelum pembacaan cache. Analisis tetap manual: hasil terverifikasi yang mencakup pilihan dipakai kembali; jika belum ada, tombol **Jalankan Analisis** memakai rentang aktif yang tercakup bukti. Eksekusi sampai cut-off SAP tidak mengganti bulan/rentang pilihan pada header. Tanggal tampilan didahulukan atas referensi rentang analisis yang lebih luas. Tautan dokumen/workflow eksplisit mempertahankan konteksnya. Perhitungan dan pembaca analisis umum untuk laporan tidak diubah.

Gunakan **Periode** di header untuk memilih **Bulanan** atau **Rentang tanggal**. Daftar dan ringkasan memakai tanggal posting dokumen. Pilihan terakhir ikut saat berpindah antara AR dan AP. Sematkan periode untuk menerapkannya juga ke Matching Bank. Gunakan **Hapus periode** atau **Lepas sematan** untuk kembali ke periode bawaan.

Enam kartu berada dalam panel **Ringkasan AP** yang dapat dibuka atau ditutup melalui judul panel, termasuk dengan keyboard. Pada tab pembayaran, kartu menampilkan jumlah pembayaran, sisa belum dialokasikan, alokasi penuh/sebagian, belum dialokasikan dan menunggu verifikasi. Progres invoice serta aging tidak ditampilkan di tab pembayaran. Pada Outstanding dan Aging, kartu berfokus pada saldo, jatuh tempo dan kelengkapan data. Angka mengikuti ringkasan terverifikasi yang tersedia, tanpa penarikan SAP tambahan. Pergantian halaman membersihkan filter status dan jenis bukti yang khusus untuk halaman sebelumnya.

Tombol **Reset** di sebelah kanan kategori tabel membersihkan pencarian privat, mitra, status, kategori pembayaran, pilihan dokumen dan filter tabel lainnya. Tab, perusahaan, sumber SAP, snapshot, mata uang, basis saldo, rentang analisis dan jumlah baris dipertahankan. Periode global tetap mengikuti header.


Jika masih ada pembayaran yang menunggu verifikasi dan belum ditemukan sisa positif terverifikasi, kartu menampilkan **Pembayaran menunggu verifikasi** dengan nilai dokumen yang tersedia. Nilai ini adalah total atau subtotal dokumen sumber. Sisa yang belum dialokasikan tetap menunggu bukti. Tautan pada kartu membuka daftar pembayaran terkait dengan periode yang sama dan mengecualikan pembayaran yang dibatalkan.

**IMPLEMENTED** untuk tagihan, Outgoing Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

AP menggunakan kerangka [AR](ar-reconciliation.md) dengan koleksi Purchase, pembayaran vendor, arah control GL supplier dan policy yang sesuai. Holding AP dapat memakai evidence Bank untuk atribusi pihak pembayar. Clearing supplier dan penghitungan kas tetap mengikuti evidence masing-masing.

**Periode** di header memakai hasil terverifikasi yang mencakup tanggal pilihan pada sumber, snapshot, cut-off, dan mata uang yang sama. Beberapa analisis dengan rentang yang bersebelahan atau bertumpang tindih dapat digabung untuk mencakup periode yang dipilih. Invoice dan pembayaran yang sama dihitung satu kali. Jika tanggal akhir melewati cut-off SAP, hasil tersedia sampai cut-off tersebut. Tombol **Jalankan Analisis** muncul saat pilihan tanggal masih membutuhkan hasil. Ringkasan dan aging langsung tampil di halaman.

**Dashboard AP** menampilkan satu Rangkuman Aging. **Lihat Detail** membuka modal aging. Kartu **Invoice Open (SAP)** dan **Invoice Closed (SAP)** mengikuti status dokumen pada snapshot dan cakupan filter aktif. Donut progres menghitung invoice yang tidak dibatalkan. Invoice **Closed (Match belum bisa dibuktikan)** ikut dihitung selesai dalam progres. Klik kategori tersebut untuk membuka daftar invoice yang masih perlu diperiksa.

**Daftar Invoice** menggabungkan daftar, kategori status invoice, kategori pembayaran, dan pagination dalam satu panel penuh. Klik nomor invoice untuk membuka modal yang berisi nilai, sisa, status, alokasi, dan relasi dokumen SAP. Kolom skor serta tombol kandidat, usulan, draft, review, dan penugasan telah dihapus dari tampilan detail. Submenu Matching Workspace, Exception & Review, dan Approval tidak ditampilkan pada pemilih halaman. Kolom Aksi tidak ditampilkan. **Dokumen Terkait** merangkum jumlah IP/OP, AR/AP DP, credit memo, JE, Internal Reconciliation, dan relasi SAP lainnya dari bukti detail yang sama. Dokumen yang sama dihitung satu kali per jenis meskipun memiliki beberapa dasar relasi. Arahkan penunjuk untuk melihat nomor; klik untuk membuka modal. Referensi yang detailnya belum tersedia tetap dicantumkan. Ringkasan relasi tidak menyatakan bahwa alokasi atau pelunasan telah terverifikasi. Detail invoice pada halaman aktif disiapkan dari hasil analisis yang sama sehingga klik nomor membuka modal langsung, tanpa memuat ulang workspace. Relasi dan bukti bank diselesaikan sekali untuk halaman tersebut dengan pemeriksaan izin serta integritas existing. Pergantian kategori, periode, dan halaman tetap mengambil scope terbaru di server.

Lima kelompok aging berada dalam satu baris dengan lebar serta tinggi yang seragam. Pada layar sempit, kelompok dapat digeser horizontal. **Lihat Detail** pada rangkuman aging membuka modal ringkasan.

**Detail Dokumen** mengutamakan nomor, nilai, outstanding, dan status. Buka **Sumber dan Bukti SAP** untuk BU, DocNum, identitas snapshot, dan angka per cut-off. Pada **Closed (Match belum bisa dibuktikan)**, **Penelusuran Otomatis SAP** terbuka ketika invoice memuat nomor jurnal, uang muka, atau referensi eksplisit ke pembayaran, credit memo, jurnal, atau Internal Reconciliation. Identitas yang tercatat tetap tampil dengan label **Detail belum tersedia** jika tujuan referensi belum terbaca. Alokasi dan nominal pelunasan tetap memerlukan bukti transaksi. Di luar Dashboard AP, kartu angka, progres, dan aging tersedia dalam **Ringkasan AP & aging**.

Gunakan **Daftar Invoice → Closed (Match belum bisa dibuktikan)** untuk invoice yang sudah ditutup di SAP dan masih memerlukan bukti alokasi. Invoice tersebut dihitung satu kali dalam kategori ini. Detail menampilkan sisa alokasi yang perlu dibuktikan bila nominalnya tersedia.

Invoice berstatus Open di snapshot SAP yang masih menunggu bukti matching tampil sebagai **Open**. Invoice yang sudah ditutup dan memiliki bukti matching tampil sebagai **Closed (Matched)**. Pembatalan tampil sebagai **Cancelled**. **Temuan saldo** di daftar dan detail mengikuti basis saldo yang dipilih. **Sudah terbayar** memerlukan saldo nol dan pelunasan tercatat atau alokasi terbukti. Saldo positif tampil sebagai **Sudah terbayar sebagian · Ada sisa** jika ada pelunasan tercatat, atau **Belum ada pembayaran** jika belum ada nominal pembayaran yang bisa dibuktikan. Jika nominal pembayaran pada snapshot SAP nol, FAROS memakai alokasi terverifikasi, termasuk uang muka, saat nilai invoice dikurangi alokasi sama dengan outstanding SAP. Status lunas juga memerlukan invoice SAP Closed dan bukti pelunasan penuh pada cut-off.

Di atas tabel invoice, gunakan **Status pembayaran** untuk membuka kategori **Sudah terbayar**, **Sudah terbayar sebagian**, atau **Belum ada pembayaran**. Kategori terakhir memuat saldo positif tanpa nominal pelunasan yang bisa dibuktikan. Angka pada kategori mengikuti basis saldo, periode, dan filter daftar. Pilih **Semua** pada bagian Status pembayaran untuk kembali ke seluruh invoice dalam filter aktif.

Di **Daftar Invoice**, memilih invoice membuka modal dan mempertahankan posisi halaman serta tabel. Kategori dan refresh juga mempertahankan posisi tersebut sampai batas panjang hasil yang tersedia. Kategori di atas tabel dapat digeser horizontal agar daftar invoice mendapat ruang lebih besar. Jika tampilan yang disiapkan worker tersedia, pilihan invoice pada halaman yang sama memakai daftar dan bukti yang sudah diverifikasi. Ringkasan dan tabel memakai hasil pencarian relasi SAP yang sama.

Mode baca langsung juga menyimpan tampilan AP yang sudah diverifikasi hingga 24 jam. Kunjungan berikutnya dapat memakai hasil tersebut selama periode, sumber, filter, izin pengguna, dan bukti analisis masih sama.

Untuk invoice **Matched**, kolom **Nilai Invoice** pada daftar dan detail menampilkan nilai bruto yang sudah diverifikasi, termasuk komponen DP. **Outstanding** mengikuti basis saldo yang dipilih. Jika DP terbukti sudah menutup invoice saat posting dan jurnal akun kontrol bersaldo nol, Credit Memo yang terbit sesudahnya tetap terlihat sebagai relasi sumber. Aplikasi Credit Memo tetap diperhitungkan jika masih ada saldo invoice dan seluruh buktinya cocok.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Portfolio AP memisahkan residual native dari rekonstruksi historis. Invoice closed dengan draw DP dapat memiliki residual nol bila nominal native yang valid membuktikannya. Credit memo, DP dan payment tidak dikurangkan ulang dari basis native. Proposal penggunaan pembayaran existing tunduk pada kapasitas dan approval lokal.

Invoice yang dibatalkan dan dokumen pembatalan SAP masuk **Perlu Review** untuk memeriksa jurnal pembatalan dan cut-off.

Untuk pembayaran dalam mata uang lokal, FAROS memisahkan kas yang dibayarkan dari potongan pajak SAP. Alokasi invoice memakai nilai pelunasan bruto setelah baris OP, nominal kas, nominal potongan, dan jurnal utang cocok. Satu OP dapat melunasi beberapa invoice. **Alokasi SAP** pada detail menampilkan pembayaran neto dan potongan pajak untuk setiap aplikasi yang terbukti. Ketidaksesuaian pada OP membuat bukti pelunasannya tetap menunggu verifikasi.

Validasi DP Invoice dan DP Request memakai kontrak bukti yang sama dengan AR, dengan arah jurnal supplier. **Lengkapi Data AP** mengambil dokumen dan jurnal DP lama yang dirujuk oleh tagihan sehingga bukti yang jatuh di luar periode snapshot dapat ikut dianalisis.

Saat detail tagihan dibuka, **Penelusuran Otomatis SAP** mencari dokumen dan jurnal DP yang masih menunggu bukti. Keputusan matching mengikuti snapshot yang sudah terbit.

Sumber [ApWorkspaceController](../../faros-app/app/Http/Controllers/ApWorkspaceController.php), [ApAnalysis](../../faros-app/app/Services/Reconciliation/ApAnalysis.php), [ApPortfolio](../../faros-app/app/Services/Reconciliation/ApPortfolio.php), [ApSourceSettlement](../../faros-app/app/Services/Reconciliation/ApSourceSettlement.php). Lihat [pembayaran](../business-process/payment-workflow.md).

## Analisis berdasarkan relasi sumber

Analisis baru tidak lagi membuat atau memberi skor kandidat pembayaran spekulatif. Koleksi recommendations tetap kosong dan score null untuk kompatibilitas pembaca histori; alokasi terverifikasi dan source_links ke payment, DP, credit memo, JE, serta Internal Reconciliation tetap dibentuk dari evidence SAP. Relasi yang belum terbukti tidak dibuat seolah-olah tersedia dan saldo yang belum terbukti tidak dipaksa nol atau Matched.

Versi kode analisis berubah. Hasil signed lama tetap tersimpan; analisis periode yang dipilih perlu diperbarui sekali untuk menerbitkan hasil versi baru tanpa kandidat. Snapshot yang masih sesuai dapat dipakai ulang tanpa penarikan SAP baru. Ini tidak membuat approval, pelunasan, atau posting SAP.


Nomor dokumen di tampilan memakai DocNum. Relasi pembayaran dan invoice menyelesaikan DocEntry internal ke DocNum pada keluarga dokumen serta sumber bukti yang sama. Jika header nomor belum tersedia, tampilan memberi label DocNum belum tersedia. Kunci internal pada permintaan, relasi, dan workflow tetap dipertahankan.


## Versi operasional dan histori

Sejak 22 Desember 2026, publikasi dan hasil identik memakai versi/referensi bersama dengan indeks current terpisah. Refresh otomatis dapat memakai hasil existing bila seluruh input dan guard tetap sesuai. Input, kebijakan, cut-off atau kapasitas berubah tetap memerlukan validasi baru. Histori finansial tidak dihapus. Lihat [lifecycle data aktif](../architecture/operational-data-lifecycle.md) dan [relasi database](../technical/database.md).

## Optimasi penelusuran relasi - 28 Desember 2026

OP memakai indeks JE yang dibangun sekali, tetap menyimpan JE ganda untuk pemeriksaan ambiguity. Source graph memakai indeks aplikasi per invoice; jumlah nominal, strict key, cutoff dan relasi DP/CM/JE/IR tetap sama. Rilis performance exact yang lolos uji parity dapat memakai identitas analisis sebelumnya; perubahan dependency berikutnya tetap membatalkan versi. [Detail, kompleksitas dan benchmark sintetis](../reviews/reconciliation-algorithm-optimization-2026-12-28.md). Tidak menjalankan analisis atau mengubah histori aktif.
