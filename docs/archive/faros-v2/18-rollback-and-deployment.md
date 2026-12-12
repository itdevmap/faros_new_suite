> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Migrasi additive diterapkan lokal/Testing; rollback retain history, Production tidak dideploy. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 18 — Rollback, deployment boundary and reviewer guide

## Current PHASE A changes

Only `docs/faros-v2/**` and appended task-owned entries in `docs/DECISION_LOG.md` / `docs/HANDOVER_LOG.md`. Full hash/path manifest: [changed-files](../../faros-v2/evidence/deliverable-files.json). No runtime/config/private credential/schema/migration/data/permission/UAT change or deployment. Before/after397-file source inventory and [comparison](../../faros-v2/evidence/source-comparison.json) cover the runtime/reference window; later concurrent changes are not owned by this task.

No new DB event was inserted for documentation. The repository decision/handover entries, original prompt copy, user-decisions record, read-only evidence, reproducible utilities and artifact hashes are the audit trail for this task. Evidence contains technical metadata/aggregate counts/hashes, not bank-account numbers, business payloads, customer PII, credentials or session material. Audit authenticity checks use existing app keys internally without printing them.

## Review in10minutes

1. Read [summary/audit](01-existing-system-audit.md) for current system, classification and P0 gaps.
2. Read [CSV behavior/invariant](04-csv-import-completeness.md), especially the1.000-row actual diagnostic and approval boundary.
3. Read [matching design](06-smart-matching-engine.md) and [workflow](08-bank-ar-ap-workflow.md):±7days, unique hard-eligible exact, provisional vs final, reservations, individual/batch.
4. Review [schema/ERD](03-multi-company-bank-architecture.md), [navigation](10-navigation-and-page-mapping.md) and [visual specification](09-green-premium-ui-specification.md); six-card master differs from existing four-card view and earlier screenshot evidence.
5. Review [scope16](16-implementation-scope.md), [benchmark14](14-performance-benchmark-plan.md), [plan15](15-regression-test-plan.md) and [execution17](17-test-execution-report.md). Choose written approval of concrete B1 when ready; no response is not approval.

Pilot remains SMA Testing with the existing October context/259 approved transactions, subject to rechecking evidence at execution. User need not reupload the existing CSV or reset account/source. Do not treat a blank/missing candidate, unknown AR/AP or held AP control as authority to force-match/approve.

## Documentation rollback

Read latest files/hashes first. Remove/revise only PHASE A-owned docs/evidence and exact appended log entries if requested; preserve previous business clarifications/history and other authors' later entries. No wholesale log restore, recursive shared workspace delete, DB rollback/reset or old source ZIP extraction over current app. If concurrent runtime files differ, report them and leave them untouched.

## Future implementation release / rollback plan (not executed)

Each B slice needs fresh explicit ownership, baseline, acceptance and rollback; additive migrations under separate migrator first in guarded Testing, backup/recovery review and targeted test evidence. Real financial source/backfill/status activation is a separate audited operation, not a migration side effect. Add proposed feature flags default off (`FAROS_V2_ROW_INVENTORY`, `FAROS_V2_MATCHING`, `FAROS_V2_COMMAND_CENTER`, `FAROS_V2_BATCH_ACTIONS`); these names do not exist in runtime today. Server checks flags; disabled UI alone is insufficient.

Rollout sequence: inventory shadow/read-only consistency → verified source contracts/read models → recommendation-only → reservation-aware draft paths → explicitly enabled eligible auto-match → review/approval/batch → affected consumers → measured regression/UAT. Never activate auto-match while old workers/manual entrypoints ignore reservation contracts. Retain original engine/final publisher and compatible readers while new models are introduced.

On defect: disable relevant flag/server action and stop/drain only the owned new queue safely; retain imports, reservations, run/result evidence and signed history. Do not release promises blindly or erase already published allocations. Determine lease/owner/current approval before audited release/recompute. Roll back owned application delta only after compatibility review; keep populated evidence tables readable rather than destructive down. Source version changes/stale permissions refuse pending actions. No rollback changes SAP because FAROS never posts business documents.

Production deployment is excluded and requires a separate review of runtime TLS/secret storage, MySQL privileges/immutable triggers, workers/scanner/OCR/provider availability, backups/restore, queue leases, monitoring, capacity and actual business UAT. This is a deployment plan, not deployment certification or a new approval request to configure finance tonight.
