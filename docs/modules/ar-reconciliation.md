# Rekonsiliasi AR

Kandidat spekulatif tidak lagi dibuat pada analisis baru. Pembacaan workspace juga mengosongkan `recommendations` serta skor dari hasil lama setelah hasil asli diautentikasi. Perubahan tampilan melalui `DocumentCandidateVisibility` tidak mengganti versi analisis, saldo, status, aplikasi pembayaran atau relasi sumber. Kandidat dalam bukti historis yang sudah ditandatangani tetap tersimpan untuk audit; tidak digunakan sebagai rekomendasi aktif. Penghapusan rekomendasi aktif tidak berarti invoice yang belum terbukti menjadi Matched.

Saat pertama masuk, daftar langsung memakai periode aktif pada header. Jika belum ada pilihan tersimpan, halaman memakai bulan dari cut-off atau publikasi SAP yang tersedia, dengan tanggal akhir paling lambat hari ini. Pilihan tanggal ikut saat berpindah AR/AP dan ditentukan sebelum pembacaan cache. Analisis tetap manual: hasil terverifikasi yang mencakup pilihan dipakai kembali; jika belum ada, tombol **Jalankan Analisis** memakai rentang aktif yang tercakup bukti. Eksekusi sampai cut-off SAP tidak mengganti bulan/rentang pilihan pada header. Tanggal tampilan didahulukan atas referensi rentang analisis yang lebih luas. Tautan dokumen/workflow eksplisit mempertahankan konteksnya. Perhitungan dan pembaca analisis umum untuk laporan tidak diubah.

Gunakan **Periode** di header untuk memilih **Bulanan** atau **Rentang tanggal**. Daftar dan ringkasan memakai tanggal posting dokumen. Pilihan terakhir ikut saat berpindah antara AR dan AP. Sematkan periode untuk menerapkannya juga ke Matching Bank. Gunakan **Hapus periode** atau **Lepas sematan** untuk kembali ke periode bawaan.

Enam kartu berada dalam panel **Ringkasan AR** yang dapat dibuka atau ditutup melalui judul panel, termasuk dengan keyboard. Pada tab pembayaran, kartu menampilkan jumlah pembayaran, sisa belum dialokasikan, alokasi penuh/sebagian, belum dialokasikan dan menunggu verifikasi. Progres invoice serta aging tidak ditampilkan di tab pembayaran. Pada Outstanding dan Aging, kartu berfokus pada saldo, jatuh tempo dan kelengkapan data. Angka mengikuti ringkasan terverifikasi yang tersedia, tanpa penarikan SAP tambahan. Pergantian halaman membersihkan filter status dan jenis bukti yang khusus untuk halaman sebelumnya.

Tombol **Reset** di sebelah kanan kategori tabel membersihkan pencarian privat, mitra, status, kategori pembayaran, pilihan dokumen dan filter tabel lainnya. Tab, perusahaan, sumber SAP, snapshot, mata uang, basis saldo, rentang analisis dan jumlah baris dipertahankan. Periode global tetap mengikuti header.


**IMPLEMENTED** untuk invoice, Incoming Payment, credit memo, pemakaian DP dengan bukti SAP, portofolio, proposal, exception dan approval lokal. Rekonstruksi historis tetap bergantung pada cakupan jurnal dan Internal Reconciliation.

Workspace memilih company/source, periode, currency dan filter status. Refresh read-only memuat invoice, IP, credit memo, DP dan jurnal sesuai cakupan. Analisis, bukti aplikasi dan list/detail bertumpu pada snapshot yang diverifikasi. Handoff Bank dapat membawa evidence mutasi ke review AR. Proposal memakai hubungan native atau kapasitas unapplied yang dapat dibuktikan.

**Periode** di header memakai hasil terverifikasi yang mencakup tanggal pilihan pada sumber, snapshot, cut-off, dan mata uang yang sama. Beberapa analisis dengan rentang yang bersebelahan atau bertumpang tindih dapat digabung untuk mencakup periode yang dipilih. Invoice dan pembayaran yang sama dihitung satu kali. Jika tanggal akhir melewati cut-off SAP, hasil tersedia sampai cut-off tersebut. Tombol **Jalankan Analisis** muncul saat pilihan tanggal masih membutuhkan hasil. Ringkasan dan aging langsung tampil di halaman.

**Dashboard AR** menampilkan satu Rangkuman Aging. **Lihat Detail** membuka modal aging. Kartu **Invoice Open (SAP)** dan **Invoice Closed (SAP)** mengikuti status dokumen pada snapshot dan cakupan filter aktif. Donut progres menghitung invoice yang tidak dibatalkan. Invoice **Closed (Match belum bisa dibuktikan)** ikut dihitung selesai dalam progres. Klik kategori tersebut untuk membuka daftar invoice yang masih perlu diperiksa.

**Daftar Invoice** menggabungkan daftar, kategori status invoice, kategori pembayaran, dan pagination dalam satu panel penuh. Klik nomor invoice untuk membuka modal yang berisi nilai, sisa, status, alokasi, dan relasi dokumen SAP. Kolom skor serta tombol kandidat, usulan, draft, review, dan penugasan telah dihapus dari tampilan detail. Submenu Matching Workspace, Exception & Review, dan Approval tidak ditampilkan pada pemilih halaman. Kolom Aksi tidak ditampilkan. **Dokumen Terkait** merangkum jumlah IP/OP, AR/AP DP, credit memo, JE, Internal Reconciliation, dan relasi SAP lainnya dari bukti detail yang sama. Dokumen yang sama dihitung satu kali per jenis meskipun memiliki beberapa dasar relasi. Arahkan penunjuk untuk melihat nomor; klik untuk membuka modal. Referensi yang detailnya belum tersedia tetap dicantumkan. Ringkasan relasi tidak menyatakan bahwa alokasi atau pelunasan telah terverifikasi. Detail invoice pada halaman aktif disiapkan dari hasil analisis yang sama sehingga klik nomor membuka modal langsung, tanpa memuat ulang workspace. Relasi dan bukti bank diselesaikan sekali untuk halaman tersebut dengan pemeriksaan izin serta integritas existing. Pergantian kategori, periode, dan halaman tetap mengambil scope terbaru di server.

Lima kelompok aging berada dalam satu baris dengan lebar serta tinggi yang seragam. Pada layar sempit, kelompok dapat digeser horizontal. **Lihat Detail** pada rangkuman aging membuka modal ringkasan.

Invoice berstatus Open di snapshot SAP yang masih menunggu bukti matching tampil sebagai **Open**. Invoice yang sudah ditutup dan memiliki bukti matching tampil sebagai **Closed (Matched)**. Pembatalan tampil sebagai **Cancelled**. **Temuan saldo** di daftar dan detail mengikuti basis saldo yang dipilih. **Sudah terbayar** memerlukan saldo nol dan pelunasan tercatat atau alokasi terbukti. Saldo positif tampil sebagai **Sudah terbayar sebagian · Ada sisa** jika ada pelunasan tercatat, atau **Belum ada pembayaran** jika belum ada nominal pembayaran yang bisa dibuktikan. Jika nominal pembayaran pada snapshot SAP nol, FAROS memakai alokasi terverifikasi, termasuk uang muka, saat nilai invoice dikurangi alokasi sama dengan outstanding SAP. Status lunas juga memerlukan invoice SAP Closed dan bukti pelunasan penuh pada cut-off.

Di atas tabel invoice, gunakan **Status pembayaran** untuk membuka kategori **Sudah terbayar**, **Sudah terbayar sebagian**, atau **Belum ada pembayaran**. Kategori terakhir memuat saldo positif tanpa nominal pelunasan yang bisa dibuktikan. Angka pada kategori mengikuti basis saldo, periode, dan filter daftar. Pilih **Semua** pada bagian Status pembayaran untuk kembali ke seluruh invoice dalam filter aktif.

**Detail Dokumen** mengutamakan nomor, nilai, outstanding, dan status. Buka **Sumber dan Bukti SAP** untuk BU, DocNum, identitas snapshot, dan angka per cut-off. Pada **Closed (Match belum bisa dibuktikan)**, **Penelusuran Otomatis SAP** terbuka ketika invoice memuat nomor jurnal, uang muka, atau referensi eksplisit ke pembayaran, credit memo, jurnal, atau Internal Reconciliation. Identitas yang tercatat tetap tampil dengan label **Detail belum tersedia** jika tujuan referensi belum terbaca. Alokasi dan nominal pelunasan tetap memerlukan bukti transaksi. Di luar Dashboard AR, kartu angka, progres, dan aging tersedia dalam **Ringkasan AR & aging**.

Di **Daftar Invoice**, memilih invoice membuka modal dan mempertahankan posisi halaman serta tabel. Kategori dan refresh juga mempertahankan posisi tersebut sampai batas panjang hasil yang tersedia. Kategori di atas tabel dapat digeser horizontal agar daftar invoice mendapat ruang lebih besar. Jika tampilan yang disiapkan worker tersedia, pilihan invoice pada halaman yang sama memakai daftar dan bukti yang sudah diverifikasi. Ringkasan dan tabel memakai hasil pencarian relasi SAP yang sama.

Mode baca langsung juga menyimpan tampilan AR yang sudah diverifikasi hingga 24 jam. Kunjungan berikutnya dapat memakai hasil tersebut selama periode, sumber, filter, izin pengguna, dan bukti analisis masih sama.

Untuk invoice **Matched**, kolom **Nilai Invoice** pada daftar dan detail menampilkan nilai bruto yang sudah diverifikasi, termasuk komponen DP. **Outstanding** mengikuti basis saldo yang dipilih. Jika DP terbukti sudah menutup invoice saat posting dan jurnal akun kontrol bersaldo nol, Credit Memo yang terbit sesudahnya tetap terlihat sebagai relasi sumber. Aplikasi Credit Memo tetap diperhitungkan jika masih ada saldo invoice dan seluruh buktinya cocok.

Kode BU tampil di bawah nomor invoice atau payment. Panel detail memuat kode dan nama perusahaan dari sumber dokumen yang dipilih.

Saldo native memakai total dikurangi paid dari snapshot dengan field LC/FC yang sesuai. Historical cutoff memakai bukti aplikasi bertanggal. Payment, credit memo dan hasil IR yang setara dihitung sekali. Approval menyimpan hasil internal FAROS.

Invoice yang dibatalkan dan dokumen pembatalan SAP muncul di **Cancelled**. Invoice aktif yang sudah closed dengan saldo snapshot nol dapat tetap **Selisih** ketika nominal alokasi melampaui kapasitas pembayaran yang terbukti. Untuk incoming payment via transfer, biaya bank hanya menambah nominal pelunasan invoice jika transfer bersih, biaya bank, dan kredit akun kontrol piutang cocok dengan jurnal SAP. Nilai penerimaan bank tetap ditampilkan sebesar transfer bersih.

Di **Daftar Invoice**, filter **Closed (Match belum bisa dibuktikan)** menampilkan invoice Closed dengan status FAROS menunggu bukti, belum cocok, atau baru cocok sebagian. Invoice tersebut dihitung satu kali dalam kategori Closed SAP pada ringkasan progres dan filter status. Detail menunjukkan sisa nilai invoice yang belum didukung alokasi, apabila bisa dihitung. Saldo SAP sesuai snapshot dan saldo historis berdasarkan bukti tetap terlihat di kolomnya masing-masing. Invoice keluar dari filter saat analisis terbaru membuktikan status Matched.

Pemakaian DP dibuktikan melalui identitas invoice dan DP, kapasitas nominal yang sudah dibayar, serta jurnal invoice dan jurnal DP sumber. Untuk DP Request, pembayaran dan jurnal pendanaannya harus tercatat paling lambat pada tanggal pemakaian. DP yang sama dapat dipakai di beberapa invoice selama total pemakaian tidak melebihi kapasitas terverifikasi.

Analisis cut-off memakai total gross dan menambahkan pemakaian DP sebagai satu aplikasi sumber. Saldo portofolio memakai nilai invoice neto. Pembayaran langsung dan credit memo mengurangi sisa neto sesuai bukti masing-masing. Jika dokumen asal tidak tercakup, **Lengkapi Data AR** mengambil DP dan jurnal berdasarkan identitas SAP.

Saat detail invoice dibuka, **Penelusuran Otomatis SAP** ikut mencari DP yang masih menunggu bukti berdasarkan identitas dokumen. Hasil pencarian menunjukkan kondisi saat dicek. Saldo dan keputusan matching mengikuti snapshot yang sudah terbit. Pencarian langsung berjalan untuk pengguna dengan akses rekonsiliasi dan pembacaan SAP di perusahaan terkait.

Sumber [ArWorkspaceController](../../faros-app/app/Http/Controllers/ArWorkspaceController.php), [ArAnalysis](../../faros-app/app/Services/Reconciliation/ArAnalysis.php), [ArPortfolio](../../faros-app/app/Services/Reconciliation/ArPortfolio.php), [DownPaymentEvidence](../../faros-app/app/Services/Reconciliation/DownPaymentEvidence.php). Lihat [pembayaran](../business-process/payment-workflow.md).

## Analisis berdasarkan relasi sumber

Analisis baru tidak lagi membuat atau memberi skor kandidat pembayaran spekulatif. Koleksi recommendations tetap kosong dan score null untuk kompatibilitas pembaca histori; alokasi terverifikasi dan source_links ke payment, DP, credit memo, JE, serta Internal Reconciliation tetap dibentuk dari evidence SAP. Relasi yang belum terbukti tidak dibuat seolah-olah tersedia dan saldo yang belum terbukti tidak dipaksa nol atau Matched.

Versi kode analisis berubah. Hasil signed lama tetap tersimpan; analisis periode yang dipilih perlu diperbarui sekali untuk menerbitkan hasil versi baru tanpa kandidat. Snapshot yang masih sesuai dapat dipakai ulang tanpa penarikan SAP baru. Ini tidak membuat approval, pelunasan, atau posting SAP.


Nomor dokumen di tampilan memakai DocNum. Relasi pembayaran dan invoice menyelesaikan DocEntry internal ke DocNum pada keluarga dokumen serta sumber bukti yang sama. Jika header nomor belum tersedia, tampilan memberi label DocNum belum tersedia. Kunci internal pada permintaan, relasi, dan workflow tetap dipertahankan.


## Versi operasional dan histori

Sejak 22 Desember 2026, publikasi dan hasil identik memakai versi/referensi bersama dengan indeks current terpisah. Refresh otomatis dapat memakai hasil existing bila seluruh input dan guard tetap sesuai. Input, kebijakan, cut-off atau kapasitas berubah tetap memerlukan validasi baru. Histori finansial tidak dihapus. Lihat [lifecycle data aktif](../architecture/operational-data-lifecycle.md) dan [relasi database](../technical/database.md).

## Optimasi penelusuran relasi - 28 Desember 2026

Source graph memakai indeks aplikasi per invoice dalam satu pemanggilan, dengan sum Decimal hanya sekali untuk bucket yang diminta. Identitas, cutoff, cancellation, relasi DP/CM/JE/IR dan urutan hasil dipertahankan. Rilis performance exact yang lolos uji parity dapat memakai identitas analisis sebelumnya; perubahan dependency berikutnya tetap membatalkan versi. [Detail dan verifikasi tanpa database/analisis aktif](../reviews/reconciliation-algorithm-optimization-2026-12-28.md).
