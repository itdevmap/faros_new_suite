# Pemulihan akses awal FAROS

Update18Desember2026: insiden terbaru adalah web/listener tidak merespons dengan database tetap READY. Launcher Local kini memeriksa HTTP dan menjalankan web detached. Gunakan [panduan web](WEB_ACCESS_RECOVERY.md); penyebab database berhenti pada15Desember di bawah tetap merupakan catatan historis.

15 Desember 2026. Insiden error500 pagi ini terjadi karena MySQL8 lokal3307 berhenti, sementara web8871 tetap aktif. Sesi/login membutuhkan database tersebut. Akses login sudah dipulihkan tanpa menghapus sesi atau mengubah akun.

Jalankan aplikasi dari folder proyek menggunakan launcher yang diperbarui:

```powershell
powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1
```

Launcher memeriksa database sebelum tampilan, worker dan web. Jika instance MySQL8.4.3 Laragon existing3307 berhenti, launcher dapat menjalankannya secara tersembunyi dengan data existing dan koneksi loopback. Tidak ada instalasi database, pembuatan schema/akun, upgrade, penggantian password atau penghentian proses lain. MySQL5.5 pada3306 tidak digunakan.

Pemeriksaan tanpa menjalankan database:

```powershell
powershell -ExecutionPolicy Bypass -File .\scripts\ensure-faros-local-database.ps1 -Environment Local -CheckOnly
```

Startup menunggu pemulihan database hingga45detik. Jika konfigurasi, autentikasi, versi atau data existing tidak sesuai, startup ditahan. Administrator memeriksa log mysql-local pada faros-app/storage/logs. Jangan melakukan setup ulang atau menghapus data/sesi/cache untuk memulihkan akses.

Saat database terputus, halaman menampilkan **Koneksi data belum siap**, status503. GET menyediakan tombol Muat ulang. Formulir tidak dikirim ulang otomatis; setelah koneksi pulih, periksa hasil terakhir sebelum mengirim ulang. Password dan hak akses tetap menggunakan akun existing.

Buka kembali http://127.0.0.1:8871/login atau muat ulang halaman error. Tidak perlu menghapus cookie. Launcher ini bukan pemasangan service/autostart Windows; jalankan launcher saat memulai penggunaan aplikasi. Instalasi di luar layout Laragon yang diverifikasi memerlukan konfigurasi deployment tersendiri.

[Laporan dan bukti](../reviews/INITIAL_ACCESS_RECOVERY_20261215.md).
