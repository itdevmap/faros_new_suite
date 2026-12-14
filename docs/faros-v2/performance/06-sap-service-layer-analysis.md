# 06 — SAP Service Layer analysis

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Bank display still consumes local authenticated snapshots; no SAP business HTTP during render/benchmarks. SapClient gains duration/activity instrumentation around existing bounded transport; endpoint policy, GET-only business reads, Login/Logout exception, TLS/source binding, adaptive pagination/size/page/record/spool limits and atomic publication remain. No full-period sync-on-open, provider write or concurrency increase.

Focused tests verify transient503 retry, source change discarding results, invalid/oversized/duplicate/cutoff payload rejection, complete publication and prior snapshot preservation. SAP delay/outage tests use fake transport; no live outage/actual SAP latency claim. Windows owner lease mitigates re-reservation of active long sync but is not a new durable checkpoint or Linux600s timeout guarantee.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Sumber kode: SapClient,SapPolicy,SapSync,SapSnapshotBuffer,Sap{Ar,Ap,BankOpening}Collector,BankGlOpeningEvidence,routes/sap-runtime.php. Audit lokal memakai Http.preventStrayRequests/assertNothingSent; **0panggilan SAP baru**. Tidak memakai browser SAP atau HANA DML.

| Area | Existing | Keputusan |
|---|---|---|
| Bank-to-GL rendering | Published local snapshot + encrypted prepared cache/sidecar | Tidak menambahkan SAP call pada GET |
| Policy | Business GET whitelist; POST hanya Login/Logout | Pertahankan; PATCH/PUT/DELETE/business POST ditolak |
| Transport | connect5s/read30s; GET hingga3tries;429/502/503/504retry;100/200msbackoff | Bounded existing; Retry-After-aware backoff dapat dievaluasi jika throttling dibuktikan |
| Session | Login sekali per collection operation, reuse cookies, Logout finally | Tidak perlu session pool lintas sumber; jangan log cookies/tokens |
| Pagination | Local page_size100/max_pages2000/max_records100000; validated nextLink/origin/query, adaptive smaller pages on memory limit | Pertahankan bounded API, jangan parallelize tanpa capacity evidence |
| Buffer | Local512MiB encrypted spool; bounded per-response/memory | Bukan menaikkan PHP timeout; jangan naikkan limit lagi untuk diagnosis |
| Sync request | Source lock + idempotency key + no queued/running same source; afterCommit existing SyncSapPeriod | Tidak dispatch ulang pada page load |
| Publication | Short transaction publikasi seluruh rows/snapshot/audit; immutable completed evidence | Wajib atomic; tidak menampilkan partial sync sebagai completed |
| GL opening | Unique snapshot/run, scoped lock, signed checkpoint/sliced collector;explicit through date | Historical proof tetap berbeda dari full snapshot cutoff |

DB history menunjukkan latest completed source2annual34268rows/11objects1101s dan source3annual55549rows/11objects1696s. Source4belum punya completed run. Durasi ini mencakup semua collection/validation/publication, **bukan SAP API duration murni**; tidak menghitung throughput matching atau menjanjikan incremental feasibility.

Tidak ada per-call SAP timing/rate-limit metrics yang memadai untuk menyatakan API sebagai penyebab timeout halaman. Request body/credentials tidak dikumpulkan. Sumber1Testing dan2Production kebetulan memiliki CompanyDB hash sama; source_id/environment/version tetap wajib terpisah.

Usulan B3: actual deadline/checkpoint normal large sync sebelum retry_after, owner-bound lease/recovery dan resume tanpa partial snapshot/duplicates. Incremental sync hanya setelah cancellation/correction/dependency/open-item semantics dan source revision terbukti; bukan blanket replacement full-period retrieval. Tambahkan family-only transport timing dan source-scoped counters, tanpa raw URL/query/binds/CompanyDB plaintext atau customer fields. Biaya annual sync dan lifecycle worker ditangani terpisah dari optimasi Bank-to-GL GET.
