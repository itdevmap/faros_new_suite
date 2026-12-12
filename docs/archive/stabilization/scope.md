> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Scope stabilisasi FAROS

Baseline adalah working tree Phase09 pada 10 Desember 2026, termasuk Master Data dan Dokumen Kartu Kredit. Audit fungsional 191 kemampuan menjadi referensi historis.

- Kepemilikan perubahan mencakup setup dan migrasi database lokal, perbaikan Dashboard, parser CSV, katalog invoice Working Capital, pengujian kasus terkait, dan bukti dalam `docs/stabilization/`. Ekspor PDF ditangguhkan sesuai arahan terbaru pengguna. Ekspor XLSX, cetak, dan pemrosesan dokumen masuk tetap diuji.
- Penerimaan memerlukan pengujian trigger dan akun CRUD di QA, cutoff valid tanpa bukti tetap unknown, tanggal CSV ambigu menghasilkan kode bisnis, dan Rencana AR/AP memberi petunjuk ketika rekening sah belum terhubung ke SAP. Tes harus mempertahankan otorisasi, versioning, dan bukti immutable.
- Gunakan schema dan akun QA khusus di loopback 3306. Perubahan grant aktif, pemindahan layanan, dan koneksi SAP/Gmail tetap memerlukan otorisasi tersendiri. Baseline UI dan bukti audit dipertahankan.
- Rollback hanya pada perubahan milik stabilisasi. Schema QA khusus dapat dipensiunkan terpisah. Tidak ada rollback migrasi atau penghapusan riwayat terhadap schema yang sudah dipakai aplikasi.
