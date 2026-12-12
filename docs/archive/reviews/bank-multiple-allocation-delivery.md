> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Multiple Allocation checklist — delivery 19 November 2026

Permintaan pengguna: pilih satu mutasi dan centang beberapa dokumen, sesuai gambar kedua. Implementasi dilakukan pada editor Matching operasional yang sudah ada. Tidak membuka fase/modul baru, mengubah schema, engine matching, arithmetic kas, atau workflow approval. Kebijakan otomatisasi global dan pengecualian referensi existing dipertahankan.

## Hasil sebelum / sesudah

| Sebelum | Sesudah |
| --- | --- |
| Mengetik kunci GL `123:0` dan nominal secara manual | Checklist dokumen dengan nomor, tipe, partner, nominal sumber dan alokasi yang dapat diedit |
| Menambah baris input kosong | Tambah Alokasi membuka pencarian/filter tipe/pagination dari snapshot sesuai scope |
| Total draft tanpa atribusi invoice yang mudah dibaca | Total dan sisa selisih langsung berubah; detail draft menyimpan atribusi dokumen |
| User harus memahami kunci jurnal | Server memetakan pilihan sah ke GL bank existing dan menggabungkan anak invoice yang mewakili kas sama |

Komposisi mengikuti referensi: kartu putih/mint, checkbox hijau, link dokumen, amount editor dengan ikon pena, × hapus, tombol Tambah Alokasi, total di kanan dan panel mint/kuning Sisa Selisih. Tambahan untuk keamanan/pemahaman: tipe/filter, alasan dokumen tidak tersedia, catatan sumber nominal dan panel detail. Di mobile tabel bergeser horizontal di dalam kartu. Screenshot desktop dan mobile telah diperiksa; screenshot menggunakan **Testing sintetis**, bukan transaksi SAP SMA live. Gunakan screenshot `*-viewport.png`; hasil clip komponen tanpa suffix tersebut memiliki offset crop CDP dan disimpan hanya sebagai diagnostik.

## File implementasi

- `faros-app/app/Services/Reconciliation/BankAllocationDocuments.php` — adapter baru untuk katalog, relasi, kapasitas dokumen dan resolve ke GL existing.
- `faros-app/app/Services/Reconciliation/BankWorkspaceProjection.php` — dokumen pada cache display terenkripsi, versi/binding kode baru.
- `faros-app/app/Services/Reconciliation/BankReconciliation.php` — input adapter; pemeriksaan kanonik original tetap berjalan.
- `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php` — validasi/otorisasi/revalidation dan payload signed dokumen.
- `faros-app/app/Http/Controllers/BankReconciliationController.php`, `faros-app/routes/web.php` — katalog scoped, filter/search/page dan audit aman.
- `faros-app/app/Support/OperationMessage.php` — pesan aman untuk dokumen/kapasitas/overlap.
- `faros-app/resources/views/workspace/pages/bank-workbench-allocation.blade.php` — editor checklist/picker/detail.
- `faros-app/resources/views/workspace/pages/bank.blade.php` — dokumen pilihan pada detail draft.
- `faros-app/public/js/bank-multiple-allocation.js`, `faros-app/public/css/bank-multiple-allocation.css` — nominal presisi BigInt, state, keyboard/dialog dan responsive.
- `faros-app/public/js/operations-v3.js` — mount dan kompatibilitas tombol kandidat existing.
- `faros-app/tests/Feature/BankMultipleAllocationTest.php`, `faros-app/tests/Unit/BankAllocationDocumentsTest.php` — positif dan negatif terarah.
- `faros-app/tests/Feature/BankWorkbenchAutomationTest.php` — assertion editor baru, target off-page dan capacity tetap diperiksa.
- `scripts/qa-bank-multiple-allocation.php`, `scripts/bank-multiple-allocation-browser.py` — fixture/browser QA terisolasi, retire identitas QA dan hentikan proses milik sendiri.

Manifest SHA-256 sebelum/sesudah, ZIP dan diff ada di [evidence](../../evidence/bank-multiple-allocation/2026-11-19). Dokumen tambahan: [rencana dan rollback](bank-multiple-allocation-plan.md), [manual](../guides/bank-multiple-allocation.md), [diagram/kamus payload](../architecture/bank-multiple-allocation.md), CURRENT_PHASE, DECISION_LOG dan HANDOVER_LOG.

## Pengujian dan audit

Scope dampak: Matching Bank, katalog snapshot SAP, bukti mutasi rekening koran, draft/review/approval serta keamanan sumber/permission/capacity. AR/AP diuji pada hubungan metadata dokumen yang langsung terkait; tidak menjalankan sweep modul lain.

- **72 test backend unik / 518 assertions lulus pada hasil terbaru per test**. Ini gabungan hasil run terarah, bukan klaim satu run 72 test. Run awal 70 test mempunyai empat kegagalan render Blade akibat directive berdempetan; sudah diperbaiki dan keempat test dijalankan ulang serta lulus. XML awal tetap disimpan. Run delta 12 test lulus; unit terakhir 2/25 dan feature terakhir 6/43 lulus.
- **21 pemeriksaan browser native lulus**, termasuk login normal, checkbox dua invoice, larangan payment induk bersamaan, angka presisi, nominal melebihi kapasitas, alokasi sebagian, loading/error/retry/empty, filter/pencarian aman, detail, empat ukuran layar, pengiriman draft dan double-click hanya satu POST. Nol unhandled JS exception. Pagination >15 baris tidak diuji lewat browser dataset ini.
- Browser QA menyimpan **satu draft Testing, dua atribusi dokumen, nol alokasi final**. Approval positif dan penolakan pemakaian ulang diuji melalui fixture backend terisolasi. Tidak melakukan approval pada data SMA aktual untuk screenshot.
- Seluruh lint PHP yang diubah/baru dan kedua template Blade terkompilasi lulus. Pengujian mobile awal menemukan overflow; containment tabel memperbaikinya dan empat ukuran layar diperiksa ulang.
- Audit chain local dan Testing valid; 28 migration masing-masing, tanpa migration baru. Tidak ada company/grant QA browser aktif yang tertinggal. Server/browser QA milik task dihentikan. Web existing 8871 `/login` HTTP200. Tidak mengganti port/proses lain atau memulai worker duplikat.
- Observasi akhir local: 259 mutasi, 3 case, 3 snapshot rekonsiliasi, 0 settlement AR/AP. Tidak tersedia baseline hitungan local awal khusus task ini; angka ini observasi akhir, bukan bukti delta finansial. Task tidak memanggil endpoint finansial sumber aktual.

Ringkasan mesin: [verification-summary.json](../../evidence/bank-multiple-allocation/2026-11-19/verification-summary.json). Bukti browser/screenshot: [galeri](../../evidence/bank-multiple-allocation/2026-11-19/index.html). Audit view katalog mencatat scope/count saja; audit create/submit/review/approve/refused menggunakan mekanisme signed existing. Canonical checklist UAT tidak diubah: fixture teknis bukan penerimaan bisnis.

## Batas dan kelanjutan

Dokumen tanpa hubungan bank GL yang terverifikasi ditampilkan unavailable; adapter tidak membuat payment, journal atau settlement SAP. Hubungan anak invoice bukan jaminan outstanding atau tanggal settlement historis AR/AP. Satu mutasi per editor, maksimal 100 dokumen per draft; berpindah mutasi menghapus pilihan yang belum disimpan. Tampilan fixture/legacy tetap memiliki jalur kompatibilitas existing; target utama perubahan ini workbench operasional.

Pengguna perlu Ctrl+F5, membuka Rekonsiliasi Bank → Matching, memilih sumber/rekening/cut-off/mutasi yang sesuai, kemudian memeriksa dokumen nyata yang tersedia dan melaporkan penerimaan bisnis. Tidak memerlukan worker baru untuk katalog ini. Worker rekonsiliasi yang sudah lama hidup perlu restart kooperatif sesuai panduan runtime bila akan mengeksekusi kode workflow terbaru; task tidak menghentikan worker SAP atau layanan lain. Tidak ada SAP business write atau deployment Production. Mohon tinjau hasil tampilan sebelum perluasan berikutnya.
