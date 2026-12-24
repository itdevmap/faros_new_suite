# Tren COA Closing

Buka Closing -> Tren COA. Pilih SBU dan mata uang sumber, tentukan bulan awal/akhir (maksimal 24 bulan), lalu pilih maksimal 20 COA. Klik Terapkan. Kode dan nama akun yang diterapkan tercantum pada "COA ditampilkan" di atas grafik; chip di filter memperlihatkan pilihan berikutnya. Klik x pada chip untuk menghapus pilihan, kemudian Terapkan.

Grafik menampilkan seri terpisah untuk setiap COA. Mode Per SBU memisahkan perusahaan; Konsolidasi hanya menjumlahkan anggota dengan mapping sah dan nilai lengkap. Akun yang hanya ada pada satu sumber tetap memiliki identitas sumbernya sendiri. Klik angka tabel atau titik grafik untuk memakai drill-down yang sudah tersedia dan tetap dibatasi hak akses.

Nama dan kode yang tampil di atas grafik mengikuti filter yang sudah diterapkan. Mengubah checkbox belum mengubah angka sampai Terapkan. Saat bukti baru sedang disiapkan, pilihan tetap tersimpan; bila katalog belum tersedia, identitas pilihan ditampilkan dengan keterangan metadata belum tersedia, tanpa mengarang nama atau nominal.

Hasil teknis 23 Desember 2026: pada data aktual tersimpan Juni-November 2026, SMA/PMI/MAP masuk tab 1,734-3,964 detik dan memilih/mengganti COA 1,509-3,070 detik setelah laporan siap. Ini pengukuran browser lokal sampai grafik/tabel tampil. Publikasi sumber baru, periode lain yang belum disiapkan, cache kedaluwarsa, atau perubahan hak/mapping tetap memerlukan verifikasi; waktu persiapan pertama belum dijamin di bawah 5 detik. Jangan menganggap respons menyiapkan sebagai hasil selesai.

Mutasi periode memakai basis/sign COA terverifikasi. Saldo akhir memerlukan basis dan sejarah lengkap; metadata yang belum membuktikannya tetap N/A. Banyak akun neraca pada sumber saat ini belum memiliki basis/sign laporan yang terverifikasi; perbaikan kecepatan ini tidak mengasumsikannya. PTI masih menunggu sumber SAP sesuai penundaan pengguna. Tidak ada perubahan tema, posting atau konfigurasi SAP, kurs konversi maupun eliminasi intercompany.

Bila aset browser masih lama, gunakan Ctrl+F5 sekali. Bukti dan batas pengujian: [review teknis](../reviews/CLOSING_TREND_FAST_20261223.md).


23December follow-up: parent accounts now aggregate authenticated child identities including legacy codes. Missing report basis is explicitly shown as raw Saldo GL (debit - kredit), Finance UNMAPPED; history remains mandatory. Missing/mismatched SBU no longer hide verified individual curves; incomplete totals remain N/A. See CLOSING_TREN_COA_GRAFIK.md and ../reviews/CLOSING_TREND_CHART_20261223.md.
