# Koneksi SAP & Sync

**IMPLEMENTED** sebagai pembaca SAP Business One Service Layer. Koneksi live deployment **NOT VERIFIED** pada restrukturisasi. Posting live **PLANNED**.

Daftarkan sumber berizin dengan company, endpoint dan CompanyDB, lalu jalankan tes koneksi. Client memeriksa sumber dan transport sesuai policy. Snapshot mengikat source, versi, company, partisi dan periode. Koneksi SAP mempunyai identitas terpisah dari pilihan user FAROS.

Halaman Koneksi SAP dapat menampilkan dan menguji sumber terdaftar melalui pemilih sumber lokal. Sinkronisasi mengikuti sumber global yang dipilih.

Ringkasan sumber selalu menampilkan perusahaan, CompanyDB, lingkungan, versi, dan status uji. **Data Source** memuat pengaturan dan kredensial sumber, **Test Koneksi** menampilkan hasil uji terakhir, **Sync Periode** memuat form periode dan snapshot, dan **Riwayat** menampilkan status, penyimpanan, serta tautan untuk membuka snapshot.

## Worker & Scheduler

Administrator dengan izin global `admin.companies` dapat membuka **Kontrol worker dan scheduler** di bawah isi tab. Status **Worker Sinkronisasi SAP** terlihat di samping isi utama, atau di bawahnya pada layar sempit. Setiap baris kontrol mempunyai **Aktifkan** dan **Hentikan**:

| Baris | Proses yang dikelola |
|---|---|
| Dokumen | Intake, parsing dan email |
| SAP | Sinkronisasi, saldo awal GL dan discovery SAP |
| Rekonsiliasi | Worker utama, matching, display dan dashboard |
| Scheduler FAROS | Jadwal Laravel FAROS yang sudah terdaftar |

Status diperiksa ulang setiap lima detik tanpa memuat ulang halaman. Siaga berarti penjaga sehat menunggu pekerjaan. Aktivasi baru ditampilkan sebagai Sedang diaktifkan sampai heartbeat dan lock mengonfirmasi pemilik proses. Hentikan bersifat kooperatif: pekerjaan aktif diselesaikan, antrean tidak dihapus dan pause disimpan agar polling/auto-ensure tidak mengaktifkannya kembali. Tunggu penghentian selesai sebelum mengaktifkan lagi. Panel monitoring SAP existing tetap tersedia; pengguna SAP tanpa izin global tidak memperoleh kontrol lintas perusahaan.

Scheduler dapat dijalankan oleh proses terkelola dari panel, atau mendeteksi tick cron/schedule:work existing. Hentikan mematikan eksekusi jadwal FAROS melalui guard aplikasi, tanpa menghapus cron atau service OS. Tick yang sedang berjalan ditunggu; managed scheduler dan cron menggunakan mutex per jadwal/menit pada database cache. [Operasi dan persyaratan server](../technical/background-jobs.md#kontrol-proses-dari-halaman-sync), [hasil verifikasi](../evidence/runtime-controls/2026-12-24/verification.md).

Test Koneksi membaca mata uang lokal CompanyDB dari SAP dan menyimpan nilai terverifikasi pada audit sumber dan versi yang sama. Worker dan halaman keuangan memakai bukti tersebut. Mapping `FAROS_SAP_LOCAL_CURRENCIES_JSON` tetap dapat dibaca untuk sumber lama yang belum punya bukti. Jika mata uang belum tersedia, sync masih dapat menyimpan snapshot dan AR/AP menunggu verifikasi sumber. Dashboard dan Command Center memakai periode snapshot bank terbaru pada scope terpilih ketika periode dan statement approved belum tersedia.

Administrator SAP dapat memilih mode **Aktif** atau **Nonaktif** di **Pengaturan verifikasi TLS** untuk sumber terpilih. Verifikasi aktif secara default. Mode Nonaktif tetap memakai HTTPS dan melewati pemeriksaan sertifikat dan nama host. Setiap perubahan tercatat di audit trail dan memerlukan **Test Connection** ulang pada sumber aktif. Untuk memverifikasi sertifikat dari CA internal, sediakan berkas CA lewat `FAROS_SAP_CA_FILE` di server FAROS.

| Koleksi | Pemakaian |
|---|---|
| CoA, JournalEntries | Mapping GL, mutasi, opening dan closing bersyarat |
| Invoice, Credit Memo, DP | Portfolio dan evidence settlement AR/AP |
| IncomingPayments, VendorPayments | Aplikasi existing dan atribusi Bank |
| Internal Reconciliation dan BP | Lookup yang diizinkan sesuai source dan kontrak. Cakupan historis IR tetap terbatas |

Gunakan Sync Periode atau refresh scoped AR/AP. Lihat [lifecycle data](../business-process/data-synchronization.md) dan [pembayaran](../business-process/payment-workflow.md).

**Sync Periode lanjutan bersifat kumulatif secara default.** Jika data 1–18 sudah tersedia dan pengguna meminta 19–22 pada sumber yang sama, FAROS menarik ulang 1–22 sebagai satu snapshot baru. Rentang yang bersambung atau tumpang tindih dapat diteruskan, termasuk melewati batas bulan, sampai batas jendela 366 hari. Tanggal akhir tetap sesuai permintaan. Company, source, environment, CompanyDB, versi sumber dan cakupan objek harus sesuai; snapshot arsip, gagal atau publikasi yang tidak dapat diverifikasi tidak memperluas cakupan. Riwayat menampilkan periode efektif dengan keterangan tanggal awal yang diminta.

Penarikan kumulatif memperbarui saldo/status dokumen lama. FAROS tidak menjumlahkan snapshot atau menggabungkan saldo native dari waktu ekstraksi berbeda. Dokumen yang sudah tidak dikembalikan sumber tidak disalin kembali dari snapshot lama. Pemilihan IR berdasarkan ID, CoA discovery, serta mode open-items AR/AP mempertahankan kontraknya. Gap tidak diklaim tercakup oleh perluasan otomatis. Batas halaman/record/buffer dan publikasi atomik tetap berlaku; kegagalan tidak menghapus snapshot sebelumnya. Pengaturan `FAROS_SAP_CUMULATIVE_PERIOD_ENABLED=false` mengembalikan sync periode independen.

### Cek snapshot dan perbarui data dalam satu halaman

Buka **Koneksi SAP & Sync → Sync Periode**, lalu pilih tanggal awal, cut-off, dan kelompok objek satu kali. **Lihat data tersimpan** mencari publikasi selesai yang terverifikasi, mencakup tanggal awal, dan berakhir tepat pada cut-off pilihan. Daftar objek menampilkan ID SAP serta tanggal posting dengan filter awalan ID.

**Perbarui dari SAP** memakai pilihan yang sama untuk mengantrekan penarikan SAP dengan izin `sap.sync.execute`. Pantau progres pada halaman yang sama. **Buka snapshot** di riwayat tersedia setelah berhasil dan membuka publikasi terkait. Selama penarikan berjalan, snapshot yang sudah tersedia tetap menunjukkan waktu pengambilannya. Penarikan kumulatif membaca ulang periode agar koreksi, saldo, dan perubahan status dokumen lama ikut terbaca.

**Lihat CoA tersimpan** menampilkan kode, nama, dan mata uang akun dari publikasi CoA terverifikasi menurut waktu ekstraksi terbaru. Saldo akun dikecualikan dari tampilan metadata. Pencarian snapshot dan CoA memakai izin `sap.view`, sumber dan versi sumber aktif dalam cakupan perusahaan, serta partisi yang dipilih. Membuka data tersimpan tidak memanggil SAP, membuat job, atau menambah snapshot.

Verifikasi 11 Desember 2026 pada PTL (#4) membaca IDR melalui Test Koneksi dan menyelesaikan analisis AR/AP dari snapshot 1?11 Desember. Dashboard memperoleh saldo untuk 61 invoice AR dan 121 invoice AP. AR masih parsial sesuai kelengkapan evidence. Suite QA terfokus lulus 71 tes dengan 565 asersi. Tidak ada migrasi schema untuk penyimpanan metadata ini.

Sumber [SAP Controller](../../faros-app/app/Http/Controllers/SapController.php), [SapPolicy](../../faros-app/app/Services/Sap/SapPolicy.php), [SapSync](../../faros-app/app/Services/Sap/SapSync.php), [config](../../faros-app/config/sap.php).

## Snapshot ringkas sejak penarikan (22 Desember 2026)

Client meminta transfer `gzip, deflate` dengan decoding HTTP terkelola. Pengurangan byte jaringan bergantung pada dukungan server SAP; respons biasa tetap didukung. Batas ukuran diperiksa pada transfer dan hasil dekompresi. Buffer per baris memakai DEFLATE level 9 sebelum enkripsi. Saat publikasi, setiap payload langsung dikompresi sebelum enkripsi, termasuk bila shared payload belum aktif atau schema penyimpanan bersama belum tersedia. Tidak perlu menunggu maintenance malam agar snapshot baru menjadi ringkas. Semua field sumber, identitas, nominal, relasi, dan hash logis tetap utuh.

Penyimpanan bersama tetap memakai deduplikasi per namespace sumber. Snapshot lama tidak dihapus atau ditulis ulang oleh perubahan ini dan tetap terbaca. Ukur sampel tanpa menulis database melalui `php scripts/snapshot-ingest-size-profile.php` dari root repositori, dengan PHP x64 deployment. Angka sampel bukan jaminan pengurangan seluruh database atau transfer jaringan.


## Versi operasional dan histori

Sejak 22 Desember 2026, publikasi dan hasil identik memakai versi/referensi bersama dengan indeks current terpisah. Refresh otomatis dapat memakai hasil existing bila seluruh input dan guard tetap sesuai. Input, kebijakan, cut-off atau kapasitas berubah tetap memerlukan validasi baru. Histori finansial tidak dihapus. Lihat [lifecycle data aktif](../architecture/operational-data-lifecycle.md) dan [relasi database](../technical/database.md).

### Penyimpanan per sinkronisasi — 28 Desember 2026

Kolom **Records / Penyimpanan** pada tab **Riwayat** menampilkan jumlah versi baru, jumlah yang dipakai ulang, dan ukuran payload baru yang berhasil ditulis saat sync. Ukuran tersebut mencakup kolom payload terkompresi atau pointer baru serta blob bersama yang baru dibuat. Alokasi InnoDB, indeks, manifest, dan audit berada di luar angka ini. Hasil lama yang belum mencatat ukuran tampil sebagai **Ukuran belum tercatat**. Sync identik dapat mencatat **0 B payload baru**. Saat status berubah menjadi selesai, polling memperbarui angka dari audit publikasi yang sama dengan riwayat.

Versi SAP baru yang sudah dideduplikasi sebagai satu baris fisik disimpan langsung dengan kompresi lossless yang sama. Jika payload bersama untuk isi itu sudah tersedia, FAROS memverifikasi dan memakai kembali referensinya. Maintenance SAP mengerjakan baris historis yang memenuhi syarat dan melewati snapshot yang sudah memakai referensi baris bersama. Penarikan kumulatif serta cakupan lintas bulan mengikuti konfigurasi existing.

Pada fixture QA, sync identik kedua memakai ulang tujuh versi dengan 0 B payload baru. Kompresi dua snapshot historis identik menyimpan 14 baris logis dengan payload dan referensi total 3.856 B dari 5.612 B, turun sekitar 31%. Verifikasi ini mengukur data sintetis. [Hasil Chrome desktop dan ponsel](../evidence/sap-sync-storage/2026-12-28/results.json)
