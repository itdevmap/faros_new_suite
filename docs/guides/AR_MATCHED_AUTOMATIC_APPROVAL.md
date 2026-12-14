# AR Matched: simpan, review dan approval otomatis

Invoice AR berstatus **Matched** dengan bukti sumber lengkap sekarang dapat disimpan, disubmit, direview, dan disetujui otomatis oleh worker. User tidak perlu menekan tombol Simpan & Review lalu melakukan approval satu per satu. Analisis AR yang selesai berikutnya meneruskan proses ini otomatis selama kebijakannya aktif dan akun pelaksana masih memiliki kewenangan.

Buka **Rekonsiliasi AR**, pilih perusahaan/sumber dan cut-off yang sesuai. Panel mint **AR Matched · Simpan, review & approval otomatis** menunjukkan sumber, environment dan kemajuan kelompok. Worker memproses bertahap agar halaman tetap bisa digunakan. Muat ulang untuk melihat kemajuan; jangan mengulang penyimpanan ketika proses masih berjalan.

Setelah disetujui, workflow invoice menjadi **FINALIZED**. Detail menampilkan **Approved FAROS · Lihat bukti**, yang membuka kasus pada tab **Approval** beserta riwayatnya. Status Matched, status SAP, saldo saat ekstraksi dan approval FAROS tetap memiliki arti masing-masing. Persetujuan FAROS tidak membuat transaksi SAP dan tidak mengubah nilai outstanding dari sumber.

Item tetap ditahan bila ada Hold/menunggu koreksi, keputusan manual, alokasi yang sedang dipakai, sumber berubah, bukti belum lengkap, pembatalan, selisih, izin dicabut, atau ketentuan peran approval tidak terpenuhi. Periksa **Exception & Review** dan **Approval** untuk tindak lanjut. **Selesai** pada panel berarti seluruh kelompok sudah diperiksa; tidak berarti item tertahan dipaksa Approved. Invoice partial, belum matched atau dibatalkan tidak disetujui oleh aturan ini.

Pembayaran masuk, credit memo dan IR yang sudah dibuktikan sumber dapat mendukung review. Sistem tidak mengurangi saldo atau menghitung kas yang sama lagi. Approval atas invoice pilihan juga tidak menyatakan seluruh GL/customer/perusahaan sudah direkonsiliasi.

Administrator teknis mengaktifkan/menghentikan kebijakan melalui layanan `ArMatchedApproval.configure` menggunakan akun berizin admin.roles. Akun pelaksana tetap harus memiliki seluruh izin tahap AR serta hak approval perusahaan; kebijakan peran/nominal yang dipublikasikan tetap berlaku. Tidak ada penambahan akun atau hak akses otomatis. Switch `FAROS_AR_AUTOMATIC_APPROVAL` dan worker rekonsiliasi juga harus aktif. Setelah perubahan kode/konfigurasi, muat ulang worker secara kooperatif setelah pekerjaan aktif selesai.

Untuk menghentikan pekerjaan baru, nonaktifkan hanya directive AR dan switch tersebut. Riwayat yang sudah disetujui tetap sah dan tersimpan. Jangan menghapus kasus, snapshot, audit atau source untuk melakukan rollback. Seluruh proses ini berada di FAROS; koneksi bisnis SAP tetap read-only.
