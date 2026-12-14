# 10 — Performance test results

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

| Workload | Before | Final actual | Evidence / scope |
| --- | --- | --- | --- |
| Exact account3/source2 read |29.040s and28.716s, two samples |30ready reads p95 **1.124s**, median 0.909s, min 0.700s, max 1.263s | [benchmark-173008.json](../../evidence/faros-v2-performance/2026-12-12/implementation/benchmark-173008.json); local controller+Blade, not HTTP |
| Metadata |7×34268row visits/request; scan2.370s |1full scan/ready read; isolated0.198s; exact digest preserved | [EXPLAIN/digest](../../evidence/faros-v2-performance/2026-12-12/implementation/metadata-probe-160742.json) |
| SQL / raw / memory |407/515SQL,0raw,42MiB baseline |298SQL/read,0raw,46MiB peak in30-read process | Same scope; no query/bind payload in evidence |
| Cold actual read |Not measured separately before |0.864s,pending,0raw queries | [cold](../../evidence/faros-v2-performance/2026-12-12/implementation/benchmark-170047.json); cache build measured separately |
| Native authenticated ready GET |No before HTTP benchmark |30×HTTP200;p95 **526.4ms**, no timeout | [browser/results](../../evidence/faros-v2-performance/2026-12-12/implementation/browser/results.json), synthetic Testing |
| Two independent concurrent sessions |Not measured before |411.6ms, 778ms;both200/ready | Two users only; single CLI web server can serialize requests |
| Actual database display job after selected retry |Not measured before |0.770s;queue consumed,signed proof | Own Testing queue; worker failure/UUID retry preserved |
| Scale read |Actual local only4companies/15accounts |13companies/60accounts/15002canonical rows;all60readers verified;30paging reads p95 **1.025s** | [scale/results](../../evidence/faros-v2-performance/2026-12-12/implementation/scale/results.json);synthetic/single CLI reader |
| Matching throughput sample |No comparable baseline |250rows/15.445s = **16.186rows/s** | [matching-results](../../evidence/faros-v2-performance/2026-12-12/implementation/scale/matching-results.json);one owned account/direct existing engine,no final allocation |

Nearest-rank p95=ceil(.95*n); all30 raw samples retained. Two pre-fix samples do not define a baseline p95. Full financial analysis hash matches `a41be96d…a09` after removing only additive prepared_at; company overview hash matches `8e16da2c…a9d`. Full-row hashes for12local source/finance/security tables unchanged. No actual SAP HTTP in diagnostic/load scripts.

Target <3s achieved for these measured local/synthetic ready workloads, not a Production SLA. Actual local preparation observed27.544s/3188GLlines,1squeuewait,0SAPms; [job telemetry](../../evidence/faros-v2-performance/2026-12-12/implementation/actual-display-job-telemetry.json). This heavy preparation stays in the worker. Older event has null producer scope fields; final native check proves enriched company/source/hash/period on the current job. Queue-wait precision is one second because database timestamps are integer epoch seconds. Windows PHP8.5.10/MySQL8.4.3 localhost; focused Testing suites were active on the same host during actual controller reads. No5/10-user capacity or live SAP outage benchmark; no isolated index write delta. Direct matching sample is not actual queue throughput. Initial native attempt failed on timestamp string formatting (fixed), intermediate reuse assertion failed on nested-commit invalidation (fixed), one overlapping own test process interrupted and CDP context invocation failed (fixed); failed artifacts retained, not counted as passes.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

**Belum ada hasil sesudah perbaikan.** Phase A mengukur baseline; Phase C menunggu implementasi terotorisasi. Target desain p95read<3s belum tercapai/belum dibuktikan dan environment load test belum disepakati.

| Measurement | Actual | Evidence / limitation |
|---|---|---|
| Exact Bank-to-GL controller+Blade sample1 |29.040s;407SQL;14.373sSQL;42MiB;ready | profile-154056.json; excludes middleware/network; diagnostic overhead |
| Exact same scope sample2 |28.716s;515SQL;20.227sSQL;42MiB;ready | Later profile in same evidence directory; not afterfix; no code pinning before initial sample |
| Analysis content | Same SHA256 a41be96d…a09 | Full hashes in JSON; matching/overview output equality only, not full finance DB preservation |
| Company overview content | Same SHA2568e16da2c…a9d | Same limitation |
| Raw source payload reads |0each | Navigation still scans metadata |
| Metadata selected snapshot |34268rows;7scans;~2.2–2.45s isolated scan |239876metadata row visits; firstprofile13.559sSQL in these7queries |
| HTTP /up |200/0.656s | Single unauth health sample; not Bank page |
| Queue depth |0;workershealthy | Queue wait/job duration for new dispatched work not measured |
| Historical sync duration |1101s and1696s | DB timestamps, not isolated SAP API timing or matching throughput |
| Error count | Fatal30/60s entries retained in runtime JSON | Not attributable to exact endpoint; not a controlled benchmark error rate |

## Phase C design — not executed

Use an agreed isolated environment, fixed source/statement/finance revision and code manifest. Record OS/CPU/RAM/disk/PHP/MySQL/worker settings, browser/version/network, warm/cold cache state and active load. Separate browser initial navigation, filter/paging/read API, processing status API, queue wait, worker build/throughput and SAP transport duration. Preserve failed/timeout samples; no selective best-run reporting.

Minimum30measured authenticated reads per ready/cold workload after explicit warmup, plus repeated filter/paging; report all samples,min/median/p95/max,error count,SQLcount/time,source scan count,payload/memory. p95method=nearest-rank ceil(.95*n). Cold request should return pending promptly; background work measured separately. Cache preparation time must not be included as page wait or falsely omitted from job metrics.

Concurrency: separate authenticated sessions same scope and cross-company scopes, controlled1/3/5users then agreed target; prove unique preparation/analysis equality and no finance changes.13companies/60+accounts and thousandsbankrows synthetic isolated Testing with provenance. Local actual dataset4companies/15accounts/435bankrows cannot certify these scale targets. Host free-memory headroom and active user workload must be safe before starting load. No performance test intentionally delays or stops live SAP/DB/worker.

Potential afterfix comparison requires same financial state,source hash,code manifest and supported cache state; if concurrent user changes occur, report separately/rebaseline. A target miss is FAIL, environment prerequisite unavailable is BLOCKED, unexecuted is NOT_RUN. No SLA/Production readiness inferred from synthetic pass.

Current provenance limitation: dua runtime source files berubah paralel setelah profil kedua (Controller/WorkspaceSummary), dan queue beralih dari idle menjadi satu display job reserved15:54UTC. Snapshot/profile hashes dipertahankan, perubahan tidak ditimpa. Tidak mengklaim benchmark sebelum/sesudah perubahan tersebut. Baseline versi terkini dan finance hashes baru wajib sebelum Phase B.
