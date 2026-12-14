# 12 — Production deployment gate

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Local implementation and C results are complete; this document is a **deployment review gate**, not authority to deploy. No external Production server change occurred. Applied only local/Testing additive index; source named Production in local URL does not change this boundary.

- [x] User-approved B/C scope implemented; focused functional/security/finance negatives and native UI checks passed with retained evidence.
- [x] Local ready-read target demonstrated; exact result hashes and12tracked table fingerprints unchanged.
- [x] Additive index EXPLAIN/size and Testing owned-index down/up verified; migration history retained.
- [x] Local worker supervision, real job retry, activity lease and cooperative reload verified; private allowlist monitoring/permissions verified.
- [ ] Explicit Production deployment authorization, target OS/web stack and owner/window.
- [ ] Target resource/storage/write-throughput/DDL-lock review and13company/60+account load at agreed concurrent user count.
- [ ] Boot service/reboot recovery and active scheduler installation/verification; current laptop startup script is not an OS boot service.
- [ ] Target OS hard timeout/preemption or durable checkpoint policy for legitimate long SAP sync; Windows activity lease alone is not hard timeout.
- [ ] Consistent encrypted DB/archive/key/audit backup and restore drill under existing controls.
- [ ] Staged rollout/stop criteria/rollback ownership; live SAP read-only performance and business UAT signed off separately.

Rollback only owned contextual patch after current revision review; cooperative idle process stop/reload; drop only this additive index when safe. Never reset DB/queue/cache/session, delete failed history or revert source/approval/snapshot data. Monitoring is evidence of operation, not financial approval. Remaining boxes intentionally open; no new approval requested for already-completed local B/C.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

**PLAN ONLY. Jangan menjalankan checklist sebagai deployment sekarang.** Phase A tidak mengubah PHP/MySQL/service settings. Production-labelled SAP source pada aplikasi lokal bukan izin deployment server Production.

- [ ] Persetujuan tertulis scope Phase B, lalu Phase C results reviewed; separate explicit Production deployment approval.
- [ ] Target OS/web stack/services/scheduler/backup owner dan rollback window teridentifikasi. Laravel development server bukan target concurrent Production serving; pilih konfigurasi sesuai environment setelah resource review, bukan menambah process sekarang.
- [ ] Semua focused tests/negative source/permission/cutoff/signature/capacity/doublecounting/manual/approval/retry lulus dengan evidence. Tidak ada unacknowledged FAIL/BLOCKED;13company/60+account scale dipisahkan dari business UAT nyata.
- [ ] Readp95<3s pada environment/load yang disetujui; raw samples,errorrate,queuewait/jobduration/SAPtiming/memory retained. Jika gagal, jangan menyatakan target tercapai.
- [ ] Immutable source row/update/delete/insert invariants dan runtime grants diverifikasi sebelum B2manifest optimization; cache trust tidak melewati finance validation.
- [ ] Source namespace lengkap; current/last-valid freshness clearly labeled. Missing data null; approvals/snapshots tidak ditulis ulang; current manual decisions dipertahankan.
- [ ] Worker deadline benar-benar bekerja pada target OS; timeout<retry_after margin memadai; unique/build/execution lease valid sepanjang job. Normal sync duration aktual yang>900s diatasi dengan bounded resume, bukan hanya menaikkan retry_after.
- [ ] Worker manager scoped/exclusive/restart/backoff/cooperative stop; startup setelah reboot diuji; scheduler aktif dibuktikan, recovery tidak menyentuh healthy active jobs. Tidak ada duplicate engine/worker atau queue:retry all.
- [ ] Jika index dibutuhkan: additive migration terpisah, EXPLAIN/cardinality/write/storage impact dan rollback diuji pada Testing. Phase A tidak mengusulkan DDL tanpa benchmark.
- [ ] Backup DB + immutable audits + APP_KEY/historykeys + encrypted private source/opening archives konsisten; restore drill sesuai kontrol existing. Jangan copy secrets ke report.
- [ ] Structured logging allowlist/redaction/retention/permissions terverifikasi; slowlog hanya jika approved DBA, di lokasi privat tanpa sensitif query/binds dipublikasikan.
- [ ] UI Green Premium existing/desktop/mobile/accessibility retained; native filters/GETpoll/CSRFPOST/source revision/timeout recovery lulus; no replay financial POST.
- [ ] Before/after finance/source/security fingerprints dan final-allocation/case/snapshot signatures agree; concurrent user changes attributed explicitly.
- [ ] Staged rollout + health/slow endpoint/error/queue/failure monitoring, safe rollback owner dan stop criteria jelas.

Rollback: contextual owned source hunks/cache schema only after latest merge; stop/reload own managed worker cooperatively at idle, preserve existing queues/audits/source/finance/history. Disable only newly installed owned service/config if applicable. Never restore dirty whole files, delete snapshots/failed evidence, reset DB/cache/session globally or force-financial state back. Additive migration down only if safe and specifically reviewed; forward repair once data depends on it.

Handover Phase A:12requested documents + read-only helper/evidence. User approval requested for proposed B1–B5scope, not for SAP business posting or deployment. Remaining boundaries and test prerequisites in09–11.
