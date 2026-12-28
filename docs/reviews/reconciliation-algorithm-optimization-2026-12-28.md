# Optimasi algoritma rekonsiliasi — 28 Desember 2026

Status: **IMPLEMENTED**, diverifikasi dengan pengujian algoritma sintetis tanpa akses database, HTTP SAP, queue, atau menjalankan matching/analisis finansial aktif. Tindak lanjut dari [audit Big-O](big-o-main-modules-2026-12-28.md). Tidak ada perubahan UI, route, permission, konfigurasi lingkungan, schema, pasangan atau histori operasional.

## Cakupan dan acceptance criteria

Hilangkan pemindaian ulang JE OP dan aplikasi sumber AR/AP; kurangi pemindaian kompetitor grup Bank. Hasil nominal, urutan relasi/kandidat, ambigu/tidak ambigu, status review, kapasitas dan batas pencarian harus sama dengan implementasi sebelum perubahan. Tidak mengaktifkan kandidat spekulatif AR/AP atau matching otomatis pada saat membuka halaman.

Ownership perubahan: `ApAnalysis`, `ArAnalysis` (dependency/version identity), `ApSourceGraph`, `ArSourceGraph`, `BankGeneralGrouping`; helper baru `PaymentJournalIndex`, `SourceApplicationIndex`, `AnalysisCodeVersion`; pengujian dan dokumen di bawah. Tidak ada perubahan pada source milik pekerjaan Closing, Dashboard, atau optimasi query sebelumnya.

## Perubahan

1. **OP → JE AP.** `PaymentJournalIndex` dibangun satu kali per kalkulasi. Lookup OP mempertahankan seluruh JE duplikat dan urutan sumber; guard `count($journals) !== 1` tetap berlaku. Sebelumnya setiap OP memfilter seluruh JE. Kompleksitas lookup berubah dari O(P × J) menjadi O(J + P + R), dengan R total hasil bucket yang dikonsumsi. Ini bukan klaim bahwa seluruh analisis AP sudah O(J + P).
2. **Aplikasi → relasi AR/AP.** `SourceApplicationIndex` mengindeks aplikasi invoice secara lazy dalam satu pemanggilan graph. Jumlah nominal dihitung sekali per bucket yang diminta, dengan Decimal dan urutan aplikasi asli. Pencarian mempertahankan identitas string secara strict, batas prefix `ir:<id>:` dan relasi DP yang bukan aplikasi kas langsung. Amount tidak valid pada bucket yang diminta tetap gagal; bucket yang tidak digunakan tidak dihitung secara eager. Biaya pemindaian aplikasi berulang O(sum(e_i × a_i)) menjadi kira-kira O(A + E) untuk bentuk key aplikasi standar dan aplikasi yang dijumlahkan sekali; prefix IR dengan beberapa delimiter mempunyai faktor panjang key. Memori tambahan O(A + E), hanya sepanjang pemanggilan graph.
3. **Grouping Bank.** Kompetitor langsung diindeks menurut nominal bertanda dan tanggal ISO. Lookup tanggal memakai binary search dan memeriksa tanggal terdekat dengan fungsi toleransi existing. Sebelumnya setiap grup memindai seluruh Bank/GL lawannya. Setelah indeks O(N log N) pada kasus tanggal berbeda, biaya pencarian kompetitor per komponen O(log D), dengan D jumlah tanggal berbeda untuk nominal tersebut. Pemeriksaan kompetisi global lintas window tetap ada. Pool dihentikan setelah menemukan baris eligible ke-`max_pool + 1`: first-N dalam urutan ID serta flag pencarian terpotong tetap sama. Batas 24/4/20.000/500 dan algoritma subset tidak diubah. Pool sparse masih bisa O(B × G); assignment dan grouping kombinatorial tidak diklaim menjadi O(1).

## Identitas analisis lama

`SourceCodeFingerprint` tetap menormalisasi line ending dan memfingerprint seluruh dependency. Dua helper kalkulasi baru masuk dalam daftar dependency AR/AP yang relevan.

Perubahan performance yang menghasilkan output setara ini mempunyai pemetaan rilis **exact fingerprint baru → versi sebelum refactor**, di `AnalysisCodeVersion`. Metadata rilis sengaja berada di luar input fingerprint untuk menghindari circular hash. Hanya dua fingerprint lengkap yang tercatat yang boleh memakai versi lama; module lain atau perubahan byte dependency berikutnya otomatis memakai fingerprint baru dan memicu guard versi seperti biasa. Tidak ada flag runtime untuk menerima sembarang versi dan tidak ada perubahan payload/checksum/audit hasil yang tersimpan. Source versi sebelum perubahan dicatat di fixture `baseline.json`.

Dengan demikian refactor ini sendiri tidak mewajibkan analisis ulang hanya karena indeks internal berubah. Ini tidak memulihkan hasil yang sudah tidak valid karena snapshot, source version, permission, periode, atau perubahan aturan lain.

## Hasil verifikasi

Pengujian terarah: **94 tests, 762 assertions, lulus**, PHP 8.5.12. Mencakup suite grouping existing melalui bootstrap algoritma terisolasi, perbandingan implementasi sebelum/sesudah, nominal presisi penuh, sign/tanggal, repeated service instance, pool/search budget/proposal cap, duplikasi JE, relasi DP/CM/JE/IR, preview JE terpotong, strict key, CRLF/LF, identitas versi kompatibel dan penolakan source yang tidak dikenal. Regresi helper pembacaan, Closing, findings dan ekspor existing juga lulus. Tidak menjalankan suite Feature yang memakai database QA.

```powershell
& $phpExe vendor/bin/phpunit tests/Unit/AlgorithmOptimizationTest.php tests/Unit/OfflineBankGroupingTest.php tests/Unit/SourceCodeFingerprintTest.php tests/Unit/ColdReadOptimizationTest.php tests/Unit/MonthlyClosingTest.php tests/Unit/MonthlyClosingWorkpaperTest.php tests/Unit/OperationalFindingsTest.php tests/Unit/ManagementFindingsPageTest.php tests/Unit/BankGlTraceExportTest.php
& $phpExe tests/Benchmarks/reconciliation-algorithms.php
```

`$phpExe` adalah PHP kompatibel proyek. Fixture legacy di `tests/Fixtures/AlgorithmParity/` dibekukan khusus untuk membandingkan output; tidak dimuat aplikasi atau worker. `OfflineBankGroupingTest` menjalankan kasus grouping yang sama tanpa bootstrap Laravel/QA.

Median tiga iterasi, termasuk pembangunan indeks:

| Skenario sintetis | Sebelum | Sesudah | Output |
| --- | ---: | ---: | --- |
| 1.000 lookup OP / 10.000 JE | 938,670 ms | 1,301 ms | Hash hasil identik |
| 2.000 aplikasi / 2.000 lookup relasi | 311,793 ms | 8,500 ms | Hash hasil identik |
| 1 mutasi / 2.000 GL, pool terpotong | 1.150,538 ms | 36,662 ms | Hash hasil identik; tetap advisory |

Peak alokasi proses benchmark gabungan 18 MiB. [Pengukuran dan hash hasil](../evidence/algorithm-optimization/2026-12-28/benchmark.json). Data ini mengukur CPU algoritma pada fixture; bukan latency HTTP, cold snapshot, database produksi, atau jaminan waktu tiap halaman.

Pint terarah untuk helper dan test baru lulus. Pemeriksaan `pint --dirty --test` seluruh working tree mendeteksi format legacy/perubahan lain yang sudah ada; tidak dilakukan format massal terhadap file domain padat atau fixture legacy. Tidak ada perubahan frontend, sehingga build aset dan screenshot bukan bagian verifikasi algoritma ini.

## Batas yang masih ada

Autentikasi snapshot penuh tetap O(bytes), scan metadata/manifest dan histori, persistensi per dokumen, grouping/assignment worst-case, kalkulasi pendanaan DP berulang, serta penyiapan seluruh trace sebelum paginasi tetap mempunyai biaya seperti audit. Karena itu belum ada jaminan semua halaman cold start 100–200 ms. [Pengukuran SQL/halaman sebelumnya](query-latency-2026-12-28.md) tetap menjadi bukti terpisah; tidak diulang atau diklaim meningkat oleh benchmark ini.

Tidak ada migrasi, perubahan ERD/data dictionary, penghapusan histori, pengiriman ulang transaksi atau proses baru yang dijadwalkan. Perilaku manual run tetap berlaku. Deployment memakai prosedur existing untuk memuat kode worker terbaru; task ini tidak me-restart atau menyalakan worker finansial.

Rollback: kembalikan hanya perubahan tujuh service/helper terkait dan `AnalysisCodeVersion` dari delivery ini bersama perubahan dependency `code()` AR/AP; jangan reset seluruh working tree. Tidak ada rollback data. Salinan preimage lima file existing disimpan lokal di `%TEMP%/faros-algorithm-optimization-before` untuk sesi ini; fixture parity menyimpan implementasi graph/group sebelum refactor. Analisis baru memakai identitas semantik baseline yang sama selama rilis exact ini berlaku.
