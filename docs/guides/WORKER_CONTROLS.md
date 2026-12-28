# Worker & Scheduler FAROS

Berlaku untuk `faros_new_suite_pak_vian`. Masuk dengan administrator yang mempunyai izin global `admin.companies`, lalu buka **Koneksi SAP & Sync**. Panel **Worker & Scheduler** tersedia pada tab-tab modul ini; tidak perlu membuka terminal untuk setiap aktivasi.

| Kontrol | Yang dikendalikan |
|---|---|
| Dokumen | Intake, scan, parsing dan email melalui worker existing |
| SAP | Sinkronisasi dan pengambilan bukti SAP existing |
| Rekonsiliasi | Matching/analisis utama, display dan dashboard |
| Closing | Worker persiapan laporan dan histori `closing_display`, terpisah dari Rekonsiliasi |
| Scheduler FAROS | Eksekusi jadwal existing, termasuk jadwal Closing, recovery dan enqueue |

Klik **Aktifkan** lalu tunggu status. **Sedang diaktifkan** berarti permintaan diterima, belum membuktikan worker aktif. **Aktif**, **Siaga**, **Sebagian aktif**, **Menunggu kapasitas**, dan **Perlu pemeriksaan** mengikuti lock/heartbeat aktual. Tombol dan status diperbarui setiap lima detik selama halaman terlihat; **Periksa status** membaca ulang tanpa menjalankan proses.

Klik **Hentikan** untuk menonaktifkan proses secara persisten. Pekerjaan aktif diselesaikan dahulu, sehingga status dapat menunjukkan **Menyelesaikan pekerjaan**. Antrean, reservasi, bukti, alokasi dan histori dipertahankan. Setelah selesai muncul **Dinonaktifkan**. Proses tidak diaktifkan kembali oleh kunjungan halaman lain; gunakan **Aktifkan** di panel ini untuk membukanya kembali. Closing tidak ikut dihentikan ketika hanya Rekonsiliasi yang dihentikan, dan sebaliknya.

Kontrol ini berlaku untuk seluruh perusahaan/sumber pada instalasi ini; bukan pengaturan satu perusahaan. Menjalankan worker tidak mengubah izin finansial, tidak membuat approval, dan tidak menyatakan angka laporan selesai/terverifikasi. Setiap job tetap memeriksa otorisasi dan bukti aslinya.

Scheduler terkelola hanya mempunyai satu pemilik dan menjalankan jadwal paling banyak sekali setiap menit. Cron existing yang memakai source/config/cache/database yang sama mengikuti pause dan mutex jadwal yang sama. **Cron terdeteksi** adalah pengamatan tick aktif/terbaru, bukan jaminan daemon cron OS terus berjalan. Panel tidak menghapus cron, mematikan service OS atau membunuh proses. Saat berhenti, scheduler menunggu tick yang sudah berjalan selesai.

Jika aktivasi gagal atau timeout, klik **Periksa status** sebelum mengulang; browser tidak mengulang POST otomatis. PHP CLI dan izin menjalankan proses harus tersedia pada server, storage privat harus dapat ditulis, serta database queue/retry_after existing harus valid. Start Dokumen tetap mensyaratkan kesiapan scanner dan konfigurasi uncached sesuai pipeline intake existing. Kontrol SAP, Rekonsiliasi, Closing dan Scheduler tetap dapat digunakan dengan konfigurasi cached yang valid. Tidak ada perubahan .env yang diwajibkan fitur ini.

Deploy source lengkap, termasuk komponen PHP/Blade/JS baru. Aset SAP dan modul kontrol diberi versi agar browser mengambil perubahan. Pertahankan storage privat saat deployment agar status nonaktif tidak hilang. Kontrol proses sudah diuji dengan fixture terisolasi; proses operasional tidak diaktifkan/dihentikan oleh verifikasi ini.
