# Modul Rekonsiliasi AR/AP - Bank — 29 Desember 2026

Permintaan: modul terpisah yang membaca hubungan invoice ke pasangan mutasi Bank - JE/GL. Revisi terakhir memakai tanggal mutasi bank; invoice bulan mana pun tetap muncul dan identitas rujukan ditampilkan meskipun rincian invoice belum ada di database.

Implementasi: controller InvoiceBankWorkspaceController; pembaca InvoiceBankWorkspace, InvoiceBankExistingPairs dan InvoiceBankRelationGraph; Blade, CSS serta modul JavaScript baru. Ekstensi terbatas pada registry/navigasi, dispatch WorkspaceController, penjagaan sumber, budget tampilan, periode header dan pemuatan aset. Workspace AR/AP dan mesin matching/analisis lama tidak diubah. Perubahan Dashboard yang sudah ada tetap dipertahankan terpisah.

Keamanan/kebenaran: permission bank dan AR/AP wajib bertemu pada BU yang sama; sumber serta namespace tetap dibatasi. Bukti publikasi asli, current matching state dan alokasi diperiksa tanpa menjalankan matching. Nominal/customer saja bukan bukti relasi. DocEntry, DocNum dan referensi bebas tidak dicampur. Tidak ada total pembayaran semu untuk satu payment yang melayani beberapa invoice. Bukti yang belum lengkap ditandai, bukan dianggap tidak punya pasangan.

Hasil aktual:

- Suite terpilih: **126 tes / 456 assertion** lulus; 25 tes untuk modul baru mencakup old invoice, AR/AP, DP, referensi JE, detail hilang, pembatalan, reversal, currency, kapasitas, sumber berubah, izin lintas BU dan isolasi periode.
- Chrome terisolasi: 1366/1024/375 px, satu GET pemuatan, modal tanpa GET tambahan, menu lama tetap ada, tanpa horizontal overflow atau exception JavaScript; retry 503 dan respons sumber lama diuji.
- Blade native dari transaksi READ ONLY aktif: HTTP 200, **0 DML**, queue fake dan HTTP eksternal diblokir. Bukan pengujian workflow finansial atau QA DB.
- Kerangka hangat 94 ms; data beserta bukti 8,7–13,7 detik. Belum memenuhi target satu detik untuk seluruh data. UI tidak menahan navigasi saat data dimuat.
- Pint file baru, lint PHP, syntax JavaScript ES module dan `git diff --check` lulus. Tidak ada schema, dependency, konfigurasi lingkungan atau API baru.

Bukti browser/angka tersanitasi berada di `docs/evidence/invoice-bank/2026-12-29/`. Screenshot serta HTML finansial hanya di TEMP privat lokal. Batasan: relasi yang tidak tersedia pada bukti tidak ditebak; referensi JE manual/IR tanpa jalur aplikasi yang terbukti tetap perlu diperiksa. Perubahan source hanya lokal, tanpa commit/push/deploy. Panduan dan rollback ada pada [modul](../modules/invoice-bank-reconciliation.md).
