# 09 — Implementation, ownership and rollback

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

User approval ‘jalankan semua phase’ authorized sequential B/C within existing business phase. B1–B5 are implemented and C verification completed locally. Added index was selected from measured EXPLAIN/scan evidence after rejecting slower aggregation; only loopback local/Testing applied. One new additive migration; no table/column/FK change, no runtime grant change.

Runtime ownership is recorded by fresh preimages and owned.patch/owned-files.json; planned files whose bytes did not change are excluded. Parallel Controller/WorkspaceSummary/company movement changes retained. No reset/checkout of dirty tree, queue/cache cleanup, approval mutation or real SAP call. User manual, ERD/data dictionary, screenshots, audit coverage, benchmark/test evidence and final handover provided. Deployment checklist remains open for target server.

Rollback: review current hashes and merge contextual owned hunks from evidence, preserve intervening work; stop/reload managed processes only when idle and exact identity verified; Testing index down/up tested, drop only new index when safe. Do not delete old migration records, source rows, audits, failed-job history or financial decisions.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Tanggal: 12 Desember 2026 (Asia/Jakarta). Status: investigasi berjalan; Phase B/C belum dimulai. Otorisasi: lampiran pengguna `CODEX — FAROS V2 PERFORMANCE & TIMEOUT REPAIR`, terutama final instruction untuk mulai Phase A dan melaporkan rencana spesifik sebelum perubahan.

## Scope, ownership, acceptance, rollback — sebelum perubahan

- Menu utama: Bank > Bank-to-GL. Dependensi langsung: summary/header, company balance overview, shared display projection/Matching, worker rekonsiliasi, SAP Sync/Worker, middleware sesi/sumber, polling browser. AR/AP/Working Capital/OCR/Snapshot diaudit sebagai dependensi, bukan diubah.
- Ownership Phase A: 12 Markdown yang diminta pada folder ini, evidence baru `docs/evidence/faros-v2-performance/2026-12-12/`, helper read-only baru `scripts/faros-performance-audit.php`, dan append spesifik ke handover/decision log. Pertahankan seluruh dirty changes existing. Helper sebelumnya `bank-gl-slow-request.php` dibaca/dipakai tanpa mengubah perilaku aplikasi.
- Acceptance Phase A: setiap kesimpulan memiliki sumber kode/log/pengukuran; bedakan bukti runtime dari review kode, hipotesis dan belum diuji; inventaris endpoint, worker, DB, SAP, frontend, risiko, ownership Phase B, test plan dan deployment gate tersedia. Tidak menaikkan timeout, mengubah konfigurasi, menjalankan SAP sync, me-retry/menghapus job atau mengubah finance.
- Rollback Phase A: hapus hanya penambahan milik task dan append log milik task setelah cek revisi terbaru; pertahankan evidence/audit historis. Tidak ada rollback data, schema, worker atau cache global.
- Schema/migrasi/ERD: tidak berubah. Status migrasi dibaca ulang; tidak ada DDL. Diagram alur pada dokumen04 adalah hubungan existing.
- UI/manual: mint-green existing tidak berubah. Panduan observasi/status ada pada dokumen03/04. Screenshot UI tidak berlaku untuk perubahan dokumentasi; tidak mengklaim browser/UAT.

## Gate

Phase A menyusun dan memverifikasi rencana. Setelah scope spesifik disetujui tertulis, Phase B dapat mengubah kode yang terbukti terkait. Phase C mengukur hasil implementasi dan menjalankan regression/negative tests yang disepakati. Deployment Production memerlukan persetujuan terpisah. Tidak ada persetujuan implementasi/deployment yang diasumsikan dari otorisasi investigasi ini.

## Approval dan scope pelaksanaan B/C — 12 Desember 2026

Pengguna memberi approval tertulis **“jalankan semua phase”** setelah menerima scope B1–B5. Phase B dan C diotorisasi berurutan tanpa gate implementasi tambahan. Deployment Production tetap terpisah; tidak ada SAP business write atau perubahan approval finansial.

Ownership awal pelaksanaan: Snapshot row-identity hashing/projection dan existing display job; controller/summary consumers bila perlu; worker lifecycle/deadline services/commands/startup terkait; tiga poller/operations mount; request/job timing dan existing monitoring panel; focused tests, helper, manual/architecture dan evidence baru `docs/evidence/faros-v2-performance/2026-12-12/implementation/`. Fresh preimages sebelum setiap runtime edit, preserve concurrent company movement overview dan timeout poller changes.

Refinement B1 sebelum coding: ukur bounded server-side SHA256 aggregation dari **seluruh** row identity/namespace/version sebagai alternatif mentransfer 34.268 metadata rows tujuh kali. Tidak mengganti full hash dengan count/max atau trust cache. COUNT/byte-length guards harus menolak truncation; query cap di-session dipulihkan; non-MySQL fallback exact streamed hash. Gunakan hanya bila benchmark dan negative tests membuktikan keselamatan/benefit. B2 diputuskan dari benchmark B1: existing worker/cache diperluas bila heavyweight request tersisa, tanpa engine duplikat. Tidak menjanjikan hasil sebelum pengujian.

Acceptance/rollback tetap B1–B5 dan TEST01–15 pada dokumen ini/11: exact outputs, fail-closed source/permission/signature/cutoff/newrow guards, no duplicate processing/allocation, bounded worker/polling, actual performance samples, audited scopes. Rollback hanya owned contextual hunks/new files setelah latest merge, cooperative idle worker maintenance, jangan restore dirty whole file, reset queue/DB/cache atau overwrite financial history. Schema changes tidak direncanakan; additive-only jika ada kebutuhan terbukti dan data dictionary diperbarui.

## Rencana konkret setelah approval scope

| Urutan | Ownership runtime yang diusulkan | Acceptance / keputusan lanjutan |
|---|---|---|
| B1 — repeated read | BankWorkspaceProjection.php; BankGlAnalysis.php; BankBalanceOverview.php; BankWorkspaceSummary.php; BankReconciliation.php; BankReconciliationController.php hanya alur display yang terkait | Satu digest metadata per consistent display-read scope, bukan tujuh. Exact analysis/overview equality; tidak mengubah arithmetic/approval/candidate engine. Jangan membuka transaksi panjang yang memperburuk audit/FK lock order; current financial capacity dan permission checks tetap memakai semantik existing. Bila scope transaksi aman tidak dapat dibuktikan, pilih prepared display B2, jangan cache trust lintas transaksi. |
| B2 — remaining heavy work | Existing WarmBankWorkspaceProjection.php + BankWorkspaceProjection.php; BankGlAnalysis/summary/overview/controller consumers; Blade pending/status dan bank-gl-analysis.js bila perlu | Pertahankan satu keluarga job existing; namespace company/source/environment/CompanyDB/account/period/version/type. Prepared result baru siap setelah full verification. Cheap current revision memerlukan bukti invariant row insert/update/delete + finance/manual/proof/code invalidation. API lama tetap kompatibel, default internal financial readers tetap penuh. Target p95 ringan <3s dalam environment yang disetujui. |
| B3 — lifetime/deadline | START_FAROS_APP.ps1; routes/reconciliation-runtime.php; routes/sap-runtime.php; ReconciliationRuntime/SapRuntime; bounded supervisor/launcher helper bila diperlukan; SapSync/collector checkpoint hanya bila actual budget memerlukannya | Cooperative stop, single owner, restart setelah recycle/crash dengan backoff, startup recovery sesuai OS. Existing intake supervisor dipertahankan. Windows/Linux deadline/retry_after dan long sync resume diuji; tidak install boot service atau mengubah target server sebelum review environment. |
| B4 — polling | public/js/bank-gl-analysis.js,bank-gl-opening.js,bank-summary-refresh.js,operations-v3.js; Blade data attributes yang diperlukan saja | Satu poll owner/scope, visibility/abort/backoff/terminal stops; no stale response/source switch leak; no POST replay; native filters/paging dan mint UI retained. |
| B5 — timing/status | RequestIdentifier atau dedicated request timing middleware; bootstrap/app.php jika hook diperlukan; bounded worker lifecycle metric listener/service; existing SAP Worker/Bank status controller/view | Request/fatal/job correlation allowlist; per-scope admin status; denied users cannot inspect other scopes; metrics overhead diukur. Tidak log raw SQL/binds/PII/secrets. Monitoring tidak memicu sync/matching. |

Semua path di atas relatif terhadap `faros-app/` kecuali START_FAROS_APP.ps1. Daftar ini proposed ownership, bukan izin menimpa versi dirty; ambil preimages/hash terbaru sebelum edit, merge contextual hunks dan simpan owned.patch/manifest. Tidak menjalankan generator delivery lama di atas perubahan baru.

Tidak ada perubahan API/schema yang disetujui pada Phase A. Jika B2/B5 ternyata memerlukan tabel/kolom/index baru, ajukan additive design/migration/ERD/data dictionary dengan evidence plan terlebih dahulu; jangan menyisipkan DDL ke deployment tanpa review. Fitur finansial/cross-company baru, full matching rewrite dan timeout-only repair tidak termasuk scope.

## Verifikasi dan handover

Phase B dipecah menjadi patch kecil yang dapat diukur: implement B1, jalankan exact baseline dan negatives; hanya lanjut B2 bila target belum terpenuhi dengan invariant yang terbukti; worker/polling/observability diukur masing-masing. Phase C menjalankan ledger TEST01–15 pada [11](11-regression-test-results.md), benchmark [10](10-performance-test-results.md), dependency matrix [08](08-dependency-impact-matrix.md), screenshots bila UI berubah, finance/source/security preservation dan signed delivery audit sesuai mekanisme existing.

Risiko utama: men-cache trust melewati transaksi, memperpanjang transaksi/lock, invalidasi terlambat setelah manual approval, lease expired ketika proses Windows masih berjalan, source/filter response tertukar, dan metric query menambah beban. Setiap risiko mempunyai negative test; bila belum terbukti, hasil BLOCKED/NOT_RUN dipertahankan. Tidak mengklaim fast response/zero duplicate hanya dari konfigurasi.

Phase A changed files:12dokumen folder ini, helper baru scripts/faros-performance-audit.php, evidence baru docs/evidence/faros-v2-performance/2026-12-12/, profil ulang milik helper lama pada evidence bank-gl-slow-request, dan append handover/decision/current-phase. Tidak ada runtime source/worker/config/schema/UI change. Scope utama dan rollback pada bagian awal tetap berlaku.
