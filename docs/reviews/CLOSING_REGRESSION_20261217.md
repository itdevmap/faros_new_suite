# Closing: hasil regresi dan residual 17-18 Desember 2026

Status engineering review terbuka; tidak mengklaim seluruh aplikasi lulus. Scope perubahan utama Closing. Dampak langsung diuji pada shared SAP publication/evidence, Dashboard, Bank, AR/AP dan cache Weekly; UI/aturan bisnis modul tersebut tidak diubah.

Regresi luas guarded Testing DB: 1.581 tes, 13.532 assertion, delapan gagal, tiga skip. Sumber: `../evidence/closing/2026-12-17/automatic-01/full-regression-512m.xml`. Final Closing 94 tes/835 assertion lulus; Chrome97/97. Hasil fixture bukan business UAT/live SAP acceptance.

## Delapan kegagalan dan pemeriksaan ulang

| Kasus | Kode final | Preimage shared classes | Tindakan |
|---|---|---|---|
| ArReceiptPlanningTest::test_http_checkbox_submission_and_history_escape_customer_note_without_financial_approval | FAIL | FAIL | Tinjau assertion/alur UI Working Capital pada task terkait; tidak memberi financial approval. |
| ArReceiptPlanningTest::test_newer_pending_analysis_blocks_old_run_without_fallback | FAIL | FAIL | Tinjau assertion halaman pending existing; jangan mengizinkan fallback ke analisis stale. |
| BankDisplayReadScopeTest::test_failure_discards_scope_and_immutable_update_guard_remains | FAIL | FAIL | Assertion mencari lowercase immutable, pesan actual Immutable evidence; SQL guard masih menolak mutation. Selaraskan kontrak pesan pada task Bank. |
| BankSwitchPerformanceTest::test_currency_mapping_change_cannot_reuse_an_old_projection | FAIL | FAIL | Ekspektasi BANK_GL_CURRENCY_UNPROVEN tidak dilempar; review invalidasi currency Bank. Tetap risiko terbuka, bukan dianggap pass. |
| BankSwitchPerformanceTest::test_immutable_row_guards_and_extra_row_cannot_silently_change_cached_evidence | PASS | FAIL | Reader membungkus EVIDENCE_PAYLOAD_* menjadi RECON_SNAPSHOT_INTEGRITY tanpa menerima payload tidak sah. |
| BankV3Test::test_existing_bank_tabs_use_scoped_v3_without_mounting_other_page_logic | FAIL | FAIL | Tinjau assertion UI Bank existing pada task terkait. |
| SnapshotReadBudgetTest::test_bounded_row_iteration_preserves_content_and_rejects_tampering | PASS | FAIL | Normalisasi integrity exception yang sama; tampering tetap ditolak. |
| UiReverificationTest::test_every_available_environment_uses_same_runtime_view_for_all_module_tabs | FAIL | FAIL | Assertion mengharapkan workspace.pages.working-capital, runtime weekly-workspace; jangan membalik pekerjaan Weekly existing. |

Bukti current `regression-failures-recheck.xml` (dua pass/enam fail), baseline `regression-baseline-recheck.xml` (delapan fail) dan bootstrap `preimage-shared-bootstrap.php`. Baseline memuat salinan preimage service/model hanya dalam proses PHPUnit terpisah; tidak menukar file live, reset database, menghapus audit atau mengubah UI. Ini bukti reproduksi dalam workspace yang sama, bukan klaim semua residual tidak berisiko.

Tiga skip pada IntakeScanRuntimeTest: test_real_clamav_clean_pdf_xlsx_csv; test_real_clamav_eicar_if_host_antivirus_permits_fixture; test_real_clamav_process_timeout_is_fail_closed. Memerlukan prasyarat ClamAV/fixture yang diperbolehkan host. Tidak bypass scan, mematikan antivirus atau mengubah modul Intake.

## Pemeriksaan dampak akhir

related-sap-final.xml: AR/AP5/42 lulus, Weekly10/150 lulus, Bank5 dari6 lulus (residual pesan di atas). Dashboard awal gagal satu assertion nama stream yang telah diganti secara sah untuk mengisolasi Closing; assertion diperbarui ke closing_operational_generations, lalu dashboard-purpose-final.xml enam tes/28 assertion lulus. Tetap menguji tidak ada raw scan saat guard terpasang, fallback schema lama, malformed parent namespace, storage transitions dan SQL immutability. Tidak mengubah kode bisnis untuk menutup kegagalan.

closing-feature-final-v2.xml memuat empat tes baru purpose isolation: native selector/cache tetap, pending native tetap memblokir, original Closing proof tetap diverifikasi, relabel tidak mengubah purpose, generation parent/immutable dan storage transition. Pause/resume diuji dengan permission dan audit. Feature suites berjalan berurutan; tidak ada fixture/dummy production.

Semua percobaan gagal tetap disimpan, dengan token sesi sintetis direduksi dan original terenkripsi private. Lihat test-capture-privacy.json. Ringkasan final test-summary.json menggabungkan hasil terbaru per ID, menyimpan riwayat kegagalan dan memisahkan baseline; tidak menjumlahkan pengulangan sebagai tes baru.
