# Pencocokan otomatis PMI mulai skor 90

Buka Rekonsiliasi Bank, pilih perusahaan PMI dan sumber SAP PMI Production, lalu tab Matching. Periksa status **Matched** untuk hasil pencocokan dan status **Review/Approval** untuk kemajuan persetujuan. Keduanya mempunyai arti berbeda.

Jika beberapa kandidat memenuhi seluruh validasi, sistem memilih kandidat dengan skor tertinggi tunggal minimal 90/100. Kapasitas pasangan dicadangkan sehingga tidak dapat dipakai dua kali. Skor sama pada posisi tertinggi tetap memerlukan pilihan pengguna. Konflik partner, sumber/mata uang berbeda, bukti tidak lengkap, tanggal di luar batas, atau kapasitas habis tetap ditahan meskipun skor tinggi. Hold/Return/Reject pengguna tetap berlaku.

Hasil baru menjelaskan “Matched otomatis: skor tertinggi tunggal memenuhi ambang sumber (≥90)”. Gunakan **Terima Saran ke Draft**, kemudian alur Submit Review, Review Bukti, dan Approve FAROS sesuai izin. Aturan ini tidak memberikan persetujuan keuangan otomatis untuk pasangan yang dipilih dari beberapa kandidat. Otomatisasi exact unik yang sudah diotorisasi sebelumnya tetap mengikuti kebijakannya.

Muat ulang halaman setelah worker selesai. Jangan menyamakan skor 90 atau status Matched dengan rekonsiliasi sudah disetujui. Tidak ada posting dokumen ke SAP.

Konfigurasi lokal khusus sumber PMI: `FAROS_BANK_CONFIDENCE_MATCH_THRESHOLDS='{"3":90}'`. Administrator teknis harus memastikan ID3 benar-benar sumber PMI pada instalasi tersebut, lalu memuat ulang worker secara kooperatif. ID sumber instalasi lain tidak boleh diasumsikan sama. Sumber yang tidak tercantum memakai aturan sebelumnya. Menghapus entri hanya menghentikan seleksi berdasarkan skor untuk proses baru; bukti dan hasil historis tetap dipertahankan.
