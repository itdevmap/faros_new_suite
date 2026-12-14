# 04 — Bank-to-GL processing flow

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Alur final: GET → izin/source terkini → consistent display transaction → full ordered metadata digest sekali → current publication/finance/proof validation → existing encrypted projection. Bila valid, render hasil+freshness; bila cold, render pending dan dispatch existing unique display job setelah commit → worker full-verifies/builds/audits → bounded visible GET mengganti display/header. Tidak menjalankan matching ulang, sync SAP, approval atau financial allocation dari page read.

Prepared result mempunyai `prepared_at` tambahan; UI memisahkan waktu persiapan, waktu snapshot SAP dan jumlah baris. Unknown tidak menjadi nol. Hasil scope/versi lama tidak dijadikan current. Native selectors/pagination dan mint-green UI retained; [diagram final](../../architecture/FAROS_PERFORMANCE_RUNTIME.md), [desktop](../../evidence/faros-v2-performance/2026-12-12/implementation/browser/ready-desktop.png), [mobile](../../evidence/faros-v2-performance/2026-12-12/implementation/browser/ready-mobile.png).

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

## Existing flow dan relationship

```mermaid
flowchart TD
    GET[GET Bank-to-GL] --> AUTH[Session lock + active actor + global source + permissions]
    AUTH --> CTRL[BankReconciliationController.page]
    CTRL --> DETAIL[BankGlAnalysis.read]
    DETAIL --> LINES[Projection detailed lines]
    DETAIL --> CMP[displayComparison daily projection]
    CTRL --> OVER[BankBalanceOverview: four account projections]
    CTRL --> KPI[BankWorkspaceSummary: comparison projection]
    LINES --> META[Repeated full snapshot row-identity digest]
    CMP --> META
    OVER --> META
    KPI --> META
    META --> CACHE{Encrypted scoped cache ready?}
    CACHE -->|yes| PROOF[Signed source + approved statement + current final allocations]
    CACHE -->|no| JOB[Existing unique WarmBankWorkspaceProjection]
    JOB --> WORKER[Reconciliation worker: full source authentication + bounded cache + audit]
    WORKER --> CACHE
    PROOF --> VIEW[Read-only analysis + mint Blade]
    VIEW --> POLL[Bounded GET polling while pending]
    SAPREQ[Explicit GL opening request / post-sync scheduling] --> SAPJOB[Existing PrepareBankGlOpening on sap]
    SAPJOB --> SAP[Service Layer GET + Login/Logout exception]
    SAP --> SIDECAR[Encrypted signed historical opening proof]
    SIDECAR --> PROOF
```

Database relationship tetap sap_snapshots1→Nsap_snapshot_rows; approved_statement_snapshots→statement_transaction_links→bank_transactions; finalized FAROS allocations/cases/snapshots menjadi kapasitas/current residual. Sidecar opening proof terikat source/version/CompanyDB/snapshot/cutoff. Tidak ada schema/data dictionary baru.

Bank-to-GL GET tidak menjalankan candidate discovery/matching atau full SAP sync. Ia tetap sinkron menjalankan row metadata hashing, source/signature checks, statement validation, final-allocation verification, gross/daily/residual/reason aggregation, overview dan render. Cold projection sudah deferBuild ke job existing; ready-cache path masih berat.

## Proposed lightweight request

Authorize/current source → cheap evidence-revision check → ready prepared display atau honest pending/error/freshness → controlled existing unique preparation → worker publish encrypted/signed display → status/GET refresh. B1mengurangi duplicate checks dalam consistent transaction; ukur ulang sebelum B2memindahkan remaining expensive aggregation. Tidak menjadikan cache otoritas draft/approval/capacity.

Last valid display hanya boleh dipakai jika masih diizinkan, seluruh namespace cocok, dan freshness jelas. Revoked permission, invalid signature atau source changed tidak boleh menampilkan nominal lama sebagai current. Missing value tetap null; tidak mengarang saldo nol.

## Frontend audit dan guide

bank-gl-analysis.js: mount guard, max20GET, delay3s,15stimeout, source revision/detached checks, pagehide abort; operations-v3 menahan summary polling ketika GLpending. Ini mencegah satu pola duplicate polling, bukan bukti semua request browser bebas duplikasi.

bank-summary-refresh.js: max30/delay2s/15stimeout, satu running flag. bank-gl-opening.js: sampai300/delay3s, stop/reload saat completed/failed, tanpa request timeout/AbortController/source-revision/visibility guard eksplisit. Remount status element ketika GL refresh dapat memulai poll baru. Potensi overlapping/in-flight stale responses perlu browser verification; belum dinyatakan terjadi aktual.

Rencana: visibility-aware pause/resume, abort saat detach/source/navigation, bounded retry/backoff, satu owner per section/scope, stop terminal, tanpa replay financial POST. Tampilkan status/prepared_at/source sync time/counts/failed reason berdasarkan bukti existing; jangan menyatukan status SAP freshness dan display readiness. User dapat memakai retry display saat koneksi/worker kembali; tidak perlu re-upload/approve untuk memperbaiki render lambat.

Revision note15:57UTC: bank-summary-refresh.js berubah paralel menjadi30s request timeout, selain perubahan Controller/WorkspaceSummary yang dicatat di01. Task Phase A ini tidak mengubahnya. Deskripsi15s di atas merekam versi audit awal, bukan versi terbaru. Timeout lebih panjang sendiri tidak mengurangi scan/aggregation cost; B4tetap perlu rebase dan bukti request lifecycle sebelum diimplementasikan.
