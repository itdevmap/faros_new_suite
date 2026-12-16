# Dashboard: waktu muat dan nilai belum tersedia

14 Desember 2026. Pemeliharaan Dashboard 1; Dashboard 2 dianalisis menggunakan bukti operasional lokal, bukan sertifikasi business UAT atau live SAP baru.

Dashboard 1 memiliki halaman Monitoring Rekonsiliasi dan tab Kas & Laporan Keuangan. Buka menu seperti biasa. Perbaikan mengurangi pembacaan ulang data besar untuk menentukan versi tampilan, tanpa mengubah rumus saldo, approval, atau matching.

Dashboard 2 menampilkan saldo rekening koran pada cut-off yang dipilih. `Menyiapkan konsolidasi saldo` berarti worker belum menyediakan hasil untuk versi sumber tersebut. Snapshot/sumber/bukti atau kode yang berubah membuat hasil lama tidak dapat langsung dipakai. Halaman memantau otomatis; jika pemantauan berhenti, gunakan Coba lagi atau Muat ulang sekali. Berpindah sumber atau tanggal memerlukan hasil dengan scope baru.

Saldo bank dapat tampil sementara pemeriksaan GL masih berjalan. N/A pada GL berarti bukti pembanding belum siap/tersedia; bukan saldo nol. Saldo Sementara N/A dengan nol rekening sementara juga bukan error pada saldo terverifikasi. Status Perlu Review tidak sama dengan dokumen approved atau rekonsiliasi final.

Verifikasi aktual 14 Desember sekitar21.45WIB: FAROS Production semua sumber, empat perusahaan dalam hak akses, cut-off10Desember2026,13rekening IDR memiliki saldo rekening koran. MAP4rekening, PMI5, SMA4; PTI belum memiliki rekening aktif pada scope ini. Empat rekening MAP masih menunggu pembanding GL saat bukti direkam. Hasil dapat berubah setelah worker menyelesaikan bukti berikutnya. Nilai total negatif bersumber dari saldo PANIN MAP; lihat analisis sumber MAP yang sudah tersimpan, bukan alasan mengubahnya menjadi nol.

Untuk AR/AP di Dashboard 1, tanggal snapshot dapat berbeda dari periode monitoring bank. Pada global cut-off14Desember, snapshot/analisis beberapa sumber belum mencakup tanggal tersebut; kartu tetap Belum tersedia. Pilih sumber dan tanggal yang memiliki bukti lengkap atau siapkan analisis asli di modul terkait. Jangan menggabungkan saldo dari tanggal berbeda sebagai satu saldo terverifikasi.

Jika tidak ada kemajuan, administrator memeriksa status worker dan antrean di System. Pemulihan Bank Matching yang tersedia pada menu bank khusus worker pencocokan; ia bukan tombol untuk memaksa seluruh bukti dashboard menjadi valid. Jangan menghapus antrean, mengubah sumber, atau mengulang approval untuk mengatasi status persiapan.

Hasil teknik dan batas pengukuran: [review perbaikan](../reviews/DASHBOARD_LOAD_REPAIR_20261214.md).

Temuan lanjutan: pada pemeriksaan21.49 nilai sempat kembali PREPARING, lalu21.56 tampil lagi. Analisis Dashboard2 menemukan ketidakstabilan versi/cache tampilan; perbaikan khusus Dashboard2 belum diterapkan sesuai scope analisis pengguna. Data13rekening telah terbukti tersedia, tetapi kestabilan penayangan belum dinyatakan selesai. Bidang pembentuk versi yang berubah sesekali masih perlu diisolasi sebelum mempersempit kontrak cache.
