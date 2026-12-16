# Bank display, metadata index dan managed runtime

13 Desember 2026. Implementasi dalam scope B/C yang disetujui pengguna. [Hasil](../faros-v2/performance/10-performance-test-results.md), [regresi](../faros-v2/performance/11-regression-test-results.md), [manual](../guides/FAROS_PERFORMANCE_AND_WORKERS.md).

```mermaid
flowchart LR
    GET[Bank-to-GL / summary GET] --> ACL[Izin dan konteks sumber terkini]
    ACL --> TX[Consistent display transaction]
    TX --> HASH[Full ordered metadata digest sekali per scope]
    HASH --> VALID[Proof / source / cutoff / finance validation existing]
    VALID --> CACHE{Encrypted prepared projection valid?}
    CACHE -->|ya| VIEW[Render + freshness + pagination]
    CACHE -->|belum| PENDING[Render pending tanpa raw payload scan]
    PENDING --> JOB[Existing unique WarmBankWorkspaceProjection]
    JOB --> WORKER[Existing reconciliation worker]
    WORKER --> FULL[Full source validation / build / signed audit]
    FULL --> VIEW
    SUP[Exclusive supervisor + bounded restart] --> WORKER
    WORKER --> LEASE[Owner + attempt reservation renewal on activity]
    VIEW --> POLL[Bounded visible GET polling]
```

`BankDisplayReadScope` hanya hidup selama callback transaksi display. Full hash mempertahankan urutan id dan JSON kolom metadata original, bukan count/max stamp atau hash yang dipercaya lintas request. Publication context dan opening-proof reader dapat dipakai ulang dalam scope yang sama; model publication di-clone sebelum diberikan ke caller. Scope dibersihkan setelah callback/exception, rollback, query DML/DDL terpantau atau perubahan koneksi/level transaksi. Nested commit yang masih berada dalam transaksi pembaca tidak menghapus konsistensi. Pembaca berikutnya memeriksa seluruh row lagi, sehingga insert baru/source-version change/revocation tidak terlewat. Financial writers/default readers tetap menjalankan pemeriksaan original.

`WarmBankWorkspaceProjection` tetap satu engine display existing. Unique key mencakup environment/runtime host/port/database, account, snapshot, cutoff dan frozen projection scope lengkap (company/source/environment/CompanyDB, source/version, currency, full row digest, code). Actor diperiksa saat execute, tetapi tidak menggandakan unique scope untuk dua pengguna. `scopeVersion` opsional menjaga kompatibilitas payload job lama. Timeout nominal/cooperative display 480s, uniqueFor 900s, build lock 600s, tries 1; retry_after database 900s tidak dinaikkan. Cache terenkripsi full/lines, maksimum 8MiB dan umur 900s tetap. Cold read mengembalikan pending; tidak memakai stale projection dari scope lain. `prepared_at` merupakan metadata response tambahan, tidak masuk perhitungan finansial.

## Perubahan fisik / data dictionary

```mermaid
erDiagram
    sap_snapshots ||--o{ sap_snapshot_rows : contains_immutable_rows
    sap_sync_runs ||--o| sap_snapshots : publishes_atomically
    bank_accounts ||--o{ bank_transactions : contains
```

Tidak ada tabel, kolom, FK, field finansial atau relasi baru. Migration additive `2026_12_12_000002_index_bank_display_row_identity` menambah satu non-unique BTREE pada tabel existing:

| Objek | Definisi | Dampak |
| --- | --- | --- |
| `sap_rows_display_identity` | `(sap_snapshot_id,id,object_type,company_id,sap_data_source_id,environment,company_db,version_hash)` | Covering ordered metadata scan; MySQL `Using index`, tanpa filesort/payload lookup |
| `jobs.reserved_at` existing | Epoch detik renewal delivery aktif | Update hanya id + reserved_at sebelumnya + attempt yang sama lewat koneksi independen transaksi finance |
| `audit_events` existing | `bank.display_evidence_prepared`, `worker.restarted`, `worker.restart_exhausted`, engineering delivery | Signed append-only; tidak mengubah audit/approval lama |

Index bukan pengganti verifikasi isi. UPDATE/DELETE immutable snapshot/rows tetap ditolak trigger dan runtime user tidak mendapat DDL grants. Index diterapkan hanya pada schema loopback local/Testing yang diverifikasi, bukan server Production. `down()` hanya drop index milik migration; tidak menghapus row atau migration existing. Write/storage overhead harus diperiksa pada target volume sebelum deployment; seed Testing berhasil tidak sama dengan benchmark write sebelum/sesudah.

## Lifetime dan telemetry

Penjaga memakai lock eksklusif per runtime/database/kind, mempertahankan worker existing yang memegang lock, child command tetap, stop kooperatif, restart/backoff dan circuit lima crash/600s. Normal worker recycle 3600s/384MiB di bawah process limit 512MiB. Tidak ada queue engine baru atau daemon child yang disimpan dalam proses HTTP; launcher menjalankan penjaga detached.

`ManagedJobLease` memperbarui reservation hanya saat aktivitas DB/SAP nyata, minimal setiap 15s. Koneksi independen mencegah rollback transaksi finansial membatalkan lease. Kehilangan pemilik menandai delivery in-memory failed/deleted agar framework tidak menghapus atau me-release reservation penerus. Recovery queued SAP run lama mempertahankan delivery yang masih pending/fresh. Lease ini bukan checkpoint durable normal SAP sync dan bukan hard timeout Windows. Tidak ada klaim reboot/service manager Production atau live retry SAP outage.

Lease diperiksa juga **sebelum** query bisnis dieksekusi pada koneksi default. Kehilangan pemilik tetap menolak query berikutnya, termasuk catch/failure path handler; pemilik lama tidak dapat mengubah status milik penerus. Pemeriksaan setelah query tetap merekam aktivitas/durasi. Ini bukan preemption untuk statement tunggal yang hang di luar batas transport/query yang terpantau.

Request/fatal/job telemetry memakai allowlist scalar tanpa SQL/bind/raw URL/PII/secret. CompanyDB di-hash. File daily privat 0600/14hari dan cache maksimal 200 event; kegagalan telemetry tidak mengganti hasil bisnis. Fatal shutdown hook terdaftar sekali per proses dan melepas referensi request saat selesai; WeakReference test membuktikan request selesai tidak tertahan di long-running runner. Panel infrastruktur hanya untuk `sap.connection.manage`; pengguna lain tetap melalui `sap.view`/company guards existing, tidak menerima rincian company/account/run lintas scope. Matched/review counts tetap nullable bila job tidak mengukurnya; tidak menciptakan angka palsu.

Rollback: merge hanya contextual hunks dari preimages/owned.patch setelah cek current dirty tree; idle cooperative worker reload; index down milik task bila aman. Pertahankan antrean, audit, snapshot, approval, source dan semua perubahan pihak lain. Jangan restore seluruh file dari git atau membersihkan global cache/session.


<!-- BANK_WORKER_CONTROLS_20261214 -->
14 December 2026: user-requested in-app worker recovery delivered locally. Bank Matching now shows Status Proses Rekonsiliasi with Periksa Status and authorized Jalankan Proses/Aktifkan Penjaga. Existing bank.match.create plus account-company/source access required; readers see status only. GET never launches; POST CSRF/source revision/throttle6perminute and service ACL. Original managed supervisor/queues, exclusive mutex/lease, healthy and stale-held worker protection, active cooperative-stop retention, sanitized failure and requested/observed/skipped/failed audit. No arbitrary command/queue/PID/environment input or global runtime/job detail. Existing authorized jobs retain original actor/proof/capacity/approval rules. No finance engine, source, role/grant, SAP business write, schema or phase change;38existing migrations retained. Eight owned runtime files plus tests/helpers/docs; original Workbench logic unchanged.20unique tests/168assertions and60native Chrome component/controlled-fetch checks PASS; four actual/synthetic screenshots inspected. Actual authorized PMI account10 status200/running and idempotent start200/running audit skipped; live worker not stopped. Testing owned locks/mock launcher verify recovery, not business/live SAP UAT. Initial fixture HTTP-recording/throttle failures retained and corrected. Guide docs/guides/RECONCILIATION_WORKER_RECOVERY.md; architecture docs/architecture/RECONCILIATION_WORKER_CONTROL.md; review docs/reviews/BANK_WORKER_CONTROLS_20261214.md; evidence/preimages/manifest/contextual owned reverse patch docs/evidence/bank-worker-controls/2026-12-14. Preserve concurrent statement-upload/AR/AP/auth/storage work and immutable history. Rollback owned hunks only, do not stop healthy workers or delete jobs/finance/audit. UI available after Ctrl+F5; active stale locks/config failures still require administrator inspection. OS autostart not installed. Authorized maintenance, no repeated implementation approval pending.
<!-- /BANK_WORKER_CONTROLS_20261214 -->


<!-- DASHBOARD_LOAD_REPAIR_20261214 -->
14 December2026: authorized Dashboard1 latency repair / Dashboard2 diagnosis delivered locally. Default Monitoring warm3.432s before versus1.630-1.897s after; financial PREPARING12.923s before versus4.289s after, READY5.360s separately. Small controller/render samples, not browser TTFB/P95/Production load certification. Display version reuses existing parent-source immutable read generation, installed migration contracts, complete immutable signed identities, full mutable payload-byte hashes; original proof verification, source/cutoff/ACL/file/approval negatives retained. Runtime CRUD grants unchanged; no schema/new phase/SAP business write or financial approval.38 migrations retained.

Dashboard2 originally PREPARING/model null; signed preparation repeatedly SUPERSEDED. Data exists:10December cut-off,13IDR bank-statement balances,4VALID/9REVIEW,GL9/13 known;MAP4GLpending at observation. Values displayed21.44/21.45, temporarily absent again21.49, displayed again21.56. Intermittent version/cache availability is NOT repaired in this analysis-only scope. Controlled web/worker keys sometimes differed but stable repeats agreed; exact changing dependency remains unisolated, no permanent namespace fault asserted. Do not claim Dashboard2 stability or substitute zero. Proposed follow-up: isolate bank-statement readiness from GL progress and narrow dependency contract with all integrity/security negatives retained.

Impact only Dashboard1 monitoring/financial/native AR/AP and directly shared Dashboard2 reader regression.55unique tests/477assertions and28native Chrome checks passed; four masked actual captures, desktop Monitoring/mobile Dashboard2 inspected. Initial PHPUnit helper naming fatal retained and corrected before passing runs. Canonical business UAT unchanged. Runtime ownership DashboardDisplayVersion + new DashboardVersionGuards, focused new test, diagnostics and append-only docs. Preserve concurrent parsing/upload/Bank worker/security work. Review docs/reviews/DASHBOARD_LOAD_REPAIR_20261214.md; guide docs/guides/DASHBOARD_LOADING_AND_VALUES.md; evidence/preimages/manifest/owned.patch docs/evidence/dashboard-load-investigation/2026-12-14. Rollback owned hunks only; retain sources/queues/financial/audit/permissions, do not flush global cache or stop healthy workers. Existing authorized maintenance, no repeated phase approval gate.
<!-- /DASHBOARD_LOAD_REPAIR_20261214 -->
