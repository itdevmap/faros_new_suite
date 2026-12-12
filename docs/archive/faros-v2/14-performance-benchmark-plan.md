> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** 15k baseline dan final HTTP terukur tersedia, batas engine/runtime dicatat. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 14 — Performance and benchmark plan

User-estimated workload: variable **15.000 Bank transactions/month across accounts**, approximately **10 simultaneous users**, target **13 companies /60+ accounts**. These are planning inputs, not measured production limits. No benchmark executed in PHASE A. Current parser diagnostic is functional behavior only and reports no throughput certification.

## Bottlenecks observed in code / historical evidence

Current candidate page materializes/sorts all same-direction GL lines then array-slices; `glConsumed()` per candidate can query/authenticate allocations repeatedly. Every financial read streams/authenticates full snapshot before projecting, so repeated clicks/control analyses can be expensive. Source/account locks intentionally serialize capacity and may create contention. Authenticated same-session response locking means testing10 tabs of one session is not representative of10 independent users. SAP sync inserts snapshot rows inside atomic publication and caps objects at10k; no changed-document checkpoint exists.

Historical SMA delivery recorded ~74–78MiB CLI peaks, Bank read+prepare48.119s and multi-control AR/AP129.414s/187.153s under concurrent test load. These are **prior probes, not current benchmarks or SLA**, and indicate that <2s has not been established. Do not extrapolate linearly from259 bank transactions or disable integrity/read budgets to improve numbers.

## Proposed optimization order

1. Batch verified snapshot evaluation once per run/source/account; retain complete original integrity proof, then persist versioned candidate/results and serve paged reads.
2. Prefilter exact namespace/GL/currency/direction/date ±7 and residual before scoring/group search. SQL indexes from actual EXPLAIN, not blindly every column; encrypted evidence stays encrypted.
3. Aggregate authenticated approved consumption/reservations by economic key in bounded batches to remove per-row N+1 work; mutation still rechecks under locks.
4. Idempotent queue chunks with per-company failure isolation/leases/progress and controlled retries; no SAP request per row or full sync on page open.
5. If still needed, design a signed immutable materialized projection/manifest with full generation validation and equivalent read/mutation assurance. This optional schema extension requires a reviewed proof/invalidation contract, not cached trust flags or skipped raw-field tamper checks.
6. Verified incremental sync after metadata-supported update/cancel/watermark strategy and overlap reconciliation. Period/date checkpoint alone misses modifications to older documents; no fake incremental label.

## Controlled benchmark matrix

| Scenario | Dataset / concurrency | Required observation |
|---|---|---|
| Baseline interactive | 15k bank rows across13companies/60accounts, realistic uneven sources;10 independent sessions | First paged read, filtering, selected candidate, task queue, context switch; permitted scope only |
| Import | 1k valid;990+10bad; per-file10k bound; daily/monthly overlap | Inventory equality, progress/resume, peak RSS, duration, limits/refusal; no actual dummy data |
| Batch matching | 15k monthly plus2×/4× synthetic growth | Throughput, queue lag/retries, memory, candidate bounds and reason counts |
| Same resource collision |10 independent actors/workers target one bank/economic residual | At most available capacity; no duplicate final allocation, deadlock recovery/idempotent retry, lock waits |
| Mixed interactive actions | Scoped reads/filter/paging, candidate view, draft, review/approve in isolated Testing actors | Long-run job does not falsely claim UI success; correct role/stage, safe partial batches |
| Large SAP payload / consumers | Existing-sized134MB encrypted synthetic contract plus large single row | Bank/AR/AP and changed Reports/WC/Holding consumers; bounded RSS or explicit rejection, full integrity retained |
| Failure and recovery | SAP unavailable/timeout, source revoked, worker killed, repeated request | Per-company isolation; no half-final result; controlled backoff/new attempt; audit and status truth |
| Extreme single file / history |100k rows or multi-year request outside caps | Explicit safe limit status with original source retained; **not** a100k ingestion-pass claim |

Use isolated Testing schema/explicit synthetic source contracts; no data/roles in local financial tables. Current Testing DB retains earlier testers' history: never reset it; create uniquely owned fixtures and retire safely, retain audit. Prefer dedicated approved benchmark instance. No worker/scanner outage fault injection in shared live runtime.

## Proposed targets, to verify and review

Reuse existing architecture targets: cached tab P95<300ms, first paged table P95<2s under declared test hardware. Long parsing/matching is queued with real progress; set batch throughput/time target only after measured baseline and hardware profile. Record P50/P95/P99, request/job duration, RSS PHP/web/worker, SQL count/time/EXPLAIN, lock waits/deadlocks/retries, provider calls/error rates, correctness and coverage together. CLI memory/CPU/disk/MySQL settings/process counts and cold/warm states belong to evidence. Never report response percentiles from a single run or omit failed/time-out samples.
