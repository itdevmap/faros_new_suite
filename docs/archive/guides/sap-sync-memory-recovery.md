> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Memulihkan worker SAP setelah kehabisan memori

18 November2026. Menu terdampak: Koneksi SAP & Sync → Sync Periode/Riwayat. Hubungan langsung: snapshot SAP yang dibaca Bank, AR/AP dan Working Capital. Tidak perlu mengubah menu lain atau mengulang upload CSV.

Perintah worker sebelumnya mengikuti batas PHP bawaan128MB. Sinkronisasi lama juga menahan semua objek di RAM sebelum publish. Implementasi sekarang meminta20record/halaman, memvalidasi halaman, menampung row sementara terenkripsi dan menyimpan snapshot secara atomik setelah semua objek dan bukti lolos. Buffer dan hash diproses bertahap; temporary file ditutup/dihapus saat selesai/gagal. Presisi nominal, hash historis, aturan sumber, hak akses dan approval dipertahankan. Tidak ada perubahan schema.

## Langkah pengguna

1. Tutup terminal worker SAP lama yang sudah error. Biarkan terminal web FAROS tetap aktif. Gunakan satu worker SAP saja.
2. Buka PowerShell baru di root faros_new_suite, lalu jalankan:

```powershell
cd .\faros-app
php -d memory_limit=512M artisan queue:work database --queue=sap --sleep=3 --timeout=600 --tries=1 --memory=384 --env=local
```

`-d memory_limit=512M` memberi headroom512MB pada proses ini saja; tidak mengubah php.ini/web. `--memory=384` adalah batas untuk me-restart worker setelah job, bukan pengganti memory_limit. Database queue retry_after900detik harus lebih besar dari timeout job600detik. Runtime local sama dengan web8871; label sumber Testing bukan alasan memakai .env.testing yang merupakan database QA terpisah. Perintah ini tidak mencegah operator membuka worker kedua; jalankan hanya satu terminal, seperti pemeriksaan proses saat recovery.

3. Refresh Koneksi SAP & Sync → Riwayat. Run d929b049 sudah dipulihkan menjadi failed dengan audit pada14:11WIB; job dan riwayat tidak dihapus. Saat worker hidup, job lama dapat ditampilkan failed karena batas percobaan. Pantau ID permintaan baru untuk hasil berikutnya. Riwayat2693record/3objek adalah progress pengambilan terakhir, bukan snapshot lengkap.
4. Setelah run lama dipulihkan, pilih sumber Testing yang benar dan ajukan Sync Periode satu kali lagi dengan periode semula. Ini membuat request baru melalui validasi existing. Jangan memakai queue:retry untuk run yang sudah failed, jangan mereset status ke queued, jangan menghapus job/audit/snapshot.
5. Pantau queued → running → completed/failed. Completed baru berarti snapshot diterbitkan. Jika memory/response/buffer limit masih ditolak, gunakan periode lebih pendek; jangan menyembunyikan objek/record agar terlihat berhasil. COA tidak mempunyai filter tanggal, jadi periode pendek tidak mengurangi seluruh ukuran COA.

Batas tetap berlaku:20MiB response (termasuk body setelah decompression),10000record/objek,500halaman,256MiBbufferterenkripsi. Guard memori konservatif dapat menolak halaman yang terlalu besar agar job gagal dengan audit, bukan fatal.512MB bukan jaminan semua ukuran dataset diterima. No partial snapshot, no SAP business writes. Worker dan jaringan/VPN harus tetap tersedia. Pada Windows tanpa pcntl, timeout PHP job tidak mempunyai jaminan penghentian keras seperti Unix; HTTP timeout tetap30detik/request dan satu worker wajib dijaga. Service supervision permanen belum ditambahkan oleh perbaikan ini.

Tes lokal sintetis dan probe128MB bukan bukti sinkronisasi ulang SAP nyata berhasil. Periksa status terbaru sebelum mencatat hasil UAT. Jika masih running karena worker mati, minta recovery terkendali; jangan jalankan recovery-stale global tanpa meninjau run lain.
