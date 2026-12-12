> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Satu pengguna, beberapa perusahaan

Buka **Otorisasi & Audit → Company Access** menggunakan akun yang berwenang mengelola akses perusahaan.

1. Di **Company Access & Approval Scope**, pilih satu **Pengguna**.
2. Centang satu atau beberapa perusahaan pada **Perusahaan — bisa pilih lebih dari satu**. Daftar menampilkan perusahaan aktif.
3. Pilih **Akses view: Ya** agar pengguna bisa mengakses perusahaan yang dicentang.
4. Atur **Scope approval** sesuai kewenangan. Pilihan ini tetap memerlukan permission approval dari role; akses beberapa perusahaan tidak otomatis memberikan hak approval.
5. Klik **Simpan Akses Perusahaan Terpilih**.

Contoh: centang tiga perusahaan dan pilih view Ya/approval Tidak. Setelah disimpan, pengguna dapat mengakses ketiganya sesuai permission modulnya. Perusahaan yang tidak dicentang tetap memakai pengaturan sebelumnya. Pengaturan ini tidak otomatis memberikan akses pada perusahaan baru di masa depan.

Untuk mencabut akses, centang perusahaan yang ingin dicabut lalu pilih view Tidak/cabut dan approval Tidak. Menghilangkan centang saja bukan tindakan pencabutan. Untuk memberi scope approval hanya pada sebagian perusahaan, pilih perusahaan tersebut dan simpan pengaturannya secara terpisah.

Pengguna berpindah perusahaan melalui pemilih **Perusahaan** di header, memilih sumber yang sesuai, lalu **Terapkan Global**. Pilihan **Semua yang diizinkan** mengikuti akses yang diberikan, bukan seluruh perusahaan yang terdaftar. CompanyDB, environment, sumber dan permission tiap modul tetap diperiksa. Satu sesi browser berbagi konteks global antar tab; gunakan sesi berbeda untuk pekerjaan paralel pada sumber berbeda.

Jika perusahaan belum terlihat, pastikan perusahaan aktif. Daftar pengaturan menampilkan hingga100 perusahaan aktif dan100 pengguna aktif sesuai batas administrasi existing; kebutuhan13 perusahaan tercakup. Pendaftaran perusahaan dan konfigurasi SAP adalah langkah terpisah. Jika form tidak muncul, akun memerlukan hak pengelolaan Company Access.

Admin tidak bisa memperluas akses perusahaan dirinya sendiri; gunakan admin lain yang berwenang. Seluruh perusahaan terpilih disimpan dalam satu transaksi, dengan audit per perusahaan. Kegagalan salah satu perubahan membatalkan seluruh batch; periksa pesan sebelum mencoba lagi. Tidak ada perubahan dokumen bisnis SAP dari pengaturan ini.
