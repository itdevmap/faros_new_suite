## Attempt Panin yang sudah diulang ? 12 Desember 2026

Dokumen `f7283b98` sudah diparsing ulang menggunakan DD/MM/YYYY yang dikonfirmasi pengguna. Attempt terbaru selesai **39/39 transaksi, parsing100%, validasi76%(10/13)** dan tetap draft. Bukti konfirmasi tanggal disimpan melalui service/antrean resmi; attempt gagal sebelumnya tidak dihapus. Tidak perlu upload ulang untuk dokumen ini. Refresh Riwayat lalu **Lihat Hasil / Preview**.

Proses selesai berbeda dengan validasi100%: saldo awal, saldo akhir dan persamaan saldo akhir masih memerlukan bukti sumber yang belum tersedia pada file. Jangan mengubahnya menjadi perkiraan agar lolos. Tidak ada review/approval/SAP posting otomatis untuk dokumen ini. Jika suatu attempt gagal dan jumlah baris belum diketahui, indikator kini berhenti dengan pesan error, bukan animasi antrean yang menyesatkan.

## Koreksi XLS bergambar ? 12 Desember 2026

Gambar statis pada workbook kini dapat diabaikan oleh parser data. Macro, formula, kontrol, linked picture, hyperlink eksternal dan objek OLE tetap ditolak. Padding OLE setelah EOF seluruh worksheet tidak diperlakukan sebagai transaksi atau record aktif.

Ekspor dengan kolom kosong, `Nomor Rekening`, tanggal d/m/YYYY tanpa nol awal, header identik berulang dan footer Page/Total Mutasi/Frekuensi/Tanggal Cetak/Dicetak Oleh dikenali sebagai layout laporan Excel. Baris konteks tetap tercatat pada inventaris dengan source_row asli; baris asing tetap perlu diperiksa. Perubahan ini tidak mengarang saldo awal/akhir yang tidak ada pada ekspor.

Untuk PANIN SMA.xls yang diperiksa: pengguna mengonfirmasi DD/MM/YYYY. Upload ulang file asli, lalu pada Spreadsheet Mapping pilih **Hari/Bulan/Tahun (DD/MM/YYYY)** dan **Baca Excel Otomatis & Tampilkan Preview**. Konfirmasi baru dicatat sebagai bukti attempt saat Anda mengirim form; pemeriksaan teknis ini tidak membuat transaksi/approval.39baris transaksi terbaca; file asli tidak berubah. Bukti saldo awal/akhir eksplisit masih diperlukan untuk validasi finansial lengkap.

# Membaca rekening koran Excel (.xls dan .xlsx)

Buka **Rekening Koran ? Upload Manual**, pilih rekening/perusahaan/sumber yang sesuai, lalu pilih file asli `.xls` atau `.xlsx` (maksimal10MB) dan **Upload & Periksa**. Tidak perlu mengganti ekstensi atau mengonversi menjadi CSV. File masuk karantina; hanya hasil scan bersih dengan bukti sah yang dapat diparsing. Worker intake/parsing memproses alur existing.

Pada **Spreadsheet Mapping**, pilih dokumen. Sistem memakai worksheet pertama secara default; jika transaksi berada pada tab lain, isi nomor **Worksheet Excel** lalu **Baca Excel Otomatis & Tampilkan Preview**. Nomor worksheet1?20; sistem tidak menggabungkan semua tab atau diam-diam berpindah tab. Tanggal serial Excel1900/1904 dan pecahan waktu dibaca sebagai tanggal transaksi, sedangkan nilai sumber tetap ditelusuri. Kolom jumlah DB/CR maupun debit/kredit terpisah menggunakan mapping yang sama dengan CSV. Jika tanggal teks ambigu, konfirmasikan urutannya berdasarkan sumber; jangan menebak.

Periksa rekening, mata uang, periode, saldo awal/akhir dan seluruh baris. Persentase parsing dan validasi mengikuti bukti, bukan jenis file. Jika parsing100% dan semua pemeriksaan wajib valid100%, sistem **Submit Review otomatis**. Ini bukan approval keuangan atau posting SAP. Dokumen tetap harus melalui review/approval sesuai hak akses sebelum menjadi bukti Rekonsiliasi Bank. Jika saldo/identitas/periode tidak tersedia, sistem tidak mengarang nilai atau menganggapnya nol. Mapping manual existing tetap tersedia; fitur konfirmasi periode CSV existing tidak diperluas diam-diam ke Excel.

Formula, macro, link eksternal, objek tertanam, file terenkripsi atau tipe sel/error yang tidak didukung ditolak; gunakan ekspor mutasi berupa nilai dari bank. Dukungan `.xls` ini untuk workbook binary BIFF asli, bukan HTML/XML/CSV yang hanya diberi ekstensi `.xls`; file semacam itu akan memerlukan adapter sesuai contoh sumber. Belum ada file bank asli pengguna yang diberikan untuk pengujian layout khusus. Screenshot dan tes pengembangan menggunakan fixture sintetis Testing, bukan data bank live.

## Setup dan operasi Windows

PHP8.5.10 64bit adalah runtime yang diuji. PhpSpreadsheet5.12.0 dan lima dependency baru terkunci pada composer.lock; lock saat ini membutuhkan PHP>=8.4.1. Jangan memakai klaim minimum PHP lama8.3 untuk instalasi lock ini. DLL `gd` bawaan diperlukan oleh dependency. Mesin ini menyediakan DLL tersebut tetapi php.ini sistem dilindungi; tidak diubah.

`START_FAROS_APP.ps1` memeriksa GD dan memuat `config/php/faros.ini` melalui PHP_INI_SCAN_DIR project hanya jika GD belum aktif, diwariskan ke web/worker baru dan environment pemanggil dikembalikan saat keluar. Tidak ada perubahan ExecutionPolicy sistem, antivirus, lock worker atau konfigurasi SAP. Worker intake/parser dimuat ulang secara kooperatif untuk kode/dependency baru; web/SAP/rekonsiliasi lain dipertahankan.

Untuk Composer manual, jalankan dari faros-app dengan bundled extension: `php -d extension=gd C:\composer\composer.phar install`. Jangan memakai ignore-platform-req. Composer normal menggunakan autoload optimized; pembuatan optimized pada lingkungan ini sempat sangat lambat. Instalasi tugas ini diselesaikan dengan autoload PSR nonoptimized lalu package:discover; konfigurasi project optimize tetaptrue. Tidak ada perubahan dependency lama atau downgrade keamanan.

Rujukan implementasi: [PhpSpreadsheet reading files](https://phpspreadsheet.readthedocs.io/en/stable/topics/reading-files/). Reader khusus Xls, data-only, sheet terbatas; formula tidak dihitung. Nilai numerik native BIFF menjadi string round-trip sebelum validasi Decimal; kelebihan presisi uang ditolak, bukan dibulatkan agar lolos.


## Saldo hasil perhitungan dari laporan tanpa label saldo

Untuk XLS/XLSX dengan saldo berjalan tetapi tanpa label saldo awal/akhir, FAROS menghitung saldo awal **sebelum transaksi pertama**: saldo baris pertama + debit pertama - kredit pertama. Saldo akhir memakai saldo transaksi terakhir dalam periode laporan yang tercetak. Saldo baris pertama sendiri merupakan saldo setelah transaksi, sehingga tidak boleh langsung dijadikan saldo awal.

Perhitungan hanya diterima bila identitas, mata uang dan periode tersedia; semua baris terbaca, berurutan dan tanpa kesalahan; seluruh saldo berjalan cocok; serta **Total Mutasi Debet/Kredit dan Frekuensi Debet/Kredit** pada footer bank cocok persis dengan total dan jumlah transaksi. Jumlah saldo/mutasi tidak ditebak dari tanggal transaksi. Bukti tidak lengkap atau tidak konsisten tetap tertahan, bukan dipaksa 100%. Saldo tercetak yang ada tidak ditimpa. Dukungan footer ini memakai label laporan tersebut; layout bank lain memerlukan bukti yang sesuai.

Pada **Lihat Hasil / Preview**, panel validasi menampilkan **Dihitung dari mutasi**, rumus dan rentang baris sumber. Nilai perhitungan beserta bukti tersimpan dalam hasil parsing terenkripsi dan hash audit. File sumber dan attempt lama tetap tersimpan. Perubahan interpretasi membuat attempt baru, bukan menimpa histori.

Setelah parsing dan validasi 100%, alur existing mengajukan **Submit Review** otomatis jika semua guard/izin lulus. Selanjutnya lakukan Review Bukti lalu approval sesuai kewenangan. Ini belum membuat transaksi bank operasional sampai approval berhasil; tidak mengirim transaksi ke SAP. Mode uji satu akun hanya berlaku sesuai konfigurasi Testing, bukan otomatis untuk namespace Production.
