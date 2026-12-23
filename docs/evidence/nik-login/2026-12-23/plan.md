# Identitas akun NIK

Permintaan: mengganti identitas email dengan NIK. Definisi NIK (karyawan atau KTP) dan pemetaan akun existing masih dimintakan kepada pengguna. Tidak membuat nomor NIK dari ID user, nama atau email, dan tidak mengganti password/role/company grant.

Scope independen: kolom users.nik nullable dan unik bertipe teks, dukungan pengisian NIK berizin melalui administrasi, validasi nilai/duplikasi, serta tes/dokumentasi. Nol di depan dipertahankan. Email existing tetap disimpan. Aktivasi login wajib mempertahankan akses akun yang belum dipetakan sampai data NIK asli tersedia.

Migrasi tidak dijalankan pada database operasional sambil menunggu data/keputusan pengguna. Kode harus aman sebelum migrasi diterapkan. Perubahan matching/rematch dari tugas sebelumnya tidak dijalankan oleh pekerjaan ini.
