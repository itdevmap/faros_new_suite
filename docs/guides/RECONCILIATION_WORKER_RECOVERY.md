# Menjalankan kembali proses rekonsiliasi dari aplikasi

Buka **Rekonsiliasi Bank > Matching**, pilih sumber dan rekening yang benar. Panel **Status Proses Rekonsiliasi** berada di atas daftar mutasi.

1. Klik **Periksa Status** untuk mengetahui keadaan terbaru.
2. Jika tertulis **Tidak aktif**, klik **Jalankan Proses** sekali.
3. Tunggu status **Sedang diaktifkan** berubah menjadi **Aktif**. Antrean yang sudah tersimpan akan dilanjutkan; tidak perlu mengunggah ulang rekening koran.
4. Pantau progres matching yang sudah tersedia dan perbarui daftar setelah analisis selesai. Proses aktif berbeda dari seluruh transaksi sudah selesai dianalisis.

Pengguna dengan hak **bank.match.create** pada perusahaan/rekening terkait dapat mengaktifkan proses. Pengguna dengan hak melihat matching dapat memeriksa status. Tidak ada role atau hak keuangan baru yang otomatis diberikan.

| Status | Tindakan |
|---|---|
| Aktif | Tunggu progres antrean; tombol aktivasi dinonaktifkan |
| Tidak aktif | Klik Jalankan Proses |
| Aktif tanpa penjaga | Klik Aktifkan Penjaga; pekerjaan aktif dipertahankan |
| Sedang diaktifkan | Tunggu pembaruan status |
| Sedang dihentikan | Tunggu pekerjaan aktif selesai, lalu periksa status |
| Perlu pemeriksaan | Proses/penjaga masih terkunci dengan status tidak segar; administrator perlu memeriksa sebelum pemulihan |
| Belum siap | Administrator perlu memeriksa konfigurasi antrean |

Jika aktivasi gagal atau melewati waktu tunggu, klik **Periksa Status** sebelum mencoba lagi. Sistem tidak menampilkan Aktif hanya karena tombol sudah diklik. Pemeriksaan otomatis dibatasi 30 permintaan/10 menit, menunda pemeriksaan saat tab tersembunyi, dan berhenti pada pergantian halaman. Pemeriksaan manual tersedia kembali kapan pun.

Satu proses rekonsiliasi melayani antrean pada instalasi FAROS ini. Setiap pekerjaan tetap memakai sumber, actor, bukti, kapasitas dan kewenangan aslinya. Tombol ini tidak menghapus antrean, membuka hold, mengganti hasil, memberi approval atau menulis SAP. Pekerjaan otomatis yang sebelumnya sudah diotorisasi dapat melanjutkan proses sesuai kebijakan aslinya.

Gunakan **Ctrl+F5** sekali setelah pembaruan agar modul tampilan terbaru dimuat. Normalnya pemulihan worker yang berhenti dapat dilakukan dari panel ini tanpa perintah terminal.
