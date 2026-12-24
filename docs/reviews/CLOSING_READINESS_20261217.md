# Closing readiness/loading repair — 17 December 2026

User screenshot: menu visible, Production/all four companies, October2026 Cash Flow stuck PREPARING with N/A. This supersedes the earlier menu-visibility investigation; no role grant change is authorized/needed in this repair. Preserve interrupted menu helper work and all concurrent Working Capital edits.

Read-only evidence: managed display supervisor+worker active, no Closing failed jobs, report job1130 (P&L November) reserved ~219sec, October P&L/trend/cash requests1131-1133 queued behind it. Earlier Cash Flow prepared event exists. Direct method is configured but cash assignment/account mapping remains empty. Missing prerequisites must be reported before scheduling heavy display scans.

Ownership before coding: new ClosingSelection metadata-only resolver; ClosingSource reuses same selection; ClosingDisplay early incomplete report after authorization; scoped Closing view/JS readiness labels; focused tests and evidence/manual/handover. Existing runtime/worker/queue implementation, finance algorithms, permissions, SAP reader/client, migrations and other modules remain outside scope.

Acceptance: identical source/version/company/environment/currency/period/profile checks before any payload read; blocked statement returns explicit per-company incompleteness immediately with no queue job/worker startup, no missing-to-zero and no old cache bypass; eligible report retains encrypted async queue and original complete publication verification. Trends retain partial source behavior unless no source eligible. Revoked/cross-company requests stay denied. Failed/missing-worker/timed-out polling must stop skeleton misleadingly labelled preparing. Actual screenshot context must expose source reasons quickly. No fabricated Cash Flow/P&L balances or official SAP reconciliation.

Impact: Closing three tabs/source selector/status/detail and direct display authorization/cache; focused related tests only. No full app sweep, no finance/sync/approval/SAP request/write or UAT change. Schema relationships unchanged,38 migrations retained.

Rollback: reverse only readiness-owned hunks/new resolver/test files/doc marked block from readiness preimages. Preserve prior sealed evidence, menu repair, queues/jobs/locks, snapshots and audit. Do not kill a busy worker, purge queues, reset DB or alter data to make figures appear. Cooperative idle worker reload only if required after own changes, with exact local runtime identity.
## Hasil delivery dan handover

Pemeriksaan aktual pada konteks gambar (actor4 yang memang berhak, Production/semua4SBU/Oktober2026) menghasilkan HTTP200 dan response tampilan READY/incomplete dalam2.499detik termasuk render/audit akses. Ini kesiapan response UI, bukan report keuangan yang sudah lengkap. Tidak ada Closing job baru, payload keuangan yang dibaca, atau SAP HTTP dari diagnostic. Nilai netCash tetap null; panel kebutuhan data terbuka, tanpa preparing/skeleton.

| SBU | Blocker aktual | Tindakan yang diperlukan |
|---|---|---|
| SMA, PMI | REPORT_CASH_FLOW_MAPPING_REQUIRED | Lengkapi daftar akun kas dan field/ID/tanda/group assignment per sumber. Metode langsung sudah dikonfirmasi, detail alokasi belum. |
| PTI | SOURCE_MISSING | Pengelola sumber menyiapkan koneksi Production aktif dan snapshot periode yang lengkap. Tidak dilakukan otomatis oleh repair. |
| MAP | REPORT_CURRENCY_UNPROVEN | Buktikan mata uang lokal company; jangan mengambil kesimpulan dari mata uang satu rekening bank. |

Root cause tampilan menunggu: pemeriksaan prasyarat ikut antre di belakang kalkulasi P&L yang berat. Pemeriksaan yang dapat diputuskan dari metadata sekarang dilakukan setelah otorisasi dan sebelum cache/dispatch. Statement dengan member belum siap langsung incomplete; trend dengan sebagian sumber eligible tetap async. Report eligible masih memakai reader/asli dan autentikasi publikasi penuh. Tidak ada hasil N/A yang diubah menjadi angka tebakan.

Runtime: ClosingSelection baru; ClosingSource, ClosingDisplay, resources/views/closing/index.blade.php dan public/js/closing.js berubah. Tests ClosingDisplayTest dan ClosingReportTest diperluas. Helpers closing-readiness-inspect.php, closing-readiness-browser.py, closing-readiness-audit.php baru. Guide CLOSING dan arsitektur CLOSING_REPORTS diperbarui. Daftar/hash/hunk/preimage lengkap pada manifest/owned.patch. Tidak menyentuh source/queue/worker/approval engine atau metadata SAP. Existing DisplayRuntime::ensure yang sudah ada sebelum repair dipertahankan.

Validasi:42 Closing tests/279assertions PASS;3regresi existing batas query source/cross-company/environment/revoked access dengan33assertions PASS; total45unik/312assertions. Satu kasus regresi mula-mula gagal pada setup SecurityCatalog akibat1205 lock timeout saat suite paralel berjalan; ID yang sama diulang tanpa perubahan sesudah proses lain selesai, lulus9assertions. Hanya hasil terakhir dihitung. Pint exact owned paths PASS.

Native Chrome26checks/3captures PASS. Dua capture actual metadata CLI Blade1440/390 dibuka langsung, memperlihatkan alasan per SBU dan N/A, tanpa overflow dan tanpa fetch/queue baru. Capture ketiga menguji polling timeout dengan status mock/timer dipercepat; FAILED/WORKER_REQUIRED juga menghentikan label preparing dan skeleton. Tidak ada login browser/user-session reuse atau klaim live SAP/report UAT. HTML actual disimpan privat dengan CSRF/source revision disunting, bukan di direktori evidence publik. Bukti: actual-readiness.json, phpunit.xml/txt, source-regression*.xml/txt, test-summary.json, browser.json/PNG, run-provenance.json di docs/evidence/closing/2026-12-17/readiness.

Migration impact: tidak ada perubahan skema;38migrasi existing Ran. ERD/data dictionary pada arsitektur menjelaskan resolver metadata baru tanpa tabel/relasi baru. Tidak ada grant role/company baru, finance mutation/approval, deployment, sync SAP, reset DB/cache, queue purge, busy worker kill atau status UAT/fase yang diubah. Worker display existing me-recycle child setelah setiap job menurut kode runtime; proses yang sedang bekerja dibiarkan selesai. Signed system engineering completion mengikat manifest, bukan login manusia atau approval keuangan.

Panduan pengguna: Ctrl+F5, buka Closing lalu baca Kebutuhan data per SBU. Lengkapi prasyarat sesuai guide; mempersempit SBU tidak mengganti mapping/currency yang belum ada pada SBU itu. Jangan menganggap indikator response READY sebagai rekonsiliasi SAP. Penelitian template/P&L group/assignment/report resmi tetap diperlukan sebelum penerimaan keuangan.

Rollback: reverse-check owned.patch dengan --unidiff-zero --ignore-whitespace; terapkan hanya hunk readiness/preimages milik repair. Pertahankan semua pekerjaan Working Capital dan menu-helper paralel, grant sekarang, jobs/snapshot/audit/data keuangan. Tidak ada populasi tabel/migrasi yang dibalik. Siap review untuk perbaikan perilaku loading; tidak membuka fase baru atau meminta approval finansial.
