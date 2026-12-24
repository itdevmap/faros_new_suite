# Budget Mingguan: audit dan perbaikan waktu buka

18 Desember 2026. Koreksi terfokus sesuai permintaan pengguna; bukan pembukaan fase baru. Scope sebelum coding: [scope.json](../../evidence/weekly-budget-latency/2026-12-18/scope.json). Tidak ada deployment production otomatis.

## Temuan dan perubahan

| Path | Reuse / perubahan aman |
|---|---|
| `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php` | Budget tetap memakai saldo statement tervalidasi, planning, KMK dan forecast existing. Hilangkan eager `WeeklyBankDetails::read` untuk setiap rekening hanya pada Budget Mingguan: data GL tersebut tidak ditampilkan di budget, drawer memakai link Bank-to-GL. Tab lainnya tetap memakai alur GL existing. Query transaksi dan kasus realisasi hanya saat tab Budget vs Actual memakainya. |
| `faros-app/app/Services/WorkingCapital/WeeklyBudgetDisplay.php` | Reuse cache terenkripsi per actor, pemeriksaan hak akses, metadata bukti, source revision dan worker existing. Generation SAP/AR/AP dibatasi perusahaan yang diizinkan dan environment; master perusahaan juga dibatasi ID yang diizinkan. Audit penyelesaian GL tidak lagi membatalkan Budget yang tidak menggunakannya. Panel baca drawer berbagi key; editor invoice tetap key terpisah. Default tanggal/minggu masuk key supaya tidak memakai hasil hari sebelumnya. |
| `faros-app/tests/Feature/WeeklySingleTabTest.php` | Tambah pengujian drawer/cache/editor, nol eager GL pada budget, generation lintas environment/perusahaan, dan invalidasi sumber sendiri. |
| `scripts/weekly-budget-latency-profile.php` | Diagnostik read-only terikat CLI/local/database loopback yang tepat; profiling SQL tanpa bindings/credentials, controller render, managed queue, fingerprint data finansial, reload kooperatif display dan audit engineering. Tidak menjalankan SAP sync. |
| `scripts/weekly-budget-latency-browser.py` | Chrome native, render Blade aktual yang sudah disanitasi; semua financial requests diblokir. Screenshot dan rincian saldo desktop/tablet/mobile. |

Tidak mengubah job financial, parser, matching, approval, permission policy, schema, database buffer, worker pool, TTL 15 menit, maupun nilai sumber. Tidak menghapus antrean/cache/bukti. File WarmWeeklyBudget, pending Blade dan JavaScript produk yang dicadangkan tidak perlu diubah. Perubahan Closing dan KMK sebelumnya dipertahankan.

## Hasil terukur

Pengukuran lokal actor yang berwenang, seluruh perusahaan dalam scope, Production/IDR, cut-off 10 Desember, minggu 14 Desember. Data aktual konfigurasi saat uji mencakup 13 rekening pada 3 perusahaan dengan rekening; satu perusahaan lain belum memiliki rekening IDR. Jumlah dinamis, bukan hardcode.

| Ukuran | Sebelum | Sesudah final |
|---|---:|---:|
| Persiapan data lengkap di PHP | 6.330 detik | 2.777 detik (56.1% lebih cepat) |
| Eager GL per budget | 13 rekening / 3.161 detik | 0 |
| SQL persiapan | 2764 ms | 1382 ms |
| Query total persiapan + 3 cache reads | 1191 | 950 |
| Peak memory profil data | 40 MiB | 32 MiB |
| Cache read (3 kali) | 0.502?0.541 detik | 0.312?0.325 detik |

Managed worker sesudah kode final: controller + pending render 0.727 detik; READY termasuk awal dan polling pengukuran 4.674 detik; controller + render cache 0.469?0.542 detik. Ini benchmark lokal PHP/controller/worker; tidak memasukkan transport HTTP atau waktu paint browser, bukan SLA.

Pengukuran awal sesudah optimasi mendapat READY 3,90 detik. Percobaan lain saat rangkaian pengujian database aktif mencapai 20,46 detik ([rekamannya](../../evidence/weekly-budget-latency/2026-12-18/queue-after-under-test-load.json)); antrean display merupakan sumber daya bersama, dan hasil tidak menjamin waktu konstan saat laptop sibuk. Setelah uji selesai, cold run final di atas kembali 4,67 detik. Worker sehat, tidak ada backlog display/failure saat health check. Tidak menaikkan RAM/pool tanpa pengukuran.

## Verifikasi dan bukti

- `WeeklySingleTabTest`: **12 PASS / 184 assertions**. Meliputi legacy bookmarks, tab AR/AP terpadu, scope 13 perusahaan/61 rekening fixture, filter, source stale/cross-environment, izin baca tanpa aksi, corrupt plan tetap nullable, encrypted worker roundtrip, account-version invalidation, drawer reuse/editor separation, unrelated generation isolation dan own-source invalidation.
- Tiga targeted `WeeklyWorkspaceTest`: **3 PASS / 41 assertions**: tab operasional, export/print actual memakai approved baseline, global-source revision/environment/read-only session guard. Tidak menjalankan sweep modul lain.
- Total: **15 PASS / 225 assertions**. [Navigation log](../../evidence/weekly-budget-latency/2026-12-18/navigation-tests.txt), [related flows](../../evidence/weekly-budget-latency/2026-12-18/related-flows-tests.txt).
- Chrome native: **18 PASS** pada 1672x941, 768x941, 390x941: tidak overflow, drawer dapat dibuka/ditutup, kas MAP tetap Rp125.265.587,31, KMK/saldo signed tetap terlihat, nol financial requests. Ini pemeriksaan teknis, bukan business UAT atau live SAP verification.
- [Screenshot budget desktop](../../evidence/weekly-budget-latency/2026-12-18/budget-1672-actual.png), [drawer desktop](../../evidence/weekly-budget-latency/2026-12-18/drawer-1672-actual.png), serta pasangan 768/390 dalam folder bukti. Screenshot ditinjau: Green Premium dan rincian KMK tetap; tidak ada redesign atau klaim pixel-perfect baru.
- Empat file PHP terkait lolos syntax lint; `owned.patch` lolos reverse `git apply --check` terhadap kode aktual. Dua kegagalan awal fixture unique constraint diperbaiki; negative test perusahaan di luar izin juga menemukan hash master terlalu luas, diperbaiki dan seluruh suite di atas lulus pada run final.
- Controller/worker benchmark membandingkan SHA-256 seluruh row lima tabel keuangan sebelum/sesudah: **identik** (`cash_workflows`, `cash_snapshots`, `bank_transactions`, `reconciliation_cases`, `approved_statement_snapshots`). Tidak menyimpan payload/PII di evidence JSON.

## Integritas, data dan panduan

Tidak ada migration. ERD/source of truth tetap: rekening -> bukti statement/cut-off; rekening/minggu -> weekly plan -> approval/frozen snapshot; display cache hanya turunan terenkripsi. [ERD existing](../../architecture/ERD_AND_DATA_DICTIONARY.md). Query/command authorization dan pemeriksaan bukti asli saat save/submit/approve tetap berjalan. Saldo KMK negatif tidak dihapus, cash dan pinjaman tetap terpisah. Tidak ada SAP create/update/delete atau transfer bank.

Buka Working Capital -> Budget Mingguan, pilih perusahaan/cut-off/minggu/currency lalu Terapkan. Scope baru dapat sebentar menampilkan persiapan; worker menyiapkan tanpa memblokir halaman. Kunjungan ulang/panel baca memakai hasil yang sama selama sumber/hak akses belum berubah. Editor dan perubahan sumber yang relevan tetap dihitung ulang. Tidak perlu sync penuh hanya untuk membuka budget.

Angka forecast yang belum tersedia karena belum ada rencana atau rekening perusahaan belum lengkap tetap ditandai missing/partial; optimasi tidak mengisinya dengan nol atau data ilustrasi. Tidak memperluas perbaikan ini ke masalah kelengkapan data atau modul Closing/AR/AP yang tidak terbukti bergantung pada perubahan ini.

## Audit dan rollback

Display worker dimuat ulang secara kooperatif setelah job selesai, tanpa kill/job deletion. Audit terautentikasi dalam `worker-reload.json`; persiapan tampilan tetap mencatat `cash.weekly_display_prepared`. Manifest dan audit engineering penutupan tersedia dalam folder evidence. Tidak mengesahkan rencana/approval keuangan atau melewati phase gate.

Rollback hanya hunk [owned.patch](../../evidence/weekly-budget-latency/2026-12-18/owned.patch), sesudah reverse-check dan pemeriksaan perubahan agen lain. Preimage tepat sebelum perbaikan ada dalam ZIP evidence. Jangan checkout/reset file secara keseluruhan: ada perubahan KMK/Closing/user sebelumnya. Cache key mencakup hash kode sehingga kode baru otomatis memakai hasil baru. Handover: perbaikan terfokus selesai; fase existing tetap.
