# 05 — Database query analysis

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Migration additive `2026_12_12_000002_index_bank_display_row_identity`: non-unique BTREE `(sap_snapshot_id,id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash)`. Applied only exact loopback local/Testing schemas; 34→35 migrations, no old migration removed. EXPLAIN selects `sap_rows_display_identity`, `Using index`, no filesort. Original metadata digest preserved exactly; 34.268row scan 2.370s→0.198s. Ready request7→1full metadata scans. Query estimates are not actual row counts.

Local index allocation stats: 2874 pages × 16384bytes (approx 44.91MiB), across the existing table. Testing seed15.002canonical bank rows/60accounts completed with index present; this does not establish isolated before/after SAP-row write throughput. Target-server storage/write/DDL lock impact remains deployment gate. Testing owned-index down/up verified; migration history unchanged; no source/finance rows removed.

Rejected alternative: server-side SHA aggregation3.409s; session limit restored, no use in runtime. No count/max trust shortcut, trigger/grant relaxation, long-lived publication trust, slowlog enable or global DB timeout change. Immutable UPDATE/DELETE triggers and no-DDL runtime grants retained. Full hash/new-row/source/rollback/signature/revocation negatives PASS. [Dictionary/relationship](../../architecture/FAROS_PERFORMANCE_RUNTIME.md).

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Evidence: [plan.json dan scans.json](../../evidence/bank-gl-slow-request/2026-12-12/); [runtime snapshot](../../evidence/faros-v2-performance/2026-12-12/). Tidak menjalankan EXPLAIN ANALYZE yang mengeksekusi query besar tambahan; EXPLAIN + timed SELECT cursor cukup membuktikan bottleneck ini.

## Query utama

BankWorkspaceProjection::read mengambil hanya id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash, WHERE sap_snapshot_id=?, ORDER BY id. Tidak membaca encrypted business payload. Setiap panggilan tetap stream34268rows dan hash JSON semua identitas.

EXPLAIN: ref scan via sap_rows_snapshot_object_key(sap_snapshot_id,object_type,source_key), estimated52112rows, Using filesort. Actual34268rows. Existing sap_rows_snapshot_object_id(sap_snapshot_id,object_type,id) membantu object-range scans, tetapi global ORDER BY id masih perlu sort.

| Percobaan SELECT | Waktu | Actual rows | Catatan |
|---|---:|---:|---|
| Existing query |2.370s|34268|baseline metadata hash |
| Force existing object/id index, same ID order |2.446s|34268|filesort tetap |
| Force object/id index, order object_type,id |2.226s|34268|tanpa filesort; bukan solusi pengulangan |

Satu snapshot kebetulan memiliki digest sama pada dua ordering; jangan generalisasi atau mengganti cache schema/order tanpa tes. Tidak menambah index: sebelum DDL, ukur benefit menghapus repeated work. Covering index lebar menambah storage/write amplification dan belum dijustifikasi.

## Optimasi yang direncanakan

1. Snapshot-consistent row fingerprint dipakai bersama oleh display consumers dalam satu request/transaction; authorization/source publication/current allocation tetap diperiksa. Jangan memoize lintas transaksi atau worker job seumur proses. Test savepoint/rollback/request end/concurrent inserted rows wajib.
2. Jika target<3s belum tercapai, worker-prepared display model dengan cheap revision detection. Audit membuktikan definisi trigger no UPDATE/DELETE pada snapshots/rows; INSERT tetap mungkin. Karena itu **snapshot ID saja tidak cukup**. Validasi invariant trigger/runtime grants, source publication, row membership, code/account/currency revisions dan finance-state changes wajib sebelum memutuskan desain manifest/watermark. Full ordered row/payload authentication tetap di worker, tidak dihapus. Bukti invariant runtime yang belum lengkap menjadi gate desain B2, bukan asumsi.
3. Hindari recompute full summaries per poll; server paging existing tetap. Per-result audit lookup sebelumnya sudah dibatch; kali ini tidak mengklaim memperbaiki N+1yang sudah ditangani.

Database saat observasi:245366total snapshot rows,12snapshots; current lock waits0, slow logOFF. Privilege untuk detailed waits/transaction views ditolak. Tidak ada bukti current full-table scan semua245366rows; query utama memindai selected snapshot lewat index. Tidak ada perubahan query/index/DDL pada Phase A.
