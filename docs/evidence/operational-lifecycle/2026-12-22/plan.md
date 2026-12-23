# Identitas aktif, versi bersama dan retensi rekonsiliasi

Otorisasi pengguna: implementasikan satu data operasional aktif, pemakaian ulang hasil yang tetap sesuai, kandidat terbaru dan riwayat referensi versi. Pertahankan pekerjaan lokal yang sudah ada. Ownership: storage publikasi SAP, indeks aktif, pembaca evidence, penyimpanan/reuse hasil Bank/AR/AP, maintenance retensi, migrasi dan tes terkait.

Invarian: company/source/environment/CompanyDB tidak boleh bercampur. Snapshot tetap immutable dan seluruh payload/order tetap dapat diautentikasi. Identitas SAP tetap per namespace/object/source_key; versi berubah hanya bila isi berubah. Snapshot berikutnya menyimpan referensi versi identik, bukan salinan record operasional. Ketidakhadiran pada ekstraksi parsial tidak dianggap penghapusan global. Tidak ada posting SAP atau approval baru oleh maintenance.

Matching boleh memakai ulang hasil hanya setelah aturan, kapasitas, bank evidence dan seluruh kandidat/relasi yang relevan terbukti setara. Perubahan input atau perluasan ruang kandidat memicu validasi ulang kelompok dependensinya. Keputusan manual, hold, rejection, final allocation dan audit tidak dihapus atau diubah diam-diam. Basis saldo dan aging AR/AP tetap mengikuti cut-off; kesamaan invoice tidak membenarkan penggunaan aging tanggal lama.

Retensi menyimpan satu payload per versi dan manifest referensi; kandidat aktif maksimal lima Bank dan nol AR/AP spekulatif. Kompaksi legacy harus lossless, transaksional, auditable dan melindungi semua referensi. Perubahan fisik tanpa bukti equivalence ditolak. Rollback setelah referensi baru tersimpan harus mempertahankan reader kompatibel dan data baru; gunakan perbaikan maju.

Acceptance: unduhan identik tidak menambah versi/payload dan tidak menduplikasi hasil aktif; satu dokumen berubah hanya menambah versinya; fragmen/gap, cancellation, kandidat baru, perubahan policy/kapasitas dan namespace negatif diuji. Verifikasi hanya pada QA terjaga; migrasi/backfill operasional dibatasi pada data asli berizin dengan fingerprint sebelum/sesudah.
