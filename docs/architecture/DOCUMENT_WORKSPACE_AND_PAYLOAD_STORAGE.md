# Prepared document workspaces and lossless evidence versions

User-authorized maintenance14December2026; phase/gates unchanged. Source amount/settlement/approval engines remain canonical. No SAP business writes or financial/history deletion.

```mermaid
flowchart LR
    Request[Authorized source + filters + page] --> Identity[Permission/source/workflow digests + append-only DB generations]
    Identity --> Cache[Encrypted compressed UI result]
    Identity --> Worker[Original full AR/AP workspace verification in read worker]
    Worker --> DTO[Run UI metadata + verified summary/page/details]
    DTO --> Cache
    Cache --> UI[AR/AP existing operational views]
    UI --> Original[Original revalidation for all financial actions]
    SAP[SAP snapshot row identity/version hash] --> Ref[Legacy encrypted payload OR shared version reference]
    Ref --> Version[Immutable source-scoped compressed encrypted payload]
    Version --> Reader[Original canonical proof/financial reader]
    Old[Eligible old unpinned analysis] --> Archive[Lossless payload representation transition]
    Archive --> Version
```

DocumentWorkspaceDisplay caches only verified UI data. DB triggers invalidate the owning parent source for inserted children, including malformed child namespaces, and every payload representation update. Generations are append-only (no update/delete), preventing a forged epoch reset from reusing cached data. Original immutable index/source fields cannot update or delete. Actual run verification, complete indices, workflow/case proofs and audit authentication execute in worker. Mutation endpoints use original verifiers, never UI cache. SHA256 scope binds runtime DB host/port/name/environment, actor/current permissions, normalized filters/search/pages/tab, source records, signed workflow/run identities, generations, domain code/config. Failed/corrupt/missing scope never becomes zero or a synchronous heavy fallback. Search/job inputs and page results encrypted. Polling is private no-store GET, bounded, abortable on source/navigation changes. Freshness15minutes, physical retention24hours for the identical current scope only. Same-proof expiry retains data/timestamp during async refresh or failure; age>24h rejected. No old-scope fallback. Retained full pages offer manual reload after refresh, preserving unsaved inputs.

DocumentRunDisplay is deliberately a UI DTO, not ArAnalysisRun/ApAnalysisRun: identity plus already verified GL coverage and original authenticated AR automatic-review status. It omits full manifests/portfolio payloads duplicated in every page. Financial methods cannot accept it. View adapters for AR automatic status/detail retain legacy model support. Serialized cache is gzip then encrypted;8MiB compressed/32MiB expanded guard. Worker models, paginator and source filters persist across cached reads; originals remain stored and verified.

Schema additions (no financial column/table drop/rename):

| Table | Key and data |
|---|---|
| evidence_payload_versions | id=SHA256(scope_hash:payload_hash); unique(scope_hash,payload_hash); exact JSON byte hash/size; gzip then encrypted/base64 payload; timestamp. Source scope includes company/source/environment/CompanyDB/module/object identity. Immutable UPDATE/DELETE triggers. |
| evidence_payload_transitions | PK(table_name,entity_id), original ciphertext SHA256, FK payload_version_id RESTRICT, timestamp. Immutable. Registers exact old representation before transition. |
| evidence_read_generations | append-only monotonic id, parent source ID/module, indexed(source,module,id). Native INSERT and representation UPDATE triggers generate entries; no delete/update. |

Existing sap_snapshot_rows.payload/ar_document_results.payload/ap_document_results.payload accept legacy ciphertext or FAROS:EPV1:<64hex>. Existing FK/identity/index/hash/signature columns unchanged. Original UPDATE guards now permit only exact original-cipher-hash registered pointer transitions while every other column is NULL-safe identical; arbitrary UPDATE/DELETE remain refused. Original financial readers resolve payload and recheck original hashes/signatures. Forged references/missing/corrupt compressed bytes/foreign namespace fail closed. Bounded preload avoids a blob SELECT for every row in existing lazy-by-ID batches.

Maintenance validates each original payload hash, creates/verifies persisted compressed versions in batches, registers exact transitions and updates pointers in one transaction; rereads and validates all rows before commit. Audit is appended after batch commit (no audit-stream lock through whole source scan). Checkpoint is advanced after committed batch; replay skips already converted rows. No complete source/approval is re-signed or implicitly promoted. Retention keeps latest source/cutoff/currency runs and all case/claim/task pins, archives only older eligible payloads. No records are deleted. Transition generations deliberately invalidate display during conversion; final warm occurs after backfill.

Resource profile: pool128->256MiB with measured headroom; no increased read worker count/heap, low-memory start fence, atomic bounded256MiB maintenance, no active financial-job kill. Binary logging stays on; session-only MINIMAL representation logging on dedicated CLI setup connection, runtime grants unchanged. After compaction and new headroom measurements, only the small reference table was rebuilt online (INPLACE/LOCK=NONE;5second metadata lock limit). Exact full-row SHA256 and all triggers unchanged; no COPY/blocking fallback. Rollback uses preimages/owned hunks; keep the compatibility reader/schema if references exist, forward repair only. Existing trigger behavior is restored by down only when no references remain. Reverting code before restoring payload references is unsafe and expressly unsupported.

Focused tests/evidence/review: docs/reviews/PLATFORM_OPTIMIZATION_20261214.md and docs/evidence/platform-optimization/2026-12-14/. Runtime diagnostic/static renders are not business UAT or full13-company load certification. Canonical UAT unchanged.


Decoder guards use stored plaintext size plus conservative overhead: small references cannot bypass source/heap budgets. PDO/preload batches use stored compressed size separately from decoded-size headroom. Compaction admits at most8MiB input before payload loading. UI cache classes explicitly allowlisted, timestamps validated, cipher/compressed/expanded sizes bounded.

Canonical view access audit is preserved on prepared reads. The request temporarily uses a1second audit-lock wait and restores it; only lock contention routes a HMAC-authenticated read event to the original dashboard reader queue. The job is repeat-safe by event UUID and cannot execute any finance operation. Status-only polling does not append data-view events. Bootstrap versions operations-v3 import so the new poller is delivered on updated navigation/full load.

Publikasi snapshot SAP dan kandidat Matching Bank memasukkan baris dalam batch sampai 100 baris atau 4 MiB data mentah per batch. Baris tunggal mengikuti batas payload yang sudah berlaku. Publikasi snapshot tetap dilakukan dalam transaksi yang sama dengan hash dan audit. Kandidat Bank berbagi payload yang sama dalam lingkup perusahaan, sumber SAP, lingkungan, database SAP, dan identitas ekonomi. Setiap peringkat dan rujukan hasil Matching tetap tercatat tersendiri. Pembaca menerima ciphertext lama dan referensi baru. Jika tabel penyimpanan bersama belum siap, jalur batch menyimpan ciphertext lama.

Temuan menampung proyeksi SAP terverifikasi dalam cache terkompresi dan terenkripsi. Bukti snapshot dan hasil verifikasi analisis dapat dipakai kembali sampai 24 jam ketika identitas baris, namespace, versi sumber, dan kode masih sama. Pembacaan tetap memeriksa izin, publikasi, dan kecocokan bank yang aktif.

Perintah `php artisan faros:cache:prune-expired` menampilkan ukuran cache besar yang kedaluwarsa lebih dari 24 jam. `--apply` menghapus hanya berkas cache yang kembali lolos pemeriksaan umur, header, dan kunci berkas. Laravel Scheduler mendaftarkan pembersihan cache dan batch kompaksi SAP sebelum batch historis AR/AP. Saat menjalankan kompaksi manual, `--batches` membatasi jumlah iterasi dan setiap keluaran mencatat posisi `next` untuk melanjutkan. Kompaksi menunggu ruang disk dan memori sesuai batas yang sudah berlaku untuk maintenance.
