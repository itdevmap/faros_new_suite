> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- FAROS_V2_VPN_CURRENT -->
Current19November2026: [delivery](vpn-continuation-delivery.md). Earlier evidence and manifests below are historical; VPN/SAP readiness and implementation have advanced.
<!-- /FAROS_V2_VPN_CURRENT -->

# FAROS V2 - penyerahan implementasi lokal

19 November 2026 WIB. Semua tahap A dan B1-B8 telah dikerjakan berdasarkan persetujuan tertulis pengguna untuk seluruh fase. Implementasi lokal diserahkan dengan **acceptance eksternal sebagian**: kontrak live SAP belum dapat diverifikasi karena timeout. Production tidak dideploy dan business UAT tidak dinyatakan lulus.

FAROS sekarang memiliki inventaris baris CSV, rekomendasi SAP dan matching provisional, reservasi kapasitas, Command Center, task queue, aturan berversi, kalender statement, serta approval individual/batch Bank/AR/AP. WC mempertahankan Budget Mingguan, Budget vs Actual, Rencana AR/AP, Forecast dan Funding Holding secara terpisah. Matching maupun klik Reconcile hanya mengubah state FAROS.

## Cara memakai

Buka aplikasi lokal [FAROS](http://127.0.0.1:8871), pilih SMA Testing, lalu Dashboard monitoring atau Rekonsiliasi Bank / Matching. [Panduan pengguna](user-guide-v2.md) menjelaskan inventaris, pencarian, hold/reopen, draft, review, approval dan pemulihan job. Rekening lama tidak perlu diunggah ulang untuk melihat 259 transaksi canonical. Inventaris V2 persisten berlaku untuk parse baru; sumber historis tetap terkunci.

## Scope dan hasil per tahap

|Tahap|Menu dan hasil aktual|Batas acceptance|
|---|---|---|
|A|Audit repository/database/UI/SAP, impact matrix dan 18 dokumen rancangan|Bukti historis A dipertahankan; angka di bawah menggunakan B|
|B1|Rekening Koran: ledger encrypted per record, nomor logis/fisik, manifest dan disposition; referensi `#` tidak dibuang|File format/encoding/header ambigu atau melewati 10.000 baris tidak diklaim lengkap|
|B2|SAP: pembaca metadata bertipe, kontrak version-bound immutable, projection dengan verifikasi seluruh snapshot|Tiga percobaan metadata SMA timeout; DP/deposit/riwayat komposit baru belum terbukti live|
|B3|Bank: IP/OP-JE satu economic event, manual JE, exact unique +/-7 hari, capacity/reservation dan aturan berversi|Provisional menunggu review; hard gate tidak dapat diganti skor; unknown/multiple/truncated tetap review|
|B4|Dashboard/Bank: 6 KPI, matriks rekening paginated, chart/table, task claim/assign/hold/escalate/reopen dan kalender harian/bulanan|Kalender tanpa konfigurasi unknown; cache monitoring bertanda tangan bukan otoritas finansial|
|B5|Bank/AR/AP: submit/review/return/reject/approve individual atau batch <=100 kasus, hasil per item immutable|Testing pilot; izin/versi/bukti/SoD diuji ulang tiap kasus; completed dapat mengandung kegagalan|
|B6|AR/AP: aplikasi pembayaran/credit tetap memakai bukti sumber; drawn DP yang belum terbukti dikarantina|Tidak mengarang gross/open/residual dari DocTotal neto atau bukti riwayat terpotong|
|B7|WC/Reports/Holding: bounded authenticated projection, cutoff dan final snapshot tetap wajib|Reservasi/plan/funding approved bukan actual cash; saldo unknown tidak diubah nol|
|B8|Query/index/cache/worker, 15k workload, 10 sesi, screenshot dan regresi lengkap per berkas|Throughput final engine 2.3 dan server Production belum disertifikasi|

Scope dampak: Rekening Koran, Bank dan Dashboard berubah langsung; SAP snapshot reader, AR/AP, approval, WC, Reports dan Holding diuji sebagai dependensi. Full final regression diotorisasi karena seluruh tahap dan 30 topik master prompt mencakup modul-modul tersebut. [Impact matrix historis](02-dependency-impact-matrix.md) dan [rencana ownership/rollback](phase-b-plan.md) tetap tersedia. Tidak ada sub-agent atau pekerjaan paralel lain yang ditimpa.

## Verifikasi teknis

Hasil terbaru digabung **berdasarkan identitas testcase**, mengganti kasus yang diuji ulang, bukan menjumlahkan laporan yang tumpang tindih: **505 PASS, 0 FAIL, 3 SKIP; 6475 assertions, 508 kasus unik**. [Ringkasan/case provenance](../../faros-v2/evidence/phase-b/delivery-summary.json), [runner per berkas](../../../scripts/faros-v2-regression.py), [hasil regresi lengkap](../../faros-v2/evidence/phase-b/regression/results.json), [delta final](../../faros-v2/evidence/phase-b/final-focused.xml).

Percobaan satu proses berhenti prematur pada Gmail dan tidak menghasilkan JUnit lengkap. Gmail kemudian lulus 11/90 dalam proses terpisah. Regresi final memakai proses PHP baru per berkas, berurutan pada DB Testing terlindungi tanpa reset. ManagementReports menyelesaikan 19 kasus/144 assertions dalam 295.796 detik; scheduler awal dihentikan sebelum batas waktunya agar child PHP dapat menyelesaikan pengujian, lalu scheduler dilanjutkan berurutan dengan batas 600 detik. Provenance JUnit/exit yang diturunkan dari laporan lengkap dicatat pada results.json. Berkas Security sempat berhenti sebelum laporan lengkap saat pemeriksaan rotasi kunci mengumpulkan seluruh hash histori; pemeriksaan diubah menjadi digest streaming seluruh rentang sequence asli tanpa mengurangi cakupan. Seluruh 15 kasus/69 assertions Security kemudian lulus dengan budget 128 MiB. [Batch AR/AP final](../../faros-v2/evidence/phase-b/document-batches-final.xml) menguji tiga aktor dan mempertahankan unknown exposure setelah approval. Percobaan lama dan failure yang sudah diperbaiki tetap disimpan; tidak dihitung sebagai pass. Delta integritas awal menemukan dua kegagalan perbandingan urutan key JSON pada ringkasan batch, lalu diperbaiki dengan hash JSON canonical dan diuji ulang. Regresi juga menemukan guard null pada panel progres sebelum parse tersedia; diperbaiki dan diuji ulang pada delta final. Kontrak bisnis negatif tetap diperiksa.

- Tests.Feature.IntakeScanRuntimeTest::test_real_clamav_clean_pdf_xlsx_csv - SKIP: Real scanner integration requires explicit FAROS_TEST_REAL_CLAMAV=1; standard regression did not enable that integration. Host scanner readiness checked separately.
- Tests.Feature.IntakeScanRuntimeTest::test_real_clamav_eicar_if_host_antivirus_permits_fixture - SKIP: Real scanner integration requires explicit FAROS_TEST_REAL_CLAMAV=1; standard regression did not enable that integration. Host scanner readiness checked separately.
- Tests.Feature.IntakeScanRuntimeTest::test_real_clamav_process_timeout_is_fail_closed - SKIP: Real scanner integration requires explicit FAROS_TEST_REAL_CLAMAV=1; standard regression did not enable that integration. Host scanner readiness checked separately.

Negatif inti: double allocation/payment-JE alias, +/-7 vs 8 dan cutoff, ambiguous/candidate cap, reservasi aktif walau fitur dimatikan, state/reservation/task tamper, unsigned CLOSED/RELEASED, hold hingga explicit reopen, penolakan terminal, source/account remap/snapshot baru, actor revoked, batch stale/SoD/manifest/completion, immutable SQL, snapshot unused-field tamper dan SAP method/path write denial. Scanner/OCR/provider aktual dibedakan dari fixture.

### Pemetaan 30 topik master prompt

Status berikut adalah pemeriksaan teknis per keluarga test. Satu testcase dapat membuktikan lebih dari satu topik; jumlah per baris tidak dijumlahkan sebagai kasus unik. Evidence file dan case yang tepat tersedia pada delivery-summary.json.

|ID|Topik|Hasil teknis|Batas bukti|
|---|---|---|---|
|V2-T01|Existing Dashboard|PASS (15 kasus)|Technical fixtures, not business UAT|
|V2-T02|Bank|PASS (76 kasus)|Technical fixtures, not business UAT|
|V2-T03|AR|PASS (30 kasus)|Technical fixtures, not business UAT|
|V2-T04|AP|PASS (26 kasus)|Technical fixtures, not business UAT|
|V2-T05|OCR|PASS (7 kasus)|Live provider/OCR end-to-end not certified|
|V2-T06|Email|PASS (11 kasus)|Live provider/OCR end-to-end not certified|
|V2-T07|SAP Sync|PASS (16 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T08|Working Capital|PASS (42 kasus)|Technical fixtures, not business UAT|
|V2-T09|Snapshot|PASS (4 kasus)|Technical fixtures, not business UAT|
|V2-T10|Approvals|PASS (6 kasus)|Technical fixtures, not business UAT|
|V2-T11|Reports|PASS (40 kasus)|Technical fixtures, not business UAT|
|V2-T12|Multi-company|PASS (11 kasus)|Technical fixtures, not business UAT|
|V2-T13|Multi-bank|PASS (7 kasus)|Technical fixtures, not business UAT|
|V2-T14|CSV traceability|PASS (6 kasus)|Technical fixtures, not business UAT|
|V2-T15|Duplicate upload|PASS (13 kasus)|Technical fixtures, not business UAT|
|V2-T16|Incoming payment|PASS (6 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T17|Outgoing payment|PASS (22 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T18|Down payment|PASS (9 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T19|Credit memo|PASS (19 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T20|Journal|PASS (11 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T21|Partial allocation|PASS (11 kasus)|Technical fixtures, not business UAT|
|V2-T22|Complex allocation|PASS (3 kasus)|Technical fixtures, not business UAT|
|V2-T23|Company isolation|PASS (15 kasus)|Technical fixtures, not business UAT|
|V2-T24|Concurrent matching|PASS (22 kasus)|Synthetic ten-process collision, not Production load certification|
|V2-T25|Missing statements|PASS (22 kasus)|Technical fixtures, not business UAT|
|V2-T26|SAP unavailable|PASS (16 kasus)|SAP live contracts/history not verified; DP unsupported exposure quarantined|
|V2-T27|Approval policy|PASS (6 kasus)|Technical fixtures, not business UAT|
|V2-T28|Immutability|PASS (22 kasus)|Technical fixtures, not business UAT|
|V2-T29|SAP readonly|PASS (7 kasus)|Technical fixtures, not business UAT|
|V2-T30|Visual regression|PASS (4 kasus)|Technical fixtures, not business UAT|

## Bukti lokal SMA dan SAP

[Diagnostik SELECT-only](../../faros-v2/evidence/phase-b/local-readiness.json): 6 pemeriksaan lulus; 259 transaksi canonical tetap sesuai provenance statement approved; 259 state awal teknis, tanpa case, allocation atau reconciliation snapshot keuangan SMA yang dibuat agen. State awal memakai actor null dan reason teknis, bukan impersonasi/approval. Rantai audit local 1409 event valid. Reparse read-only sumber lama menghasilkan 259 baris valid tanpa mengubah parse/approval historis.

Cache snapshot SAP aktual dibaca dengan peak **84 MiB** pada budget 128 MiB, 17.511 detik bersama pemeriksaan lainnya. AR: 4 control, 794 dokumen, 793 unknown. AP: 6 control, 277 dokumen, 275 unknown; 45 dokumen drawn DP dikarantina. Semua control masih `needs_evidence` karena riwayat/baseline belum lengkap. Ini diagnostik cache, bukan konfirmasi saldo/pelunasan live.

[Metadata SMA](../../faros-v2/evidence/phase-b/b2-sap-metadata-blocked.json): `SAP_CONNECTION_TIMEOUT`, terakhir 2026-11-18T18:10:02+00:00. Tidak ada SAP business write; login/logout merupakan pengecualian session yang sudah ada. Production/Staging, 13 perusahaan real dan 60 rekening real belum diverifikasi live. Dukungan 13/60 dibuktikan pada fixture namespace Testing terpisah, bukan data bisnis yang diada-adakan.

## Kinerja dan screenshot

15.000 transaksi pada 13 perusahaan, 60 rekening, 10 identitas/sesi/proses HTTP terpisah. Baseline matching engine 2.1 memproses 60 run/15.000 provisional exact dalam 1050.016 detik, peak 38 MiB dan nol final allocation. [Bukti baseline](../../faros-v2/evidence/phase-b/benchmark/attempt03-full-matching-parallel-view-race.json) mencatat kegagalan render paralel sesudah matching selesai; run tersebut bukan full UI pass. Engine final 2.3 membatasi candidate explosion dan diuji fokus; angka throughput baseline tidak diklaim sebagai pengukuran ulang final 2.3.

Pengukuran HTTP final memakai dataset hasil immutable yang sama, Windows OPCache, warmup tersimpan dan masing-masing 20 request terukur. Ini bukan kapasitas shared PHP dev server port 8871 atau Production.

|Endpoint|Request|P50 detik|P95 detik|Maks detik|
|---|---:|---:|---:|---:|
|center|20|2.132|2.295|2.391|
|matching|20|0.26|0.382|0.442|
|task_filter|20|1.922|2.733|2.777|

Target P95 monitoring <2 detik: **BELUM TERCAPAI**. Target cache <300 ms **belum terbukti** sebagai metrik tersendiri. [Ringkasan benchmark](../../faros-v2/evidence/phase-b/benchmark/results.json) memuat sampel, warmup dan batas runtime. Pengujian tabrakan 10 proses menghasilkan satu pemilik proposal. QA synthetic dinonaktifkan setelah pengujian, history/audit dipertahankan, proses server/browser milik QA dihentikan.

[Galeri 8 screenshot](../../faros-v2/evidence/phase-b/screenshots.html): Dashboard dan Matching pada 1672/1440/1024/390 px. Referensi mint-green/lighthouse/skyline dipertahankan; delapan viewport tanpa body overflow, chart/table toggle dan runtime JS diperiksa. Screenshot adalah fixture synthetic, bukan hasil SAP SMA live atau klaim pixel-perfect.

## Migrasi, relasi dan audit

Local dan Testing: **26 migrasi** (18 semula + 000016-000023), 12 tabel tambahan, total 64 tabel. 000020 menambah match_origin; 000022/000023 adalah index audit. [ERD/data dictionary implementasi](implemented-data-model.md), [kontrak workflow](workflow-state-contract.md), [kontrak monitoring](monitoring-projection-contract.md). Tidak ada destructive reset, SAP DML, perubahan canonical UAT atau asset referensi.

Audit mencakup inventory.completed/viewed, source.metadata_verified, matching queued/evaluated/completed/failed, state/reservation changes, rule draft/publish, proposal dismiss, exception changes, statement calendar, batch queue/item/completion/interruption/recovery, serta workflow draft/submit/review/reject/approve dan immutable final snapshot yang sudah ada. Hash payload, namespace, source version, manifest dan authentic audit event diperiksa sebelum mutasi. Status yang bisa berubah diverifikasi sebelum dipakai untuk menghilangkan hold/capacity.

## Operasi, rollback dan batas tersisa

Feature flags inventaris/Matching/Command Center/batch aktif lokal; Production default off. Worker `bank_matching,reconciliation_batches` terpisah, heartbeat/lock/timeout dan health check tersedia; worker lokal milik task direstart kooperatif agar memuat kode final. Intake worker ditemukan berhenti saat pemeriksaan akhir; scanner diperiksa sehat lalu worker intake/parsing dijalankan kembali dengan ownership tersendiri. Server 8871 dan SAP worker yang sudah ada dipertahankan. [Panduan](user-guide-v2.md) memuat recover-stale dan resume batch.

Rollback: nonaktifkan flag terkait, hentikan worker baru setelah job berjalan selesai, periksa hash terkini lalu pulihkan hanya delta milik task. Pertahankan populated tables, audit, hasil, reservasi dan final allocation; jangan migration reset/fresh atau menghapus promise untuk membuka kapasitas. Flag off tetap menegakkan reservation history. Gunakan return/dismiss/release yang sah setelah hold dibuka reviewer. Production memerlukan review deployment terpisah; persetujuan fase pengguna tidak dianggap verifikasi provider atau business UAT.

Batas eksternal yang tersisa: koneksi metadata SAP, kontrak DP/deposit/credit/composite dan reversal yang benar-benar tersedia dari sumber, baseline historis lengkap, live Gmail/OCR/scanner, business UAT, kapasitas server deployment dan perusahaan/rekening real lainnya. Field reversal yang tidak ada tidak dianggap tidak dibalik. Confidence adalah ranking aturan, bukan probabilitas. Calendar kewajiban real belum diisi secara spekulatif. Tidak ada approval ulang per fase yang diminta; persetujuan tertulis semua fase sudah berlaku.

## Berkas yang diserahkan

101 source/script berubah atau baru. [Manifest/checks/hash](../../faros-v2/evidence/phase-b/source-final.json), [patch](../../faros-v2/evidence/phase-b/implementation.patch), [ZIP perubahan](../../faros-v2/evidence/phase-b/changed-source.zip), baseline sebelum perubahan disimpan terpisah. Git/.git tidak tersedia; tidak ada klaim commit/PR. Dokumen dan bukti memiliki [manifest tersendiri](../../faros-v2/evidence/phase-b/deliverable-files.json).

- `START_FAROS_APP.ps1` (diubah)
- `faros-app/app/Http/Controllers/BankMatchingController.php` (baru)
- `faros-app/app/Http/Controllers/BankReconciliationController.php` (diubah)
- `faros-app/app/Http/Controllers/ParsingController.php` (diubah)
- `faros-app/app/Http/Controllers/WorkspaceController.php` (diubah)
- `faros-app/app/Jobs/MatchBankAccount.php` (baru)
- `faros-app/app/Jobs/ProcessReconciliationBatch.php` (baru)
- `faros-app/app/Models/BankAllocationReservation.php` (baru)
- `faros-app/app/Models/BankMatchCandidate.php` (baru)
- `faros-app/app/Models/BankMatchCurrent.php` (baru)
- `faros-app/app/Models/BankMatchResult.php` (baru)
- `faros-app/app/Models/BankMatchingRuleVersion.php` (baru)
- `faros-app/app/Models/BankMatchingRun.php` (baru)
- `faros-app/app/Models/ReconciliationBatch.php` (baru)
- `faros-app/app/Models/ReconciliationBatchItem.php` (baru)
- `faros-app/app/Models/ReconciliationTask.php` (baru)
- `faros-app/app/Models/SapMetadataContract.php` (baru)
- `faros-app/app/Models/StatementExpectationRule.php` (baru)
- `faros-app/app/Models/StatementImportRow.php` (baru)
- `faros-app/app/Services/AuditTrailService.php` (diubah)
- `faros-app/app/Services/GlobalSourceContext.php` (diubah)
- `faros-app/app/Services/Parsing/CsvAutoMapper.php` (diubah)
- `faros-app/app/Services/Parsing/CsvRecordKind.php` (baru)
- `faros-app/app/Services/Parsing/RowInventory.php` (baru)
- `faros-app/app/Services/Parsing/SourceExtractor.php` (diubah)
- `faros-app/app/Services/Parsing/StatementParser.php` (diubah)
- `faros-app/app/Services/Parsing/StatementParsing.php` (diubah)
- `faros-app/app/Services/Parsing/StatementWorkflow.php` (diubah)
- `faros-app/app/Services/Reconciliation/BankCandidateGraph.php` (baru)
- `faros-app/app/Services/Reconciliation/BankCommandCenter.php` (baru)
- `faros-app/app/Services/Reconciliation/BankMatchingRules.php` (baru)
- `faros-app/app/Services/Reconciliation/BankMatchingState.php` (baru)
- `faros-app/app/Services/Reconciliation/BankMonitoringProjection.php` (baru)
- `faros-app/app/Services/Reconciliation/BankReconciliation.php` (diubah)
- `faros-app/app/Services/Reconciliation/BankReservations.php` (baru)
- `faros-app/app/Services/Reconciliation/DocumentExposure.php` (baru)
- `faros-app/app/Services/Reconciliation/DocumentSettlement.php` (diubah)
- `faros-app/app/Services/Reconciliation/FinancialEvidenceProjection.php` (diubah)
- `faros-app/app/Services/Reconciliation/HoldingReconciliation.php` (diubah)
- `faros-app/app/Services/Reconciliation/MatchingEvidence.php` (baru)
- `faros-app/app/Services/Reconciliation/ReconciliationBatches.php` (baru)
- `faros-app/app/Services/Reconciliation/ReconciliationRuntime.php` (baru)
- `faros-app/app/Services/Reconciliation/ReconciliationTasks.php` (baru)
- `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php` (diubah)
- `faros-app/app/Services/Reconciliation/SmartBankMatching.php` (baru)
- `faros-app/app/Services/Reconciliation/SnapshotEvidence.php` (diubah)
- `faros-app/app/Services/Reconciliation/StatementCoverage.php` (baru)
- `faros-app/app/Services/Sap/SapMetadata.php` (baru)
- `faros-app/app/Services/WorkingCapital/CashEvidence.php` (diubah)
- `faros-app/app/Support/OperationMessage.php` (diubah)
- `faros-app/config/faros.php` (diubah)
- `faros-app/config/v2.php` (baru)
- `faros-app/database/migrations/2026_11_18_000016_create_statement_import_rows.php` (baru)
- `faros-app/database/migrations/2026_11_18_000017_create_sap_metadata_contracts.php` (baru)
- `faros-app/database/migrations/2026_11_18_000018_create_smart_bank_matching_tables.php` (baru)
- `faros-app/database/migrations/2026_11_18_000019_create_reconciliation_monitoring_tables.php` (baru)
- `faros-app/database/migrations/2026_11_18_000020_add_match_origin.php` (baru)
- `faros-app/database/migrations/2026_11_18_000021_create_reconciliation_batches.php` (baru)
- `faros-app/database/migrations/2026_11_18_000022_index_matching_audit_evidence.php` (baru)
- `faros-app/database/migrations/2026_11_19_000023_index_monitoring_audit_order.php` (baru)
- `faros-app/public/css/reconciliation-v2.css` (baru)
- `faros-app/public/js/control-v3.js` (diubah)
- `faros-app/public/js/reconciliation-v2.js` (baru)
- `faros-app/resources/views/layouts/dashboard-v3.blade.php` (diubah)
- `faros-app/resources/views/workspace/operations/parse-progress.blade.php` (diubah)
- `faros-app/resources/views/workspace/pages/bank-command-center.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/bank-matching-v2.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/bank.blade.php` (diubah)
- `faros-app/resources/views/workspace/pages/documents.blade.php` (diubah)
- `faros-app/resources/views/workspace/pages/import-inventory.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/batch-form.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/batch.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/blocked.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/case-review.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/header.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/rules.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/runs.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/source-fields.blade.php` (baru)
- `faros-app/resources/views/workspace/pages/v2/trend.blade.php` (baru)
- `faros-app/routes/console.php` (diubah)
- `faros-app/routes/reconciliation-runtime.php` (baru)
- `faros-app/routes/web.php` (diubah)
- `faros-app/tests/Feature/ApPhase08Test.php` (diubah)
- `faros-app/tests/Feature/ImportInventoryV2Test.php` (baru)
- `faros-app/tests/Feature/LegacyCurrentInitializationV2Test.php` (baru)
- `faros-app/tests/Feature/ReconciliationBatchV2Test.php` (baru)
- `faros-app/tests/Feature/SecurityPhase02Test.php` (diubah)
- `faros-app/tests/Feature/SmartBankMatchingV2Test.php` (baru)
- `faros-app/tests/Feature/WorkingCapitalIntegrityPhase09Test.php` (diubah)
- `faros-app/tests/Unit/BankCandidateGraphV2Test.php` (baru)
- `faros-app/tests/Unit/CsvRecordKindV2Test.php` (baru)
- `faros-app/tests/Unit/SapMetadataV2Test.php` (baru)
- `scripts/faros-v2-benchmark.py` (baru)
- `scripts/faros-v2-check-delivery.py` (baru)
- `scripts/faros-v2-delivery.py` (baru)
- `scripts/faros-v2-local-readiness.php` (baru)
- `scripts/faros-v2-regression.py` (baru)
- `scripts/faros-v2-sap-contract.php` (baru)
- `scripts/migrate-faros-v2.php` (baru)
- `scripts/qa-v2-workload.php` (baru)
- `scripts/verify-faros-v2.py` (baru)
