> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# AR document scan index — 20 November 2026

Continuation of approved AR Phase B. Migration `2026_11_20_090000_add_ar_document_run_scan_index.php` adds one nonunique index to the existing immutable read-model table. No columns, values, foreign keys, unique constraints, triggers or relationships change.

| Table | Index | Position | Column | Purpose |
|---|---|---:|---|---|
| ar_document_results | ar_doc_run_scan | 1 | ar_analysis_run_id | Restrict index-integrity scans to the signed analysis namespace |
| ar_document_results | ar_doc_run_scan | 2 | id | Existing UUID keyset pagination in bounded batches |

The index supports full per-request integrity checks; it does not replace HMAC/index/payload authentication or change historical cut-off, source freshness or authorization. MySQL may still select PRIMARY on some next-page plans. No FORCE INDEX or session optimizer override was introduced. Existing family/status/customer/date indexes remain.

Testing installed, removed and reinstalled this index using only its owned migration; document count remained25,114 at each step. The original runtime DDL attempt was denied with1142, proving runtime schema restrictions remain effective. The successful path reused the repository's existing guarded setup identity in that CLI process only. No runtime grants, stored credentials or configuration files changed. Both exact loopback schemas now have30 migrations/68 tables. No Production migration or deployment.

Evidence: `docs/evidence/pending-continuation/2026-11-20/index-testing.json`, `index-local.json`, `ar-query-plan-before.json`, `ar-query-plan.json`, and `ar-load/retry-05/results.json`. Query plan uses the new index for the first batch; some later batches retain PRIMARY. Same 15k/13-source/10-session workload passed60/60 requests: P95 fell from2.644s (service-only) to2.384s, aggregate13.845s to12.708s. Timing is an observed local run, not a controlled statistical guarantee or Production SLA.

Rollback removes only `ar_doc_run_scan` using this migration's `down()` through the guarded migrator. Confirm the exact database and migration scope; never use reset/fresh or rollback unrelated migrations. Dropping the index changes performance only and leaves immutable documents/history in place. The existing ERD and column dictionary in document12 remain authoritative.
