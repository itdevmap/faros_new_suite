> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Panduan tampilan Rekonsiliasi AR

Pembaruan verifikasi 19 November 2026: login alternatif yang kemudian diberikan pengguna berhasil membuka AR SMA Testing. Audit tampilan sumber aktual selesai; lihat `docs/reviews/AR_UI_ADMIN_VERIFICATION.md`. Catatan 403 di bawah adalah hasil akun sebelumnya, bukan status login alternatif. Tidak ada perubahan role/grant.

19 November 2026. Buka Rekonsiliasi AR lalu pilih **Dashboard AR**. Gunakan Ctrl+F5 sekali jika browser masih menampilkan CSS sebelumnya. Company dan sumber tetap mengikuti pilihan global dan hak akses. Tampilan mengikuti referensi `docs/ui-reference/faros_ar_reconciliation_dashboard.png`; nominal, customer, skor, periode dan status berasal dari sumber yang dipilih.

Pada desktop 1672 × 941, halaman menampilkan enam KPI, progres/aging, filter/tabel/detail, lalu empat panel bawah dalam satu viewport. Pilihan sembilan halaman AR berada pada menu **Dashboard AR** di kanan judul. Pilihan **Periode** pada header membuka cut-off dan mata uang yang sebenarnya. Informasi kelengkapan bukti serta analisis ulang tetap tersedia melalui disclosure di bawahnya. Analisis ulang merupakan tindakan tersendiri; membuka halaman tidak menjalankan sinkronisasi SAP.

Gunakan filter customer, status, aging, tanggal invoice/payment, mata uang dan nominal, lalu **Terapkan Filter**. SAP status, workflow dan pengurutan berada di **Filter lanjutan**. Pencarian tetap memakai POST dan token privat; nama customer tidak ditambahkan ke URL. Dashboard menampilkan delapan dokumen per halaman; halaman lain memakai 15 secara default. Ubah **Baris / halaman** lalu klik tombol terapkan di sampingnya. Pagination dan filter diproses server.

Klik nomor invoice atau indikator pilihan untuk membuka detail. Kolom **Payment Terkait** menampilkan DocEntry dari aplikasi sumber, ditandai `#`; klik untuk menelusuri alokasinya. Menu **⋯** membuka status serta identitas sumber. Status SAP, matching FAROS dan workflow FAROS disajikan terpisah. **SAP Status / Workflow FAROS / Bukti Sumber** pada panel detail menyediakan penjelasan lebih lengkap, identitas SAP, aplikasi dan basis statusnya. Status SAP saat ekstraksi tidak otomatis merupakan status Internal Reconciliation historis.

Kandidat teratas menjadi target tombol **Cocokkan** pada dashboard. Membuka rincian kandidat lain hanya membuka bukti; gunakan **Kandidat Lain** untuk memilih dan memproses kandidat lain dalam Matching Workspace. **Simpan & Review** membuat draft melalui layanan existing. **Tugaskan** membuka form alasan investigasi; konfirmasikan **Buka Exception** untuk membuat tugas FAROS. Tombol yang tidak memenuhi permission/evidence tetap nonaktif. Panel detail dapat digulir; tombol tindakan tetap berada di bagian bawah pada desktop.

Skor `/100` merupakan penjumlahan poin: customer 25, relasi aplikasi SAP 25, referensi invoice 20, nominal 20, tanggal 10. Buka **Rincian skor dan syarat** untuk nilai tiap komponen dan gates aktual. Ini bukan probabilitas atau approval. Pengecualian referensi bank yang sebelumnya disetujui hanya berlaku pada Bank, bukan otomatis pada AR.

Ringkasan aging memakai empat bucket overdue sesuai gambar. Belum jatuh tempo tetap dapat diakses melalui filter Aging Bucket/AR Aging. Saldo yang belum dapat dibuktikan tetap ditandai **Belum tersedia**; nilai yang diketahui diberi keterangan cakupan. Tidak ada penyalinan angka contoh dari gambar.

Login akun yang diberikan pengguna berhasil pada audit ini, tetapi membuka AR sumber SMA Testing menghasilkan **403**. Izin finansial harus tersedia melalui pengelolaan akses yang sah sebelum akun itu dapat membuka dashboard AR. Audit ini tidak menambah role/grant, mengganti password, atau memakai akun lain untuk melewati penolakan tersebut. Bukti tampilan operasional yang berhasil berasal dari fixture Testing terisolasi, bukan bukti UAT data SAP aktual. Kredensial tidak disimpan dalam kode/laporan.

Tidak ada migration, posting SAP, perubahan saldo, policy approval, Bank automation atau reference waiver pada perbaikan tampilan ini.
