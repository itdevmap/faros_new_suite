# Dashboard: nilai, pembaruan dan bukti

Pilih perusahaan, sumber SAP, environment dan periode, lalu Terapkan Global. Angka hanya berasal dari bukti FAROS yang sesuai sumber itu. Sync tidak sama dengan pembentukan indeks AR/AP atau persetujuan saldo bank.

- Ringkasan baru dipersiapkan worker baca khusus. Nilai yang sudah lolos pemeriksaan ditampilkan per komponen, walaupun komponen lain belum selesai.
- Jika cache lebih dari 15 menit, hasil terakhir, termasuk komponen AR/AP mandiri, untuk bukti dan scope yang sama dapat tetap tampil dengan waktu verifikasi dan pemberitahuan pembaruan. Maksimal retensi tampilan 24 jam; perubahan bukti atau hak akses membatalkannya.
- AR/AP yang belum mempunyai indeks diminta otomatis oleh worker jika pengguna mempunyai izin analisis modul. Ini tidak menerima pembayaran atau menyetujui dokumen.
- Jika kode perhitungan diperbarui, indeks baru dibuat dan diperiksa; histori lama tidak diubah. Angka dari versi lama tidak dianggap hasil versi baru.
- Bank Difference memerlukan rekening koran approved dan saldo GL untuk tanggal yang sama. Tanggal saldo terakhir tersedia ditulis terpisah dari cut-off SAP.
- Projected Cash dan Weekly Budget memerlukan cut-off serta rencana yang disetujui. Tanpa bukti itu, nilai tetap belum tersedia.

Buka halaman dengan tab terlihat agar pemeriksaan otomatis berjalan. Tombol Coba periksa kembali mengulangi GET status, tidak mengulangi transaksi. Jika masih gagal, periksa riwayat analisis AR/AP atau bukti Bank-to-GL sesuai pesan. Jangan unggah ulang sumber yang sama atau melakukan approval hanya untuk menghilangkan pesan.

Ringkasan parsial bukan laporan resmi. Ekspor laporan tetap memerlukan hasil analisis asli; hasil parsial tidak dapat menjadi baseline approval.

Tidak ada posting SAP, transfer bank, perubahan grants, atau approval otomatis dari pemulihan tampilan ini.
