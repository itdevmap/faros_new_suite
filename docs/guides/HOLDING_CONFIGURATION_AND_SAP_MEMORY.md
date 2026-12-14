# Menetapkan perusahaan holding dan menjaga memori worker SAP

## Penetapan holding melalui aplikasi

1. Masuk dengan akun yang memiliki permission **admin.companies**.
2. Buka **Administrasi → Company Access → Penetapan Perusahaan Holding**.
3. Cari kode/nama perusahaan nyata. Jika belum terdaftar, daftarkan pada Company Registry di halaman yang sama.
4. Pada perusahaan yang benar, pilih **Holding**, lalu klik **Simpan penetapan**. Perusahaan peserta tetap **Perusahaan operasional**. Tidak ada perusahaan yang dipilih otomatis.
5. Buka **Working Capital → Funding Holding**. Pilih scope perusahaan dan rekening yang diperlukan; akses kedua perusahaan tetap wajib tersedia.

Untuk menghapus penetapan, pilih **Perusahaan operasional** dan simpan. Perubahan tercatat dalam Audit Trail sebagai `company.holding_changed`, dengan versi serta status sebelum/sesudah. Bila versi berubah saat halaman terbuka, muat ulang dan periksa keputusan Admin lain sebelum menyimpan ulang. Perusahaan tidak aktif harus diaktifkan terlebih dahulu; penetapannya tidak efektif selama tidak aktif. Aktivasi kembali mempertahankan pilihan sebelumnya.

Penetapan legal entity berlaku untuk perusahaan tersebut; rekening/sumber SAP tetap dipisahkan menurut company, source, Testing/Production, CompanyDB dan mata uang. Kontribusi surplus → holding dan distribusi holding → penerima tetap mempunyai draft, review dan approval masing-masing. Pengaturan holding tidak memberikan akses perusahaan, menyetujui budget, membuat saldo kas, atau menjalankan transfer bank/SAP.

Konfigurasi lama `FAROS_HOLDING_COMPANY_IDS` tetap menjadi nilai awal hanya bagi perusahaan yang belum pernah ditetapkan melalui form. Pilihan eksplisit di aplikasi, termasuk Perusahaan operasional, mengesampingkan nilai awal itu. Daftar lingkungan hanya menerima ID integer positif perusahaan aktif yang memang terdaftar. Tampilan aplikasi tidak lagi meminta pengguna mengedit `.env`.

Mengubah holding ketika ada rencana aktif dapat membuat draft/pengajuan/revisi berikutnya gagal validasi. Periksa dependensi funding dan rencanakan perubahannya terlebih dahulu. Snapshot approved dan bukti audit historis tetap dipertahankan; pengaturan ini tidak menulis ulang histori.

## Memori sinkronisasi SAP

Kelola worker melalui **SAP Sync → Worker**. Command terkelola `php artisan faros:sap:work` sekarang memeriksa batas memori sebelum mengambil job. Batas CLI di bawah 512 MiB atau tanpa batas (`-1`) dinormalisasi menjadi 512 MiB khusus proses itu. Batas eksplisit yang lebih besar tetap berlaku. Jika PHP menolak perubahan, worker berhenti sebelum mengambil antrean dan memberikan pesan startup yang jelas. Konfigurasi PHP global/web tidak diubah.

Saat membaca SAP, halaman koleksi yang melampaui budget decoding/respons diperkecil bertahap sampai satu record. Query dan cakupan sumber tetap sama. Respons maksimum, ketepatan desimal, spool terenkripsi dan publikasi snapshot atomik tetap diperiksa. Batas spool server tetap terpisah dari RAM: `FAROS_SAP_MAX_BUFFER_MIB` default 256 MiB, rentang 16–1024 MiB; instalasi lokal ini sudah memakai 512 MiB dari pemulihan PMI sebelumnya.

Jika satu record pun melampaui batas, atau spool melampaui kapasitas, proses tetap gagal secara terkendali tanpa snapshot parsial. Periksa kode kegagalan dan bukti ukuran sebelum menaikkan batas terkelola. Jangan menonaktifkan pemeriksaan memori atau menjalankan dua worker pada antrean yang sama untuk mengatasi kegagalan.

PMI periode 2025 sudah selesai pada run `4133e09b-2b60-4068-9f78-5e33793bb7d2` dengan 61.303 record. Penguatan startup ini tidak mengulang sinkronisasi tahunan tersebut. Detail bukti aktual: [pemulihan PMI](../reviews/PMI_SYNC_RECOVERY_20261212.md).
