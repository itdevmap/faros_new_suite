> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Scope integrasi Gmail

Pekerjaan ini melanjutkan Gmail OAuth, Email Inbox, Dokumen Kartu Kredit, dan worker intake FAROS. Baseline memperlihatkan PKCE, state single-use, penyimpanan token terenkripsi, fetch berbatas tanggal, karantina bank, dan pemrosesan kartu. Riwayat Gmail incremental, pencatatan pesan dan status lampiran, serta recovery sinkronisasi masih belum lengkap. Audit stabilisasi membuktikan worker email dengan respons mock. Consent Google yang sebenarnya masih perlu akun, callback dan kredensial berizin.

Perubahan dimiliki oleh layanan, controller, worker, jadwal, model dan migration Gmail, komponen Inbox serta mailbox yang sudah ada, dan test suite Gmail. Jalur intake serta parser existing tetap menjadi otoritas validasi finansial. Penerimaan memerlukan checkpoint yang maju sesudah semua bukti tersimpan, pemrosesan ulang idempoten, isolasi perusahaan dan sumber, serta penanganan gagal yang tampil tanpa membocorkan token. Jalankan verifikasi pada schema QA. Deployment aktif memerlukan tahap terpisah.

Rollback dilakukan melalui perubahan kode pada scope ini dan penonaktifan scheduler. Pertahankan kolom dan tabel tambahan jika sudah menyimpan bukti. Entitas dokumen, rekening, dan audit yang ada tidak dihapus saat rollback.
