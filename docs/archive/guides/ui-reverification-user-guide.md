> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Memeriksa hasil UI canonical

Tekan Ctrl+F5. Gunakan source global seperti biasa. Semua modul menggunakan canonical page yang sama; data, row count dan hak tindakan dapat berbeda sesuai source dan evidence.

Buka galeri docs/evidence/ui-reverification/2026-11-18/index.html. Pilih source, modul dan tab. Screenshot actual berasal dari sesi login audit pengguna pada web8871; isi tabel/isian privat disamarkan. QA A/B adalah sumber sintetis terisolasi. Lihat matrix lengkap di docs/reviews/UI_REVERIFICATION_RESULT.md.

Dashboard tetap memakai susunan Premium V3, termasuk grafik/progres/budget/closing/alert/activity. Filter & laporan rinci memakai canonical Management yang sama untuk fixture dan operasional; simpan/ekspor/snapshot lama tetap dilindungi service existing. Rekening Koran mempertahankan tabel parsing pada state kosong. AR/AP mempertahankan tabel payment/credit serta panel Aging/GL ketika belum ada data. Laporan Working Capital tetap memiliki empat KPI yang sama walaupun payload belum ada.

Pemeriksaan ini tidak menyinkronkan, mem-posting SAP, mengunggah berkas baru atau menyetujui transaksi. Jendela/profil audit terpisah telah ditutup dan dihapus; lanjutkan memakai browser utama Anda. SAP Production dan Staging belum tersedia untuk visual live. Checklist UAT fungsional tidak diubah oleh hasil UI ini.
