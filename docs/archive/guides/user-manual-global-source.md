> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Pergantian sumber global

Tekan **Ctrl+F5** setelah pembaruan. Di bagian atas aplikasi, pilih **Perusahaan**, pilih **Sumber**, lalu **Terapkan Global**. Pilihan tersimpan dalam sesi pengguna dan berlaku saat membuka Dashboard, Rekening Koran, Bank, AR, AP, Working Capital, Laporan, SAP dan Otorisasi. Pilihan perusahaan/environment/sumber pada filter modul mengikuti konteks ini; tidak perlu mengubah sumber satu per satu pada setiap menu.

Untuk data SMA: pilih **SAP SMA · Testing**, lalu **Terapkan Global**. Perusahaan akan mengikuti sumber SAP. Halaman **Sumber Data Global** menjelaskan sumber aktif, hasil uji metadata dan jumlah snapshot. SAP Testing tetap sumber operasional nyata, bukan fixture simulasi. Bila snapshot masih0, data bisnis tetap kosong sampai pengguna yang berhak menjalankan sinkronisasi SAP. Pergantian sumber tidak melakukan login SAP, sinkronisasi, membaca semua transaksi atau posting dokumen otomatis. Bank GL baru diambil saat formulir registrasi rekening dibuka.

Pilihan yang tersedia:

- **Fixture lokal (SIMULASI):** contoh lokal yang diberi label. Tersedia hanya di local/testing. Pemrosesan dokumen/approval nyata diblokir pada konteks simulasi; laporan operasional dialihkan ke Dashboard simulasi.
- **SAP [CompanyDB] · Testing:** satu perusahaan, environment dan sumber SAP aktif. Query data operasional, impor, rekening dan snapshot dibatasi ke sumber tersebut; tidak diganti dengan data contoh ketika kosong. Aktivasi SAP Production tetap mengikuti gate existing.
- **FAROS · Testing/Production · semua sumber:** data FAROS pada environment yang dipilih, seluruh sumber dalam perusahaan atau kumpulan perusahaan yang diizinkan. Gunakan opsi semua sumber/perusahaan untuk konsolidasi, Holding, transfer dan funding lintas perusahaan; hak kedua pihak tetap diperiksa. Opsi ini bukan izin mengakses semua perusahaan.

Setelah menerapkan sumber, gunakan menu seperti biasa. Filter periode/cut-off dan objek dokumen tetap mengikuti fungsi modul dan snapshot aslinya; sumber global tidak menciptakan snapshot atau mengubah periode bukti. Data Rekening Koran berasal dari berkas FAROS yang terikat ke rekening/sumber, sedangkan SAP menyediakan snapshot bisnis dan katalog GL. Tidak ada konversi data contoh menjadi data nyata.

Jika tab lama menampilkan **Halaman memakai sumber lama**, muat ulang tab tersebut sebelum menyimpan. Pergantian mengubah revisi konteks sesi; form lama tidak boleh mengirim tindakan memakai sumber sebelumnya. Mengubah environment/source melalui filter atau request modul yang bertentangan dengan konteks akan ditolak; gunakan kontrol global di atas.

Jika sumber dinonaktifkan, kredensial/versinya berubah atau akses perusahaan dicabut, konteks diblokir dan pengguna diminta memilih ulang. Sistem tidak diam-diam kembali ke simulasi. Pilih sumber yang masih tersedia dan terapkan kembali. Login pengguna lain tidak mewarisi sumber yang dipilih akun sebelumnya.

Memilih sumber tidak menambah hak akses. Admin konfigurasi dapat memilih sumber dan menyiapkan integrasi, tetapi upload, laporan, rekonsiliasi dan approval tetap memerlukan role/company grant yang tepat. Halaman403 tetap mempertahankan pemilih sumber tanpa menampilkan data keuangan. Gunakan Admin independen untuk pengaturan akses perusahaan; aturan larangan memperluas akses diri sendiri tetap berlaku.

Capture laporan baru menyimpan identitas konteks sumber dalam payload terenkripsi yang di-hash. Capture lama tidak diubah. Untuk membuka arsip yang berasal dari sumber lain atau belum memiliki identitas sumber tunggal, pilih **semua sumber** dan perusahaan yang sesuai terlebih dahulu. Daftar metadata riwayat perusahaan dapat memuat arsip lama; membuka payload/export tetap memeriksa sumber dan semua hak akses existing.

Pilihan ini berlaku untuk sesi browser. Tab dalam sesi yang sama mengikuti perubahan pada permintaan berikutnya, dengan perlindungan revisi untuk form lama. Browser/perangkat/sesi lain tetap memiliki pilihan masing-masing. Logout mengakhiri sesi; tidak ada preferensi perusahaan global untuk seluruh pengguna.


Permintaan dalam sesi yang sama diproses bergantian agar respons tab lama tidak mengembalikan sumber sebelumnya. Bila muncul status423 karena sesi masih sibuk, tunggu permintaan selesai lalu muat ulang. Pekerjaan antrean yang sudah berjalan tetap memakai sumber aslinya; mengganti sumber layar tidak mengalihkan pekerjaan itu ke perusahaan lain.
