# Akun bank pada Upload Rekening Koran

Buka Rekening Koran → Upload Manual. Pilihan Akun bank hanya berisi rekening aktif pada perusahaan, sumber SAP, dan lingkungan yang diterapkan pada Sumber Global, serta perusahaan yang dapat diakses pengguna dengan izin `bank.statement.upload`.

Jika MAP Production kosong, tetapi rekening terlihat pada Akun Bank & Identitas, periksa pesan di bawah pilihan Akun bank. Hak konfigurasi dapat memperlihatkan master rekening tanpa memberikan hak upload ke perusahaan tersebut.

Untuk pesan **Akses upload untuk MAP belum tersedia**, administrator lain membuka **Administrasi → Company Access**, memilih akun pengguna yang membutuhkan upload dan perusahaan MAP, lalu memberikan akses lihat. Role pengguna harus tetap memiliki izin upload. Hak approve adalah pengaturan terpisah; tidak diperlukan untuk membuat rekening muncul. Sistem melarang pengguna memperluas akses perusahaannya sendiri. Semua perubahan akses memakai audit resmi.

Setelah administrator menyimpan akses, muat ulang Upload Manual dengan MAP Production tetap terpilih. Rekening yang sudah terdaftar akan muncul tanpa pendaftaran ulang atau upload ulang. Nomor rekening tetap disamarkan.

Pesan lain membedakan role tanpa izin upload, rekening nonaktif, sumber tanpa rekening, dan tampilan simulasi. Periksa Sumber Global sebelum mengubah status atau mendaftarkan rekening. Jangan mengganti sumber untuk mengunggah dokumen perusahaan yang berbeda. Berkas yang diunggah tetap masuk karantina, diperiksa scanner, diparsing dan divalidasi; tersedia dalam daftar tidak berarti sudah disetujui.
