> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Checklist Rencana AR

Buka **Working Capital & Budget Mingguan → Rencana AR** pada sumber operasional yang sesuai. Pengajuan ini memilih invoice yang diproyeksikan ditagih dan dibayar pelanggan pada minggu berikutnya.

1. Pada **Filter perusahaan, rekening & periode**, pilih perusahaan dan rekening tujuan penerimaan, lalu **Terapkan**. Currency mengikuti rekening. Checklist memuat AR sumber rekening tersebut, terpisah dari bukti saldo bank cut-off.
2. Periksa minggu penerimaan yang ditampilkan. Sistem memakai Senin–Minggu minggu depan berdasarkan Asia/Jakarta. Contoh pada 22 November 2026: **23–29 November 2026**. Tanggal sumber AR dan waktu pengambilan ditampilkan supaya umur outstanding jelas.
3. Cari nomor invoice, kode pelanggan atau nama pelanggan yang terindeks. Pencarian menggunakan token sumber AR existing, bukan pencarian substring bebas. Daftar berisi 25 invoice per halaman; invoice lunas, dibatalkan dan outstanding tidak terbukti tidak dapat dipilih. Invoice lewat jatuh tempo maupun jatuh tempo setelah minggu depan boleh dipilih jika memang akan ditagih minggu depan.
4. Centang invoice yang diproyeksikan diterima. Checkbox kepala tabel hanya memilih halaman yang sedang terlihat. Pilihan dan total tetap dibawa saat mencari atau mengganti halaman pada checklist ini; maksimal 100 invoice per pengajuan. Daftar dapat digulir horizontal pada layar kecil, dengan header tetap terlihat. **Kosongkan pilihan** menghapus pilihan yang belum disubmit.
5. Nominal setiap pilihan adalah seluruh outstanding invoice pada snapshot. Jumlah invoice dan total nominal otomatis mengikuti pilihan. Tambahkan catatan bila perlu, lalu klik **Submit Rencana AR**. Tombol menunjukkan proses pemeriksaan. Server memeriksa ulang izin, rekening/sumber, analisis, nominal dan duplikasi; nominal dari browser tidak dipercaya.
6. Setelah sukses, lihat **Riwayat pengajuan Rencana AR**, status **Diajukan**, revisi, minggu, total dan rincian invoice. Submit berikutnya mengganti keseluruhan pilihan untuk rekening/minggu tersebut melalui revisi baru; riwayat sebelumnya tetap disimpan, bukan ditambahkan ke total versi baru. Checklist baru dibuka tanpa pilihan otomatis; gunakan rincian riwayat sebagai acuan jika membuat revisi.

Pengajuan yang masih aktif pada rekening atau minggu lain tidak boleh memakai invoice yang sama. Jika pengajuan dasar sudah berubah di tab/pengguna lain, muat ulang dan periksa revisi terbaru sebelum mengajukan. Jika sumber atau pilihan berubah, gunakan **Muat ulang daftar tanpa pilihan lama**, lalu pilih ulang. Data tidak disimpan di localStorage/sessionStorage; keluar dari alur checklist atau mengganti sumber dapat memerlukan pemilihan ulang.

Diperlukan hak `working_capital.view` dan `ar.view` untuk membaca, serta `working_capital.plan` dan `working_capital.submit` untuk mengajukan pada perusahaan terkait. Hak tombol saja tidak cukup; server menguji semuanya. Sumber global lama/preview tidak dapat mengirim pengajuan operasional.

Status **Diajukan** adalah proyeksi penagihan yang tersimpan. Nominal ini belum masuk ke Budget Mingguan/Forecast approved, belum menjadi kas diterima dan tidak melunasi invoice. Bagian **Invoice dalam Budget Approved** di bawah checklist tetap memakai alur budget/review existing. Pengajuan checklist bukan pengganti bukti historis AR approved. Tidak ada posting SAP atau pengiriman tagihan/pesan kepada pelanggan.

Batas saat ini: seluruh outstanding per invoice, satu rekening per pengajuan, satu minggu berikutnya, tanpa probabilitas/tanggal per invoice atau pembatalan seluruh pengajuan tersimpan. Koreksi pilihan dilakukan dengan revisi lengkap yang berisi minimal satu invoice. Integrasi otomatis proposal ke budget/approval merupakan pekerjaan terpisah, bukan hasil yang sudah disertifikasi di sini.

Verifikasi lokal 22 November 2026: sumber SMA Testing tersimpan memiliki 250 invoice eligible, total outstanding **Rp1.881.500.251,94**, cut-off sumber 18 November; belum ada pengajuan operasional nyata yang dibuat oleh agen. Ini bukan hasil sinkronisasi SAP live atau business UAT. Bukti teknis dan tangkapan layar sintetis tersedia dalam [delivery](../reviews/wc-ar-checklist-delivery-20261122.md).
