# Budget Mingguan: Terapkan Global menyiapkan ulang sumber yang sama

18 Desember 2026, koreksi terfokus lanjutan permintaan pengguna. Tidak membuka fase baru atau deployment production. Scope, ownership, acceptance dan rollback dicatat sebelum coding di `docs/evidence/weekly-global-apply/2026-12-18/scope.json`; exact preimages ZIP tersedia di folder yang sama.

## Penyebab dan perbaikan

Optimasi sebelumnya mempercepat perhitungan, tetapi belum menguji klik Terapkan Global. `GlobalSourceController::update` secara benar menerbitkan revisi baru pada setiap pemilihan sumber. Seluruh konteks, termasuk revisi tersebut, sebelumnya masuk key `WeeklyBudgetDisplay`, sehingga sumber yang sama selalu dianggap data baru. Redirect juga menghilangkan parameter default eksplisit; `company=all`, currency IDR dan jenis invoice AR yang sebelumnya tertulis menghasilkan key berbeda dari default implisit.

Perubahan produk hanya `faros-app/app/Services/WorkingCapital/WeeklyBudgetDisplay.php`. Khusus Budget Mingguan, data key sekarang menggunakan konteks efektif tanpa nonce `revision`, dan mengkanonisasi default tab/company/currency/invoice_module. Actor, company, source, source version, environment, rights, dates, currency, rekening, invoice filters, bukti, financial metadata, kode dan konfigurasi tetap termasuk key. TTL tetap 15 menit. Perubahan sumber nyata, data keuangan, hak akses, dan editor tetap diperiksa seperti sebelumnya.

Revisi sumber tetap diterbitkan dan diwajibkan oleh middleware untuk mutasi. Partial `workspace.pages.v2.source-fields` merender revisi dari request saat ini setelah cache data dibaca. Tidak menyimpan HTML/form token di cache, tidak mengubah source controller, middleware, session locking, polling JavaScript, source policy atau approval. Tidak berbagi cache antar actor. Loan/Installments dan tab lain mempertahankan aturan konteks sebelumnya.

## Bukti pengujian

- `WeeklySingleTabTest`: **14 PASS / 212 assertions**. Dua tambahan menguji POST sumber yang sama, revisi berubah, data READY tanpa job baru, token terbaru dirender dan token lama ditolak 409, pergantian environment menyiapkan scope berbeda, serta redirect dan default eksplisit berbagi data. Dua belas pengujian sebelumnya tetap lulus, termasuk own-source/account-version invalidation, lintas sumber/izin, drawer/editor, 13 perusahaan/61 rekening fixture, dan saldo missing/corrupt.
- Targeted `WeeklyWorkspaceTest::test_new_weekly_endpoints_keep_global_source_revision_environment_and_read_only_session_guards`: **1 PASS / 10 assertions**.
- Total **15 PASS / 222 assertions**. Log `navigation-tests.txt` dan `revision-guards.txt` dalam folder evidence. Database fixture terisolasi; tidak mengklaim business UAT atau live SAP PASS.
- Chrome native **12 PASS** pada 1672x941 dan 390x941: halaman siap tanpa spinner, enam KPI, tidak overflow, current token disanitasi, drawer saldo berfungsi, nol financial requests. Screenshot aktual `global-applied-1672-actual.png` dan `global-applied-390-actual.png` ditinjau. Ini render Blade aktual tersanitasi setelah pergantian revisi, bukan pengukuran transport browser atau klaim pixel-perfect baru. Tema Green Premium tetap.
- Tiga syntax lint PHP dan owned patch reverse-check PASS. Hanya hunks service/test yang dimiliki perubahan ini; pekerjaan Closing/KMK dan optimasi sebelumnya dipertahankan.

## Pengukuran aktual dan batasnya

Runtime read-only memakai actor berizin, semua perusahaan FAROS Production, cut-off default 18 Desember / minggu 21 Desember, sama dengan redirect screenshot pengguna. Cold controller+pending render **0,793 detik**, READY **5,826 detik**, satu persiapan. Tiga konteks baru dengan revisi berbeda kemudian semuanya **READY**, controller+render **0,679?0,699 detik**, **nol persiapan tambahan**. Seluruh form memakai revisi terbaru dan tidak mengandung revisi lama. Rekaman `runtime.json`.

Pengukuran ini mencakup PHP controller/render dan antrean managed aktual; tidak memasukkan transport HTTP atau browser paint, bukan SLA. HTTP POST/redirect/middleware dilakukan pada feature test; runtime membuat konteks melalui selector yang sama dan mereproduksi GET tujuan, tanpa impersonasi session browser atau financial POST. Cold source/period baru, TTL habis atau perubahan bukti yang relevan tetap perlu persiapan; antrean bersama/laptop sibuk memengaruhi waktunya. Ini tidak disamarkan menjadi angka nol atau data lama.

SHA-256 semua row lima tabel finansial sebelum/sesudah identik: cash_workflows, cash_snapshots, bank_transactions, reconciliation_cases, approved_statement_snapshots. Tidak ada SAP write-back, transfer bank, sync penuh, financial approval, penghapusan cache/job atau kenaikan RAM/pool. Cut-off 18 Desember belum memiliki bukti saldo untuk 13 rekening pada saat pengukuran; halaman READY tetap menampilkan missing secara jujur. Optimasi tidak mengganti cut-off dengan tanggal bukti lain atau mengklaim saldo verified.

## Reuse, relasi, panduan dan rollback

Reuse encrypted prepared data, worker existing, scope/source guards dan token form dinamis. Tidak ada migration/tabel/relasi atau data dictionary baru. Relasi tetap User -> company grants -> bank/source/evidence -> plan/snapshot -> derived actor-scoped cache; nonce form current-request berada di luar data key. ERD existing: `docs/architecture/ERD_AND_DATA_DICTIONARY.md`.

Muat ulang halaman, lalu terapkan kembali sumber/perusahaan yang sama: data siap dalam cache dapat langsung digunakan. Tidak perlu sync ulang untuk mengganti konteks tampilan. Jika sumber/periode benar-benar berubah, tunggu persiapan satu kali; sesudah itu penerapan ulang menggunakan data yang sama selama bukti dan izin tetap berlaku.

File lainnya: tambahan dua test dalam `faros-app/tests/Feature/WeeklySingleTabTest.php`, diagnostik `scripts/weekly-global-apply-runtime.php`, Chrome read-only `scripts/weekly-global-apply-browser.py`, laporan ini dan append-only handover. Audit engineering terautentikasi / manifest berada dalam folder evidence; event persiapan existing tetap dicatat. Tidak ada fase/UAT yang dinaikkan.

Rollback hanya `owned.patch` setelah reverse-check dengan preimages, pertahankan kerja pengguna/agen lain. Jangan reset seluruh file. Key mencakup hash kode sehingga penggantian kode menginvalidasi turunan secara aman; bukti/financial source tidak berubah.
