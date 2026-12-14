# Mengaktifkan worker SAP dari FAROS

12 Desember 2026. Menu: **Koneksi SAP & Sync**, pada semua tab.

1. Muat ulang FAROS dengan **Ctrl+F5** setelah pembaruan ini.
2. Lihat panel **Worker Sinkronisasi SAP** di bawah tab SAP.
3. Jika status **Tidak aktif**, administrator konfigurasi SAP dapat menekan **Aktifkan Worker** sekali.
4. Tunggu status **Aktif**. Status diperbarui setiap sekitar lima detik; **Periksa Status** mengecek ulang segera.
5. Pantau job pada **Riwayat Sinkronisasi**. Worker aktif dan hasil sinkronisasi adalah dua status berbeda.

| Status panel | Arti dan tindakan |
| --- | --- |
| Tidak aktif | Antrean menunggu. Administrator dapat mengaktifkan worker. |
| Sedang diaktifkan | Permintaan startup sudah diterima; menunggu proses siap. |
| Aktif | Proses memegang lock dan heartbeat masih berlaku. Tombol aktivasi dinonaktifkan untuk mencegah proses ganda. |
| Perlu pemeriksaan | Proses masih terkunci tetapi heartbeat tidak berlaku. Minta administrator memeriksa proses; sistem tidak mengambil alih lock. |
| Belum siap | Konfigurasi antrean atau penyimpanan belum siap. Administrator perlu memeriksa server. |

Operator dengan akses SAP dapat melihat status dan menekan Periksa Status. Aktivasi memerlukan izin **sap.connection.manage**; hak sinkronisasi perusahaan tetap terpisah. Satu worker melayani seluruh sumber SAP pada instalasi/database FAROS yang sama, termasuk namespace Testing dan Production yang diizinkan oleh kebijakan sumber. Memilih label SAP Testing tidak mengalihkan worker ke database QA aplikasi.

Bila koneksi browser terputus saat aktivasi, gunakan **Periksa Status** sebelum mencoba mengaktifkan kembali. Sistem tidak mengirim ulang POST secara otomatis. Jika worker berhenti lagi, tombol aktif kembali setelah pemeriksaan status. Browser tidak perlu dibiarkan terbuka setelah worker berhasil aktif.

Job yang sudah gagal tetap tercatat gagal. Aktivasi tidak mereset run, menghapus riwayat atau membuat permintaan sinkronisasi baru. Gunakan alur Sync Periode existing untuk permintaan berikutnya setelah penyebab kegagalan diperiksa. Snapshot tersedia hanya setelah status run **completed**. Tidak ada posting dokumen bisnis ke SAP.

Worker tetap memerlukan server dan jaringan yang tersedia. Fitur ini menyediakan aktivasi manual; belum menambahkan supervisor/service OS yang otomatis memulihkan proses setelah reboot atau keluar karena batas memori. Worker intake/parsing dan rekonsiliasi tetap memakai mekanisme existing.

Contoh tampilan berasal dari database pengujian sintetis, bukan hasil bisnis SAP:

- [Desktop, worker aktif](../evidence/sap-worker-ui/2026-12-12/browser/worker-active-desktop.png)
- [Mobile, worker aktif](../evidence/sap-worker-ui/2026-12-12/browser/worker-active-mobile.png)
- [Bukti pengujian dan batasan](../reviews/SAP_WORKER_UI_20261212.md)
