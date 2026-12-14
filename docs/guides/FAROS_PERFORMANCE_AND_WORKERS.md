# Panduan Bank-to-GL dan worker — 13 Desember 2026

Perbaikan ini berlaku pada aplikasi lokal FAROS. Data SAP berlabel Production tetap dibaca dari snapshot lokal; perubahan ini belum dideploy ke server Production. Laporan dan bukti teknis: [performance](../faros-v2/performance/10-performance-test-results.md).

1. Muat ulang aplikasi dengan Ctrl+F5 agar JavaScript terbaru digunakan. Pilih perusahaan/sumber SAP, rekening, snapshot dan cutoff yang sesuai, lalu buka **Rekonsiliasi Bank → Bank-to-GL**.
2. Hasil yang sudah disiapkan ditampilkan bersama waktu persiapan, waktu snapshot SAP dan jumlah baris rekening koran/GL. Waktu persiapan bukan bukti sinkronisasi baru atau persetujuan keuangan. Snapshot yang tidak mencakup cutoff tetap ditolak sesuai aturan sebelumnya.
3. Bila persiapan diperlukan, filter dan navigasi tetap tersedia. Persiapan memakai job existing; halaman memeriksa hasil melalui GET terbatas. Halaman tersembunyi menunda pemeriksaan. Setelah gagal atau batas pemeriksaan tercapai, loader berhenti dan tombol **Coba lagi** tersedia. Tombol ini memeriksa/menjadwalkan persiapan tampilan yang diizinkan; tidak mengulang approval atau posting.
4. Bila hasil belum tersedia, jangan menganggap nominal kosong sebagai nol. Pilih snapshot/statement approved yang benar dan periksa worker. Hasil dengan sumber/versi/cutoff lama tidak dipakai sebagai hasil terkini.
5. Administrator yang memiliki `sap.connection.manage` dapat membuka **Koneksi SAP & Sync → Riwayat → Kinerja & Antrean**. Panel menampilkan kesehatan worker/penjaga, job menunggu/berjalan/gagal, durasi sampel, request lambat, proses terakhir dan sync berhasil terakhir. Ringkasan infrastruktur ini tidak memberi akses nominal perusahaan lain atau otorisasi approval. Rata-rata berasal dari maksimal 200 event terbaru, bukan seluruh histori.

## Operasi worker

Jalankan `START_FAROS_APP.ps1` seperti biasa. Startup memastikan satu penjaga SAP dan satu penjaga rekonsiliasi, serta mempertahankan penjaga intake existing. Penutupan console startup tidak menghentikan worker secara paksa. Ini tidak memasang Windows boot service; setelah reboot, startup FAROS masih perlu dijalankan. Penjadwal sistem/OS service Production harus dipasang dan diuji oleh deployment owner secara terpisah.

Perintah tetap dari direktori `faros-app`:

```powershell
php artisan faros:queue:ensure sap --env=local
php artisan faros:queue:ensure reconciliation --env=local
php artisan faros:sap:stop --env=local
php artisan faros:reconciliation:stop --env=local
```

`ensure` mempertahankan worker/penjaga yang masih memiliki lock. `stop` meminta berhenti setelah pekerjaan aktif selesai. Untuk pemeliharaan lokal, helper `scripts/faros-performance-maintenance.ps1 -Reload` menolak antrean yang belum kosong atau PID yang tidak terverifikasi, menunggu kedua proses berhenti, lalu meminta penjaga baru. Jangan membunuh proses aktif, menghapus lock, mereset antrean/cache, atau menjalankan `queue:retry all`.

Penjaga memulai ulang worker setelah recycle/crash dengan jeda bertahap; lima kegagalan dalam sepuluh menit membuka circuit dan memerlukan pemeriksaan operator. Periksa log privat runtime dan `storage/logs/performance-YYYY-MM-DD.log`, korelasikan request/job ID. Jangan menyalin payload, token, cookie atau credential ke laporan.

Retry failed job hanya untuk UUID yang telah diperiksa sumber/izin/versi/cutoff dan penyebab gagalnya. Riwayat gagal dipertahankan kecuali mekanisme retry framework mengonsumsi UUID yang dipilih. Pengujian task ini hanya me-retry UUID fixture Testing miliknya; tidak me-retry failed job historis aplikasi lokal.

## Batas yang perlu diketahui

Worker memakai memori terbatas dan recycle normal. Pada Windows tanpa PCNTL, opsi `--timeout` bukan hard kill. Reservation database diperbarui oleh aktivitas nyata setiap minimal 15 detik, dengan pemeriksaan pemilik/attempt. Transport SAP tetap memiliki timeout/retry/page/record/spool limit existing. Batas persiapan display 480 detik bersifat kooperatif. Hang di luar aktivitas terpantau belum memiliki jaminan preemption; verifikasi OS service, reboot dan deadline target server tetap menjadi gate deployment.

Perbaikan tidak menulis dokumen SAP dan tidak membuat keputusan matching, approval atau snapshot keuangan baru. UAT bisnis dan canonical checklist tidak otomatis berubah karena pengujian teknis ini.
