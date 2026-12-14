# 07 — Implemented fixes and observability

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

| Scope | Final implementation | Relevant ownership |
| --- | --- | --- |
| B1 | Transaction-limited full digest and publication/proof reuse; additive covering index | BankDisplayReadScope,SnapshotEvidence,provider,Projection,Controller,migration |
| B2 | Existing unique display job scope across actors+source/code/version;480s budget/600s build/900s unique;freshness metadata | WarmBankWorkspaceProjection,Projection,BankGlAnalysis,Blade |
| B3 | Fixed-command exclusive detached supervisors, bounded restarts/cooperative stop, owner/attempt activity lease, safe stale recovery | ManagedWorkerSupervisor/Launcher/JobLease,console/runtime routes,SapClient,START |
| B4 | Shared GET poll lifecycle; hidden/detached/source/pagehide abort; bounded attempts/timeout/manual retry | display-poller,bank-gl-analysis,bank-summary-refresh,bank-gl-opening,sap-v3 |
| B5 | Request/fatal/job allowlist timing, bounded private metrics, authorized existing admin panel | RequestIdentifier,OperationalTelemetry,provider,SapWorkerControl,sap-worker Blade |

No new matching engine or financial arithmetic. B2 retains full next-request metadata verification rather than a cheap count/max trust stamp. B3 uses activity reservation renewal rather than aborting legitimate long SAP sync; durable checkpoint/OS hard timeout/reboot remain explicitly unverified. Exact changed files/hashes/contextual patch: implementation/owned-files.json and owned.patch in evidence. Rollback only owned contextual hunks, cooperative idle reload and owned-index down when safe; preserve all parallel work/history.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Status semua item: **PROPOSED, belum diterapkan**. Perubahan tidak berupa menaikkan timeout. [Gate dan ownership](09-implementation-plan.md).

| ID | Masalah / root cause | Perubahan konkret | Risiko / rollback |
|---|---|---|---|
| B1 | Seven identical metadata scans per page | Shared immutable-row fingerprint dalam satu consistent read scope; reuse projection/comparison bagi detail/header/overview tanpa mengubah arithmetic | Scope leakage/stale trust: limit transaction/request; preserve fresh authorization and source checks; rollback hanya owned hunks |
| B2 | Remaining aggregation/metadata cost dapat tetap melewati3s | Jika benchmark B1belum cukup, extend existing display worker/cache dengan prepared analysis/summary + cheap correctly invalidated revision check; existing job/status lifecycle, bukan engine baru | Finance changes/manual state/code/source/proof/row insert wajib invalidate; no old-as-current; revert consumer/cache schema, preserve evidence |
| B3 | Worker lifetime/retry lease dan Windows timeout gap | Detached bounded supervisor untuk reconciliation/SAP yang belum diawasi; cooperative stop; checkpoint/deadline actual untuk normal long sync; recovery terikat owner/source/run | Jangan kill active job atau menggandakan worker; OS startup installation ditinjau terpisah; rollback own service/config saat idle |
| B4 | Pollers memiliki lifecycle berbeda | Consolidate ownership existing pollers, visibility pause, abort source/detach/pagehide, timeout/backoff, stop terminal, compatible GET/status | Native navigation/session/source conflicts; rollback JS hunks; no POST replay |
| B5 | Fatal log tak terikat URL/timing; admin overview terbatas | Structured route timing + job lifecycle metrics, scoped read-only admin status pada panel existing | PII/performance overhead/access leakage; allowlist metadata/route name and bounded aggregation, no raw query/URI/binds; disable own metric hook |

B1saja bukan jaminan<3s: scan tunggal masih~2.3s dan biaya verifikasi/render lain ada. B1diukur dahulu; B2harus memenuhi keamanan row-membership sebelum meniadakan heavy web scan. Jika tidak dapat dibuktikan, fail closed/pending, bukan long-lived trusted cache.

## Kontrak observability B5

Request: server-generated request_id, route name/method/status, scope IDs/environment/CompanyDB hash, processing type, duration_ms/query_count/query_ms, pending/reason; fatal shutdown record hanya allowlisted scalar context. Tidak log query string, payload, email, bank account number, credentials, cookies atau SAP session ID.

Job: correlation_id/request_id/job_id/run_id/attempt, source/account/period/version/type, queued_at/reserved_at/started_at/completed_at, queue_wait_ms/duration/query_ms/sap_ms, processed/matched/review/failed counts yang tersedia, sanitized failure reason. Nilai yang tidak tersedia tetap null; tidak samakan analyzed dengan financially approved.

Admin: reuse SAP Worker/Bank status panels, enforce route/service/query permission dan company/source filters. Running/stopped/heartbeat, pending/reserved/failed counts, latest successful display/sync, bounded average/sample size dan slow endpoint list. Jangan full table scans tiap polling atau memperlihatkan scope perusahaan yang tidak diizinkan. Default nol hanya untuk count terukur; duration/freshness unknown tetap unknown.

Tidak menambah worker count pada laptop ini: resource snapshot awal~857MiB free dari7991MiB; single sample bukan OOM diagnosis. Concurrency/load policy ditetapkan setelah capacity measurement di isolated environment. Tidak install service, mengubah MySQL slowlog atau memperluas grants pada Phase A.
