> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Existing architecture and Phase B extension

Phase B implementation record - 19 November 2026.

Phase A audited the running Laravel/MySQL application before implementation. User approval `lanjutkan phase B` on 19 November 2026 authorizes this enhancement. Historical Phase A source/schema findings remain in `evidence/` and `evidence/phase-b/docs-before.zip`.

Existing path remains: Service Layer read-only extraction -> authenticated SAP snapshots -> FinancialEvidenceProjection -> DocumentSettlement/ArReconciliation -> ReconciliationWorkflow -> immutable ReconciliationSnapshot -> AR settlements / reports / Working Capital.

Phase B adds a parallel, authenticated operational read model: explicit Analyze action -> AnalyzeReceivables on reconciliation_batches -> ArAnalysis -> immutable indexed ArDocumentResult -> ArWorkspace -> existing shared dashboard shell. GET navigation reads cached FAROS evidence; it does not synchronize SAP or create financial cases.

ArRecommendations ranks payment/source groups. ArProposals creates FAROS source attributions or investigative unapplied proposals using the existing case/approval policy, with signed allocation claims. ArExceptions tracks signed tasks, notes and private attachments. Source amounts remain the existing engine's responsibility. Historical unknown is never substituted by current PaidToDate or zero.

All nine journeys share selected source, environment, currency and cut-off. Legacy AR tab aliases remain. Preview and AP keep their existing rendering paths when the AR flag is enabled. The local feature flag provides UI rollback; approved history is retained.

Missing external contracts remain explicit: complete historical opening/internal reconciliation, drawn down payment/tax/FX semantics, unsupported complex credit/cancellation variants, and configuration/business acceptance for thirteen real companies. Their affected balances cannot be declared financially complete.
