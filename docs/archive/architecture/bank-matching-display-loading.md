> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank Matching display loading

<!-- PERFORMANCE_RUNTIME_20261213 -->
13 December 2026 update: the historical 120s/180s job settings below are superseded by 480s display budget/timeout, 900s unique scope and 600s build lock. Uniqueness is shared across actors while execute-time authorization remains mandatory. One consistent display read reuses a full ordered metadata digest/publication proof; every next request verifies again. New additive covering index, signed worker lifecycle, bounded visibility polling and telemetry are specified in [FAROS_PERFORMANCE_RUNTIME](FAROS_PERFORMANCE_RUNTIME.md). Existing financial readers/approval checks remain. [Manual](../guides/FAROS_PERFORMANCE_AND_WORKERS.md).
<!-- /PERFORMANCE_RUNTIME_20261213 -->

22 November 2026. Perbaikan hanya pembacaan Matching dan dependency bukti/audit yang terbukti terkait. Engine matching, policy otomatis, reference exception, approval, nilai keuangan dan riwayat tidak diganti.

```mermaid
flowchart LR
    G[GET Matching] --> A[Hak akses dan konteks sumber terkini]
    A --> T[Daftar dan status terverifikasi]
    A --> C{Cache display sah tersedia?}
    C -->|ya| V[Selisih dan katalog terverifikasi]
    C -->|belum| P[Status pending tanpa nominal buatan]
    P --> J[Unique display job pada worker existing]
    J --> F[Full source hash dan setiap row diverifikasi]
    F --> E[Cache terenkripsi terikat sumber, identitas row, kode dan cutoff]
    E --> R[Polling GET terbatas dengan source revision]
    R --> V
    V --> D[Draft dan approval tetap memakai validasi finansial original]
```

`BankWorkspaceProjection.read(..., deferBuild: true)` tidak menjalankan cold build pada web request. Caller lama/default tetap synchronous. Hanya Matching/endpoint display menggunakan mode async yang dikonfigurasi. Cache tetap berumur maksimal 900 detik; setiap read memeriksa izin, source version/status, company/environment/CompanyDB, cutoff, publication proof dan seluruh identitas/version hash row. Tidak ada cache masa berlaku diperpanjang, trust cache finansial, source refresh atau SAP call.

`WarmBankWorkspaceProjection` melakukan read penuh dengan actor/context yang diperiksa ulang saat eksekusi. ShouldBeUnique memakai file store, namespace runtime/database/actor/account/snapshot/cutoff, uniqueFor 180 detik; build lock existing mencegah build paralel. Timeout job 120 detik, tries 1; database queue retry_after existing 900 detik tetap. Job tidak menulis tabel rekonsiliasi, hanya cache dan signed preparation audit; exception disanitasi sebelum failed-job storage. Ketiadaan worker tidak menghasilkan nominal/approval palsu; UI berhenti retry dan memberi tindakan pemulihan. Queue sync tidak dipakai sebagai jalan pintas.

GET `/bank/workspace-summary` merupakan refresh ringkasan, memakai akses rekening/snapshot scoped dan source revision middleware existing. GET katalog/POST pencarian read-only mengembalikan HTTP202 + Retry-After ketika persiapan diperlukan. Pencarian tetap melalui body agar nomor dokumen/partner tidak masuk URL. Polling dibatasi, tidak memutar ulang tindakan finansial, dan respons dari halaman/revision lama dibuang.

Audit `append` mengambil shared FK actor/company sebelum stream lock untuk mengikuti urutan financial owner → audit stream. Event hash/head/current-read/full verification dan retries existing tetap utuh. `BankReferenceException.verify` mengautentikasi bukti historis immutable tanpa X lock; `current(true)` dan `assertCurrent` tetap memakai current reads/stream lock untuk serialisasi perubahan kebijakan saat transaksi finansial. Tidak ada pelemahan revocation atau pemeriksaan signature.

Kapasitas Bank menggunakan lookup payload authenticated yang hanya hidup dalam satu pemanggilan batch. Semua alokasi tetap dicocokkan amount/source/currency/identity dan snapshot/case/audit; nominal tidak dijumlahkan tanpa bukti. JSON key tuple mempertahankan identitas bertipe dan semantik first matching entry original. Tidak ada perubahan arithmetic atau penggunaan ulang kapasitas lintas request.

## Perubahan fisik dan kamus data

Relasi ERD tetap: `sap_snapshots (1) → (N) sap_snapshot_rows`. Tidak ada tabel/kolom/foreign key baru, tidak ada perubahan payload bisnis.

| Objek | Perubahan | Tujuan |
| --- | --- | --- |
| sap_snapshot_rows | Non-unique BTREE `sap_rows_snapshot_object_id(sap_snapshot_id, object_type, id)` | Range scan snapshot/family dengan urutan id tetap, tanpa menelusuri payload snapshot sebelumnya |
| migrations | Satu additive migration `2026_11_22_120000_index_sap_snapshot_object_scan` | Up tambah index, down hapus index milik task saja |
| Existing jobs | Payload job display berisi actorId/accountId/snapshotId/cutoff | Referensi identitas, tanpa password/token/provider payload |
| Existing audit_events | `bank.display_evidence_prepared` | Source id dan jumlah baris bank, tanpa PII |

`SnapshotEvidence` mengambil SUM/MAX ukuran terenkripsi per object dalam satu scan metadata; batas memori keseluruhan/per-row/per-projection tetap dihitung dari data yang sama. Jika index tersedia pada MySQL, scan berurutan memakai hint composite tersebut untuk menghindari prefer_ordering_index memilih PRIMARY yang salah. Legacy schema/non-MySQL tidak menggunakan hint. Seluruh ordered raw content hash, hash/namespace setiap row, coverage, freshness dan signed source proof tetap diperiksa. Index tidak pernah digunakan sebagai pengganti validasi.

Installer dibatasi schema loopback local/Testing dan hanya migration ini; tidak mengubah runtime grants. Rollback source harus berdasarkan hash terkini/preimages. Index down hanya milik task, tidak menghapus source row, financial/audit history atau migration lama. Jangan membersihkan global cache/session atau force-unlock worker.


## Bank-to-GL extension - 12 December 2026

The same bounded authenticated projection now includes a `:lines` encrypted sibling with only detailed GL lines, empty payments/documents/partners, the same scope and verified_at, and the same900second upper age. This supports Bank-to-GL without requiring a full document catalog under8MiB. All source identity/version/row hashes/code/currency/permission guards remain. Cold Bank-to-GL navigation and its KPI summary defer rebuilding to the existing unique display job; no synchronous raw-source scan in that web path when async display is enabled. No table/index/financial JSON changes; no extension to approval trust.

Bank-to-GL uses bounded GET refresh for the display section and header summary, retaining account/snapshot/cutoff and source revision, stopping on navigation/source change/error and exposing retry. Matching result evidence can be passed as a latest raw audit record fetched within the current read transaction; event action/entity/checksum and full signature are authenticated per record. There is no cross-request trust cache or removed financial verification. Scoring/result/state/approval arithmetic unchanged. See ../reviews/BANK_GL_LATENCY_20261212.md for owned files and measurements.


##13December2026 - Large PMI bank catalog

Read [BANK_SNAPSHOT_CAPACITY](BANK_SNAPSHOT_CAPACITY.md). Bank-only header retention leaves general AR/AP detail unchanged and still authenticates the entire raw source. Lossless shared-column catalog cache preserves exact rows under the existing8MiB cap; decode validates shape. The existing unique preparation job now carries requested projection kind, legacy defaultdocuments, to reuse bounded companions when full payload cannot be cached. Browser transport20s and visible overall preparation10min are separate; hidden tabs pause and selected allocations survive retry. No schema/financial policy change.
