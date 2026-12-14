# Sinkronisasi PMI dengan halaman otomatis

Menu: **Koneksi SAP & Sync → Sync Periode / Riwayat**. Pilih **PMI · Production** pada sumber global lalu Terapkan Global.

Kegagalan sebelumnya `SAP_MEMORY_BUDGET` disebabkan halaman invoice besar ketika100record diminta sekaligus. Sistem sekarang meminta ulang halaman yang terlalu besar dengan jumlah record lebih kecil secara otomatis. Periode dan daftar objek tetap mengikuti permintaan. Batas keamanan memori dan ukuran respons tetap berlaku.

Data tahunan PMI juga melewati penampungan sementara256MiB. Kapasitas lokal kini512MiB setelah ruang disk diperiksa. Administrator dapat mengatur `FAROS_SAP_MAX_BUFFER_MIB` pada server (default256, dibatasi16–1024MiB); ini ruang disk sementara terenkripsi, terpisah dari batas memori PHP. Perubahan konfigurasi dimuat saat worker dimulai ulang setelah pekerjaannya selesai. Ukuran baris, respons, jumlah halaman/record dan validasi keuangan tetap dibatasi.

Pantau permintaan terbaru pada Riwayat: `queued` menunggu worker, `running` masih mengambil atau menyimpan data, `completed` berarti seluruh objek berhasil dan snapshot diterbitkan. Jumlah record pada `failed` hanyalah progres terakhir; bukan snapshot lengkap. Baris gagal lama tetap disimpan sebagai riwayat.

Jika worker tidak aktif, administrator dapat memakai **Aktifkan Worker** di halaman SAP. Hindari membuat permintaan berulang saat status masih queued/running. Jangan mengulangi periode yang sudah completed hanya karena baris gagal lama masih terlihat.

Worker yang sudah memuat perbaikan memperbarui indikator saat ada progres pengambilan atau penyimpanan data. Sinkronisasi lama tidak otomatis dianggap macet hanya karena melewati10menit. Administrator memuat perubahan worker setelah pekerjaan aktif selesai; tidak perlu memutus sinkronisasi yang sedang berlangsung.

Apabila satu dokumen tetap melampaui batas bahkan pada halaman1record, proses akan gagal dengan informasi error dan tanpa menerbitkan snapshot parsial. Hubungi administrator untuk pemeriksaan ukuran dokumen. Koneksi jaringan/VPN juga harus tersedia; gangguan koneksi dapat mempunyai penyebab berbeda dari ukuran halaman.

Sinkronisasi membaca SAP dan menyimpan snapshot FAROS. Status completed terpisah dari review, approval dan rekonsiliasi keuangan. Detail hasil perbaikan dan bukti pengujian: [PMI_SYNC_RECOVERY_20261212.md](../reviews/PMI_SYNC_RECOVERY_20261212.md).


## Penguatan startup worker - 12 Desember 2026

Managed command sekarang menormalkan memori CLI rendah/tanpa batas menjadi 512 MiB sebelum mengambil antrean, termasuk ketika dijalankan manual. PHP global/web tidak berubah. Paging adaptif, budget decoder dan spool terbatas tetap berlaku. [Panduan holding dan memori](HOLDING_CONFIGURATION_AND_SAP_MEMORY.md).
