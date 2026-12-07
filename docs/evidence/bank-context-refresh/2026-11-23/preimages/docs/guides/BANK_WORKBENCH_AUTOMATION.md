# Panduan Rekonsiliasi Bank: daftar, detail dan proses otomatis

Perubahan 19 November 2026. Buka **Rekonsiliasi Bank → Matching**. Pilih sumber, perusahaan, rekening, snapshot SAP dan cut-off yang benar. Tekan **Ctrl+F5** sekali jika browser masih menampilkan halaman tiga kolom lama.

Daftar di kiri menampilkan tanggal, deskripsi, nominal dan status. Klik transaksi untuk membuka detail di kanan. Gunakan pencarian, filter status dan pilihan 15/25/50 baris; filter lanjutan memuat periode/rekening/snapshot. Tombol panah detail berpindah di antara transaksi pada halaman aktif. Layar kecil menempatkan detail di bawah daftar.

| Status | Arti dan tindakan |
|---|---|
| Matched | Pasangan memenuhi aturan matching. Label **Disetujui otomatis** hanya muncul setelah workflow FAROS benar-benar approved dan bukti otomatisnya terautentikasi. Matched provisional belum berarti approval selesai. |
| Unmatched | Belum ada kandidat yang dapat diandalkan, atau matching belum dijalankan. Periksa sumber dan bukti. |
| Perlu Review / Need Review | Referensi/bukti tidak cukup, kandidat ambigu, konteks berubah atau syarat lain gagal. Sistem tidak memaksakan approval. |
| Sebagian | Alokasi belum menutup seluruh nominal transaksi. |
| Ditahan | Ada hold aktif; proses otomatis tidak boleh melanjutkan. |

Detail menampilkan rekomendasi kandidat SAP beserta skor dan alasan. Klik **Rincian skor …/100** untuk melihat bobot dan poin masing-masing komponen. Contoh60 pada bukti pengguna adalah30 nominal +0 referensi +20 hubungan dokumen +10 tanggal +0 mitra bisnis. Bobot mengikuti run tersimpan, bukan aturan terbaru yang dapat berbeda. Penjelasan rumus, tabel tanggal, maksimum efektif90 pada bobot default dan seluruh syarat wajib tersedia pada [panduan skor](BANK_RECOMMENDATION_SCORE.md). Skor adalah ukuran aturan kecocokan, **bukan probabilitas atau persetujuan**. Lihat kandidat lainnya melalui tautan yang tersedia. Bagian Bukti & Referensi menyediakan dokumen bank asli dan identitas snapshot/cut-off. Invoice pendukung tidak dihitung kembali sebagai alokasi pembayaran. Sistem tidak membuat bukti email/PDF yang belum tersedia.

Sesuai instruksi pengguna, direktif otomatis berlaku **untuk seluruh perusahaan dan sumber tanpa batas nominal per transaksi**. Cakupan ini tidak memberikan hak akses baru: pelaksana harus tetap berwenang pada perusahaan bersangkutan dan memiliki kewenangan setiap tahap workflow. Runtime yang sudah tersedia saat pengiriman adalah lokal dengan sumber SAP Testing; aturan independensi Production tidak diubah.

Setelah statement disetujui atau snapshot SAP diterbitkan, worker dapat mengantrekan pemeriksaan tanpa membuka halaman. Halaman juga memicu permintaan POST yang idempoten untuk konteks yang dipilih. Pencocokan dan approval berjalan di latar belakang; indikator menampilkan progres. Tidak perlu menekan Gunakan, Simpan Draft, Submit Review, Review dan Approve untuk pasangan exact unik yang memenuhi **semua** syarat.

Approval otomatis tetap memeriksa bukti asli, namespace sumber/perusahaan/environment/CompanyDB dan versinya, rekening/mapping/currency, referensi kuat, nominal exact, tanggal/cut-off, keunikan kandidat, kapasitas/sisa alokasi, reservasi, hold, keputusan manusia, policy approval dan hak akses terbaru. Kasus dikembalikan/ditolak tidak dilanjutkan otomatis. Bukti kurang atau nominal/tanggal yang sekadar mirip tetap Perlu Review. Tidak ada posting dokumen bisnis SAP.

Jika proses tertahan, periksa bukti, sumber, izin dan hold sebelum memakai **Coba lagi**. Jika sumber berubah, muat ulang konteks. Gangguan jaringan tidak menghapus data sebelumnya. Worker sedang mengerjakan konteks lain pada rekening sama akan ditunggu; permintaan konteks saat ini dilanjutkan sesudahnya.

Untuk transaksi yang membutuhkan penilaian, rekomendasi yang diizinkan dapat mengisi formulir alokasi FAROS. Periksa nominal, sisa selisih, bukti dan alasan sebelum menyimpan atau mengajukan review. Transaksi approved menampilkan alokasi sistem yang tidak dapat diedit melalui formulir draft. Riwayat persetujuan FAROS tetap dapat diperiksa pada halaman yang sama. Tidak perlu mengunggah ulang CSV existing.

Operasional: perubahan sumber/company berlaku untuk seluruh tab dalam sesi browser yang sama. Gunakan sesi berbeda untuk pekerjaan paralel dengan sumber berbeda. Gmail masih menunggu konfigurasi sesuai keputusan pengguna; tidak dijadikan bukti yang seolah tersedia.

Rollback oleh pengelola: nonaktifkan direktif melalui `BankMatchingAutomation::configure(actor, false)` dengan hak admin yang sah, lalu bila perlu matikan `FAROS_BANK_WORKBENCH` untuk UI sebelumnya. Jangan menghapus approval, snapshot, alokasi, reservasi atau audit yang sudah sah. Pembatalan transaksi keuangan memerlukan workflow bisnis tersendiri.
