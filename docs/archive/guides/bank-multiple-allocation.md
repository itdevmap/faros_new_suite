> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multiple Allocation — panduan pengguna

Pembaruan 19 November 2026. Menu: **Rekonsiliasi Bank → Matching** pada tampilan operasional. Muat ulang browser dengan Ctrl+F5 setelah pembaruan.

1. Pastikan perusahaan, sumber SAP, lingkungan, rekening bank, snapshot dan tanggal cut-off sudah benar. Pilih satu mutasi bank pada daftar.
2. Pada **Alokasi Mutasi ke Beberapa Dokumen**, centang dokumen yang ingin dialokasikan. Sistem mengisi nominal sampai batas nilai sumber dan sisa mutasi.
3. Gunakan **+ Tambah Alokasi** untuk mencari nomor dokumen atau partner dan memfilter tipe AR, AP, IP, OP, JE, CM-AR atau CM-AP. Pilihan tetap tersimpan ketika mengganti filter/halaman dalam editor mutasi yang sama.
4. Ubah kolom **Alokasi** untuk pembayaran sebagian. Format angka Indonesia: `1.200.000,25`. Total Alokasi dan Sisa Selisih diperbarui langsung. Tombol × menghapus baris dari draft; Reset Draft mengosongkan pilihan.
5. Periksa total dan sisa selisih. **Simpan Draft** membuat draft FAROS; dokumen pilihan dapat diperiksa pada detail draft. Review dan approval tetap menggunakan alur dan kebijakan FAROS yang berlaku. Selisih nol bukan bukti approval ataupun perintah pelunasan SAP.

Contoh pengujian sintetis: mutasi masuk Rp200.000, invoice AR Rp120.000 dan Rp80.000 melalui IP yang sama. Centang kedua invoice: total Rp200.000, sisa Rp0. Payment induk menjadi tidak dapat dicentang bersamaan karena mewakili kas yang sama. Server menyimpan dua atribusi dokumen tetapi hanya satu alokasi baris GL bank.

Klik nomor dokumen untuk melihat metadata sumber. Nominal pada tabel merupakan nominal sumber/relasi pembayaran pada snapshot, **bukan outstanding AR/AP final**. Invoice atau credit memo yang belum memiliki hubungan bank GL yang terbukti tetap dapat ditemukan di pencarian, tetapi tidak dapat dialokasikan; alasannya ditampilkan. FAROS tidak membuat hubungan jurnal atau pembayaran SAP untuk mengisi kekosongan tersebut.

Jika dokumen belum muncul, gunakan Tambah Alokasi dan periksa filter, hak AR/AP, cut-off, snapshot serta sisa kapasitas. Dokumen dari sumber/perusahaan lain tidak ditampilkan. Jika sumber berubah atau permintaan gagal, editor menampilkan pesan dan menonaktifkan Simpan; coba lagi atau muat ulang setelah memastikan sumber. Selama loading atau pengiriman draft, tindakan terkait dinonaktifkan untuk mencegah pengiriman ganda. Pada layar kecil, geser tabel secara horizontal; halaman utama tidak melebar.

Draft yang belum disimpan akan hilang saat berpindah mutasi/halaman. Perubahan ini tidak melakukan posting SAP, tidak mengubah engine matching dan tidak otomatis melunasi AR/AP. Pengujian teknis menggunakan Testing sintetis; penerimaan bisnis pada data SMA tetap perlu dilakukan oleh pengguna.
