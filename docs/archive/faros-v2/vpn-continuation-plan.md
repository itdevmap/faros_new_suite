> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# VPN continuation — 19 November 2026 WIB

Authority: user reports VPN connected and requests all unfinished work. Existing written all-phase approval remains effective. One active work package: close external/readiness and measured performance gaps from B1–B8; no automatic Production deployment or SAP business writes.

Impact scope: SAP Connection/Sync → Bank Matching, AR/AP evidence → Dashboard/Command Center, Working Capital/Reports/Holding read consumers. Intake integrations are inspected/tested separately. Preserve canonical bank transactions and existing finance approvals. Technical tests do not certify business UAT.

Ownership: this plan, new `docs/faros-v2/evidence/vpn-continuation/` evidence and continuation guide/report/scripts/tests; narrow SAP metadata/evidence and monitoring changes only where fresh diagnostics establish a defect. Capture current hashes before edits and preserve other work. Git is unavailable in this workspace; use hash baseline and owned deltas.

Acceptance: retry real Testing metadata with existing encrypted credentials; validate actual returned source fields without exposing PII; establish exact remaining history/relationship gaps; correct demonstrated source-reader defects with negative tests; measure monitoring after targeted optimization; repeat full final-engine throughput if runtime permits; run available real scanner/OCR integrations without bypassing host antivirus; identify unconfigured Gmail dependencies; publish reproducible evidence, limitations, guide and handover. Real finance approval is left to the authorized human workflow. UAT IDs advance only with actual corresponding business evidence.

Migration impact: none planned. Recheck both schemas/current migrations before changes. If a schema addition is demonstrably required, document its data dictionary/ERD and use the existing guarded additive migrator only.

Rollback: restore only owned changed source whose latest hash matches this task, disable affected flags/owned workers as necessary; retain audit, snapshots, contracts, financial history and populated additive tables. Never reset schemas, loosen evidence guards, overwrite source namespaces or change credentials/TLS to force success. Preserve existing browser/web/SAP worker. Stop only processes started and tracked by this task.

## Evidence-driven scope refinement

Actual metadata/read probes confirm DownPayments/PurchaseDownPayments keys DocEntry/DocDate and Deposits keys AbsEntry/DepositDate. Add these optional read-only sync families (unchecked by default), preserve encrypted immutable source snapshots, and test date/source/write guards. Their presence does not enable unproven settlement arithmetic. Monitoring profiling demonstrates expensive account/date scans; migration 000024 adds two covering indexes without changing relationships or financial values. Signed monitor schema v3 includes canonical transaction aggregates with an authenticated statement-approval epoch as well as state epoch; all financial mutations still re-read source evidence.

## Manual review follow-through

Live matching authenticated all259 results.252 top candidates fail strong_reference;251 of those have all other hard constraints, including payment/JE relationship, exact residual, dates and currency. Add a separate, explicit manual-draft path for that precise condition. It derives allocation from the immutable candidate, requires human acknowledgement/current state version, reuses source/account locks and existing Bank workflow/reservations, and records a signed manual-review audit marker visible to the reviewer. No auto-match relaxation, automatic actual draft creation or finance approval. Ownership adds one service/test, a small SmartBankMatching context bridge, BankMatchingController/route, matching/case-review Blade and operation messages. Acceptance includes positive/idempotent/manual-origin plus missing acknowledgement, hold, missing relationship, changed source, revoked permissions, stale form and HTTP amount-tamper tests. Wire only after the running bulk benchmark ends; remeasure final HTTP/UI separately.

000025 additionally indexes task display order. Signed exact-filter pagination counts reuse authenticated task/statement epochs; selected task rows remain fresh/authenticated. A wide default queue uses the ordering index while selective filters retain optimizer choice. This changes no capacity or approval calculation.
