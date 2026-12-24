# Pemberian NIK berurutan

Pengguna secara eksplisit mengizinkan pengisian identitas akun existing mulai `00001` dan seterusnya. Instruksi ini menggantikan batasan sebelumnya yang menunggu daftar NIK asli untuk pengisian kali ini.

Scope: akun yang belum mempunyai NIK pada database FAROS terkonfigurasi; urut ID pengguna, lewati nomor yang sudah digunakan, pertahankan NIK existing. Gunakan service `UserNik` dan administrator aktif berizin `admin.users`, dalam satu transaksi dengan audit. Jangan mengubah password, status akun, role, grant, dokumen atau transaksi finansial. Tidak menambahkan generator otomatis pada akun baru.

Acceptance: setiap akun yang belum dipetakan memperoleh NIK unik berformat angka dengan minimal lima digit, dimulai `00001`; assignment diaudit; password/status/role/grant tetap sama. Periksa kembali hasil sesudah commit. Daftar identitas akun disampaikan langsung kepada pengguna dan tidak ditambahkan ke dokumentasi publik/repository.

Rollback: jika pemeriksaan di dalam transaksi gagal, seluruh assignment dibatalkan. Setelah commit, koreksi NIK melalui pengaturan admin yang diaudit; jangan mengubah password atau menghapus kolom identitas.

Hasil aktual: delapan akun existing yang sebelumnya belum memiliki NIK berhasil diberi identitas `00001`–`00008` berdasarkan ID ascending. Delapan event `user.nik_changed` tercatat melalui service existing dengan actor administrator aktif yang memiliki `admin.users`. Pemeriksaan sebelum commit memastikan password, remember token, email, nama, status aktif, role dan company grant tidak berubah. Semua assignment berada dalam satu transaksi. Tidak ada perubahan schema/source aplikasi ataupun penambahan akun. Pemeriksaan ulang sesudah commit dilakukan melalui koneksi baru. Helper mutasi sekali pakai di private runtime dihapus setelah selesai.

Tidak mengulang suite otomatis untuk perubahan data admin ini; perilaku service/login sudah diuji pada delivery sebelumnya (36 tes, 298 assertions). Verifikasi kali ini adalah mutasi administratif live dan pembacaan hasilnya, bukan login menggunakan password akun operasional. Histori verifikasi awal yang mencatat 0 NIK berlaku sebelum instruksi lanjutan pengguna ini.
