# Verifikasi optimasi request lengkap

Scope dan preimage tercatat di [scope.json](scope.json). Perubahan aplikasi, pengukuran dan deployment dijelaskan di [review](../../../reviews/full-request-performance-2026-12-24.md). Aplikasi/route yang diuji adalah FAROS, bukan Gatekeeper/Dummy.

| Pemeriksaan | Hasil aktual |
|---|---|
| Regresi lintas 21 file feature | **266 tests / 2.693 assertions PASS** pada MySQL QA terisolasi; subset terpilih setelah kegagalan sebelum perubahan dicatat, bukan klaim seluruh suite hijau |
| Pemeriksaan terakhir atas cache, event review, latest replay, EXPLAIN indeks, sesi dan workflow dokumen | **20 tests / 184 assertions PASS**; overlap dengan suite 266, tidak dijumlahkan sebagai tes unik tambahan |
| Uji negatif validasi Temuan dan persistensi sesi setelah pembatalan ekstensi unlock | **2 tests / 48 assertions PASS** |
| Kontrak readiness ringkasan native | **1 test / 19 assertions PASS**; readiness laporan lengkap null sampai dihitung melalui jalur laporan |
| PHP lint | **26 / 26 file PASS**; [daftar](php-lint.json) |
| Pint | **7 file baru PASS**; tidak memformat ulang service legacy |
| JavaScript | `node --check faros-app/public/js/premium.js` PASS |
| Blade | `php artisan view:cache` PASS |
| Route | Registrasi diperiksa dari `route:list --json`; tidak menambah endpoint bisnis |
| Migrasi | Indeks `(entity_id,action,sequence)` berhasil dibuat pada QA; EXPLAIN memakai indeks baru; hasil record identik dan bukti replay lama ditolak |
| Diff whitespace | `git diff --check` PASS |
| Build/static analysis | Tidak tersedia `package.json` atau konfigurasi PHPStan/Psalm pada aplikasi ini; tidak mengklaim npm build/static analysis dijalankan |

## Hasil HTTP dan Chrome

- [Baseline HTTP parsial](http-before.json), [putaran setelah perubahan](http-staged.json), [putaran final pertama](http-final.json), dan [verifikasi source terakhir](http-verified.json). Data berupa metadata status/durasi/ukuran saja; tidak menyimpan HTML atau payload finansial.
- [SAP, Otorisasi, Master Data dan Working Capital](http-other-modules.json), serta [subtab Dokumen Bank dan Bank/AR/AP lainnya](http-remaining-tabs.json). Ini pembukaan halaman GET; bukan eksekusi sync, upload, OCR, rematch, analisis atau persetujuan.
- [Chrome](browser.json): viewport 1366 × 768, screenshot privat telah diperiksa, tidak ada exception JavaScript atau overflow horizontal pada halaman yang diperiksa. GET yang tergantikan dibatalkan. Write transport tiruan tidak dibatalkan/dikirim ulang dan menahan navigasi berikutnya sampai selesai. Tidak mengirim POST bisnis aktual.
- Server lokal port 8001 memakai proses development yang satu antrean; bukan bukti throughput server produksi. Waktu browser dan HTTP berbeda. Beberapa akses pertama masih di atas satu detik. Kartu Bank Difference yang pending dibedakan dari ringkasan/page ready; tidak dianggap hasil lengkap.

Semua cache data tampilan berada di server dan terikat konteks/izin/versi. Respons aplikasi tetap privat `no-store`. Browser menyimpan aset statis melalui perilaku HTTP existing; tidak menambahkan cache data finansial di localStorage, IndexedDB atau service worker.

## Regresi existing yang belum diselesaikan

Run luas pertama: **283 tests / 2.915 assertions**, 15 failures, 3 errors, satu risky. Sesudah itu ditambahkan satu skenario contention portfolio sehingga cakupan unik source terbaru menjadi 284 kasus sebelum seleksi. Dua kegagalan yang berhubungan dengan pekerjaan ini diselesaikan: ekspektasi readiness laporan di ringkasan native dan hilangnya flash validasi akibat percobaan unlock sesi.

Enam belas kegagalan/error lainnya direproduksi dengan class preimage sebelum optimasi; [perbandingan per kasus](regression-comparison.json). Contohnya saldo portfolio pada rentang overlap/DP, label dan status AR/AP lama, kebijakan matching lama, serta tes yang mencoba menyisipkan baris setelah membership disegel. Tidak mengubah hasil keuangan, melonggarkan signature/guard atau mematikan tes existing. [Daftar metode yang dikecualikan dari regresi terpilih](known-baseline-exclusions.json) juga mengecualikan dua dataset rentang yang tadinya lulus karena memakai metode yang sama.

Preimage dijalankan melalui autoloader diagnostik pada QA; source web aktif tidak diganti. Delta tiga baris cache-only pada BankWorkspaceProjection direkonstruksi dengan mempertahankan perbaikan lock yang sudah ada. Source lain yang dikerjakan bersamaan dipertahankan, sehingga ini bukan perbandingan terhadap checkout bersih HEAD. XML/text kegagalan mentah disimpan privat; ringkasan sanitasi mempertahankan nama/status kasus tanpa dump HTML/CSRF fixture.

## Batas operasional

Tidak menerapkan migrasi pada database operasional, mengubah `.env`, mengganti hosting, mengulang pencarian/matching, membuat alokasi/approval, menghapus history, atau menulis dokumen SAP. Login dan konteks dilakukan hanya pada sesi diagnostik terpisah. MySQL sementara hanya untuk QA dan dihentikan sesudah pengujian; server FAROS port 8001 yang diminta pengguna tetap tersedia. Tidak ada commit/push/deploy hosting produksi oleh pekerjaan ini.

Penambahan indeks wajib ikut proses deployment berizin. Reader tetap kompatibel bila indeks belum ada, tetapi fallback dapat tetap memindai audit. Pengukuran lama `audit-index-parity.json` adalah diagnostik indeks **existing**: plan history tetap full scan dan plan AR tetap indeks action. Perbedaan waktunya merupakan efek cache dingin/hangat, bukan bukti percepatan indeks entity-first yang belum dipasang di database operasional.
