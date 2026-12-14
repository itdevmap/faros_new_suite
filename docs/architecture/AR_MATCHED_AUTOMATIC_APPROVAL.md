# AR Matched automatic review and approval — 14 December 2026

Explicit user authorization extends AR source matching to automatic FAROS save, submit, review and approval. This is review evidence about authenticated SAP applications. It does not create SAP payments, Internal Reconciliation, new cash, or change native invoice balances. Bank's source-specific confidence policy and exact-only automation are unchanged. No schema or migration change;35existing migrations retained.

```mermaid
flowchart LR
  A[Completed signed AR analysis] --> R[Signed AR-only automation request]
  P[Signed enabled directive and current executor rights] --> R
  R --> Q[Bounded queued batch]
  Q --> E[Authenticate complete raw snapshot and retain compact AR evidence]
  E --> S[Original strict settlement validation by control and customer]
  S --> M{Selected invoices still Matched with exact zero residual?}
  M -->|yes| D[Canonical review case with selected invoice rows]
  M -->|no| X[Explainable held group]
  D --> W[Original submit / review / approve workflow and approval policy]
  P --> W
  W --> H[Immutable AR review snapshot and ar_settlements]
  W --> T[Signed proof for every machine stage]
  H --> U[AR status and authenticated report history]
```

`ArMatchedApproval` owns an AR-only signed directive, request/case/stage links and idempotent queued orchestration. `AnalyzeReceivables` requests review only after analysis completes. Existing current completed runs can be backfilled by an authorized server operation. AR GET/status reads do not initiate financial approval. Source/company/environment/CompanyDB/snapshot/currency/cutoff/source version and analysis code are independently checked; Production must remain enabled. Existing executor needs ar.view/reconcile/submit/review/approve, company access and company approval authority. Configuration Admin alone cannot approve. Published amount/role approval policies still bind and are enforced at every stage.

`ArMatchedReviewEvidence` verifies the signed complete analysis manifest, each selected index and encrypted result payload, and the entire original snapshot through `SnapshotEvidence.readDocuments`. It applies `DocumentEvidenceScope.controlObjects` and the original strict `ArReconciliation.previewVerified` (conflict isolation disabled), then requires every selected row to remain settled_evidenced with no reasons and exact zero open amount. Source-proven payment, credit-note and supported IR applications are retained without another subtraction or cash allocation. Unmatched, partial, cancelled, conflicting, malformed, wrong-currency, overapplied and unproved data cannot qualify.

The request/job-scoped evidence cache holds only immutable fully authenticated evidence and strict previews, clears at job entry/exit, and is keyed by run/checksum, control/customer and confirmed local currency. Every stage still checks current source publication/version/code, run hash/namespace/completion proof, permissions, approval policy, held invoice/payment tasks, existing non-approved human cases, current review snapshots and existing allocation claims. Selected rows are authenticated again. No persistent source cache, no skipped raw hashing and no trust in a cached permission or approval decision are introduced. Other current invoices may stay unknown; selecting matched rows never invents their balances or approves them.

Batches contain at most30customer/control groups, at most100invoice rows per case, with a420second cooperative continuation budget and600second job timeout. QA can lower the group limit. Reading selected analysis rows uses bounded100row pages. Signed checkpoints and the next database queue job commit atomically; run locks, deterministic request keys, current snapshot membership and prior review/claim checks prevent duplicate publication. Old/repeated offsets return without creating another continuation; offsets that skip a signed checkpoint are rejected. Transient infrastructure errors use normal queue retries; business/permission failures are retained as sanitized blocked audit events. Human Hold/WAITING_SAP/Return/Reject and existing manual cases remain in control.

The shared `ReconciliationWorkflow.transitionAutomatic` dispatches AR machine authority only to this service. Manual routes still call the original manual transition and retain actor-independence rules. AR allocation proposals, AP, Holding and Bank cannot inherit AR machine authority. The original workflow remains the only publisher of approved snapshots and immutable AR settlement rows. This selected source-review kind creates no AR allocation claims and does not consume source payment cash again. Existing claims block a competing automatic review.

Selected reviews deliberately retain nullable GL comparison: history_complete=false, subledger_complete=false, difference=null. A selected invoice review is not full customer/control/company reconciliation or company closing. ManagementReports recognizes an automatic historical approval only after authenticated directive, case and all three version-bound machine-stage proofs; disabling/changing today's directive does not rewrite valid historical evidence. Existing reporting completeness and current native-balance rules remain.

Existing relationship/data dictionary additions (JSON/audit only):

| Existing field/event | Contract |
|---|---|
| `v2.ar_automatic_approval` | Operational switch; requires the enabled signed directive as well. |
| `v2.ar_approval_batch_groups` | Bounded orchestration group count1..30; normal30. |
| `reconciliation_cases.payload.kind=ar_matched_review` | Selected strictly matched invoice review; original namespace and payload hash. |
| `payload.matched_review` | run_id, signed run_checksum, selected result_ids, version ar-matched-review-v1. |
| `ar.automatic_review_configured` | Immutable ar_automation/all_sources directive: executor, all_authorized_sources, enabled, matched_only, source_review_only, version and checksum. |
| `ar.automatic_review_requested` | Run checksum and directive ID; no PII. |
| `ar.automatic_review_case` | Case checksum, run/directive/result IDs, group/invoice counts. |
| `ar.automatic_review_stage` | Case hash/version/status/environment and directive/run IDs for submitted/reviewed/approved. |
| `ar.automatic_review_progress/completed` | Signed processed_groups/total_groups checkpoint; completion can include held groups. |
| `ar.automatic_review_group_blocked/blocked` | Sanitized business or worker reason and technical IDs/counts only. |

User guide: [Automatic AR review](../guides/AR_MATCHED_AUTOMATIC_APPROVAL.md). Scope/evidence/rollback: [14 December delivery](../reviews/AR_MATCHED_AUTO_APPROVAL_20261214.md). No full-application or business-UAT certification is implied by focused technical evidence.
