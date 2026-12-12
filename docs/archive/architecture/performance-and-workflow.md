> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [delivery](../reviews/phase-10-delivery.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/phase-09-architecture.md), [manual](../guides/user-manual-working-capital.md), [delivery/evidence](../reviews/phase-09-delivery.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

# PERFORMANCE & USER FRIENDLY WORKFLOW

- Shell navigation with persistent sidebar, tabbed views under one coherent menu: Bank Statements (Inbox, Manual Upload, Parsing/Review, History); Bank Reconciliation (Matching, Transfers, Bank-to-GL, Issues); AR (Invoices, Payments, Allocation, Aging, AR-to-GL); AP (Bills, Payments, Allocation, Aging, AP-to-GL); Working Capital (Weekly Planning, Cut-off Bank, Forecast, Intercompany Funding, Reports); Administration (SAP Setup, User & Role, Audit).
- Use lightweight Blade + Alpine/Livewire or existing frontend only after deliberate selection; avoid full page reloads for tab switching. Server-side filtering, cursor/keyset pagination on bank transactions and SAP docs; N+1 prevention and compound indexes.
- Background queues: email fetch, extraction, OCR, sync; progress indicators with states queued/running/validating/needs_review/completed/failed; retryable and resumable.
- Loaders: every API action has button spinner, subtle skeleton for tables, progress bar for long jobs, non-blocking toast for completion/failure; never show false success before server confirmation.
- Debounced search, caching per company/source/period, prevent stale cache after sync/reconcile; optimistic UI only for reversible non-financial edits. No optimistic 'Approved' UI.
- Targets (initial, verify with load tests): tab switch P95 < 300ms cached, first table view P95 < 2s on test hardware, long OCR via queued jobs + progress updates, 10k row statement responsive via pagination.
- Accessibility: keyboard navigation, labels, contrast, fixed visual hierarchy, understandable Indonesian finance terms, error recovery.
