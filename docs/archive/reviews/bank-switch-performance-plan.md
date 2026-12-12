> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank transaction switching performance - 19 November 2026

User requests a fix for slow switching in Daftar Mutasi Bank. One focused corrective scope; prior all-phase approval remains effective. No new phase or Production deployment.

Impact: Bank Matching (manual/group legacy view shown in screenshot and Smart Matching), original statement evidence, immutable SAP snapshot reader, consumed capacity and source permissions directly supporting selection. No unrelated module sweep. No SAP business writes or actual finance mutations.

Ownership: controllers BankReconciliationController/BankMatchingController, BankReconciliation read helpers, FinancialPage bank presentation, bank and bank-matching-v2 Blade, premium.js/reconciliation-v2.js only where profiling proves necessary; new focused tests and task diagnostic/browser scripts. SnapshotEvidence changes require recording the concrete dependency first. Preserve all existing VPN work. Baseline source archive/hash lives in docs/evidence/bank-switch-performance/2026-11-19.

Acceptance: reproduce and measure cold/repeated selection with sanitized timings/query counts; remove repeated work and N+1 queries where shown; preserve selected transaction, account/period/source, candidate sorting/capacity and draft controls; latest clicked transaction wins and loading/error never represents old evidence as new. Negative tests cover revoked/wrong scope, tampered proof, cutoff, duplicate/overcapacity and stale source. Normal browser selection measured on desktop/mobile; no actual user finance action or claim of business UAT. Target repeated selection under 2 seconds; distinguish actual achieved timings and limits.

Migration: inspect status before changes; currently 28 applied migrations, no new schema planned. Relationships BankTransaction -> ApprovedStatementSnapshot -> Statement/row evidence; BankAccount -> SAP source -> immutable snapshot; approved reconciliation snapshot -> BankAllocation remain unchanged. Financial mutation services revalidate original evidence.

Rollback: restore only owned changed files after current hash/parallel-work comparison from source-before.zip. Keep snapshots, statements, cases, allocations, audit, sessions and UAT history; do not reset database. Do not stop shared runtime workers for diagnostics.

Profiling evidence: legacy selection took 13.695/11.607 seconds; full immutable SAP snapshot reads alone 11.961/11.057 seconds (222 queries); same-sign GL loop made 325 queries. Add SnapshotEvidence publication-context helper and a new BankWorkspaceProjection used ONLY for view suggestions. Existing financial read/create/approve paths keep full original-row authentication. Private encrypted display projection has a 15-minute maximum age and fresh source/publication/row-identity checks on every use, backed by existing immutable-row DB triggers. Cached output contains immutable GL lines/payment context, never capacity/approval/permission. Fresh batched final-allocation checks supply amounts per request. Existing smart view proof verification can be batched without caching.

Interaction dependency: premium.css currently disables pointer events on the whole loading shell. Own a narrowly scoped rule allowing only bank transaction links during transaction selection; all other shell controls remain blocked. Match the corresponding JS class lifecycle, queued latest selection and error cleanup.
