# 08 — Dependency impact matrix

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Focused implementation/regression covers Bank-to-GL/header/company overview; shared Matching/manual/partial/capacity/approval; SAP sync/opening/workers; AR/AP source readers; intake/scan/parse integrity; Working Capital bank/source/cutoff; session/global source; admin authorization and snapshot read budget. [Final ledger](11-regression-test-results.md) and machine summary enumerate executed classes. No unrelated full application sweep and no canonical UAT edits.

Shared SnapshotEvidence/provider/telemetry affect cross-module reads and queues; therefore the dependency suites were actually run, not inferred from UI. Financial state and security grants on local actual data have full-row fingerprints identical across 12 tracked tables. Synthetic Testing fixture history is retained but identities retired; it is not actual SAP/business UAT. External Production, boot service and larger concurrent load remain separate.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Menu yang diubah pada Phase A: **tidak ada**. Tabel ini scope implementasi yang dimintakan persetujuan; difokuskan pada dependency konkret.

| Menu/komponen | Hubungan konkret | Verifikasi setelah perubahan terkait |
|---|---|---|
| Bank-to-GL/detail/filter/paging | Primary controller/projection/comparison/read model | Ready/cold/pending/failure/retry, exact Decimal/daily/gross/residual/reasons, cutoff/source freshness |
| Bank header/company overview | Repeated consumers same metadata/comparison | Same statement/cutoff/native currency, unmapped/shared COA, unknown opening, consistent totals |
| Bank Matching/candidates/manual/partial | Shared display projection, allocation integrity/state | No duplicate candidates/allocation, manual hold/reject/review retained, revoked permission, concurrent source changes |
| Approval/finalized snapshots | Current final capacity bound to signed cases/snapshots | Retry cannot finalize/change approved record; actor separation/idempotency/double counting negatives |
| SAP Sync/GL opening/Worker | Worker lifecycle/lease/source proof/collectors | Real queue consumption, failure/resume/restart, unavailable/slow fake API, readonly policy, atomic publication |
| AR/AP | Shared SnapshotEvidence/SAP worker and queued analysis | Focused source/cutoff/publication validity + exact native results if shared reader/lifecycle changes; no blanket scoring refactor |
| Rekening Koran/OCR | Shared queue DB and intake supervisor reference | Intake/parse liveness, supervised restart isolation, signed scan/parse/approval retained; no parser rewrite |
| Working Capital | Reads bank opening/balance/current allocation/source and approved planning | Focused cutoff/unknown/currency/approved budget/capacity invariants; no funding/forecast business changes |
| Global Source/Session | Middleware locks/revision guards, common poll navigation | Same-session serialize/recover, independent sessions for cross-source parallel, old revision409/403, no POST replay |
| Administration monitoring | Existing permissions + proposed B5 | Per-company scope, deny forged query/POST, no sensitive telemetry/worker commands |

Pengguna meminta regression Bank/AR/AP/OCR/SAP/WorkingCapital/Snapshot; rencana mencakup smoke/negative paths dari dependency ini. Perubahan yang tidak menyentuh reader/worker bersama tidak otomatis memerlukan seluruh test suite setiap modul. Expand berdasarkan kegagalan/dependency yang dibuktikan, bukan full application sweep default.

Source isolation wajib mencakup company_id,sap_data_source_id,environment,CompanyDB,currency,version,period/account. Test13companies/60+accounts memakai fixture isolated Testing, bukan memutasi production-labelled finance. Canonical business UAT tidak diubah oleh technical fixtures.
