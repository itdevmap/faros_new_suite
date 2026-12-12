> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Workflow individual/batch, terminal reject dan hold eksplisit sudah diimplementasikan. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 08 — Bank / AR / AP workflow and state mapping

Preserve separate existing AR and AP menus and shared [DocumentSettlement](../../../faros-app/app/Services/Reconciliation/DocumentSettlement.php), with AR/AP-specific policy types. Bank matching is not proof that an invoice/bill is settled. Statement approval is separate from Bank case approval, and approval never fills missing SAP evidence.

## Existing behavior vs target states

| Dimension | Existing | Target design / migration caution |
|---|---|---|
| Matching | Derived bank_matched/partial result on a case and final allocation sums | Durable per-transaction MATCHED, PARTIAL_MATCH, UNMATCHED, DISCREPANCY, NEEDS_REVIEW, AMBIGUOUS, ON_HOLD superset resolves prompt sections5/13; preserve reasons/residuals |
| Processing | queued/running/completed/failed on source jobs | Separate matching-run processing status and retries; completed does not mean matched or approved |
| Workflow | draft/submitted/reviewed/changes_requested/approved | User labels DRAFT / READY_FOR_REVIEW / IN_REVIEW / PENDING_APPROVAL / RETURNED / REJECTED / APPROVED / FINALIZED require deliberate adapter/state-machine mapping; new reject and durable intermediate states are not existing actions |
| Finalization | approve publishes immutable snapshot and final allocations atomically | Reuse atomic publication. APPROVED approval evidence and FINALIZED committed snapshot are distinct facts; do not pretend there is already a durable separately approved-before-finalize endpoint |

Provisional auto-match may display MATCHED alongside PENDING_APPROVAL, while official consumed/finalized totals remain tied to existing immutable allocations. Explain both counters and never feed a provisional label to WC as approved cash. ON_HOLD keeps prior result/reason; releasing hold is a versioned task action, not resetting the transaction to a fabricated unmatched amount.

```mermaid
flowchart TD
 Import[Inventoried source rows] --> Valid{Source approved and authentic?}
 Valid -->|No| SourceReview[Source review or import exception]
 Valid -->|Yes| Search[Candidate search and hard constraints]
 Search -->|Unique eligible exact| Provisional[Provisional MATCHED + reservation]
 Search -->|Partial or ambiguous or discrepancy| Investigation[Assigned investigation]
 Search -->|Valid search no reliable candidate| Unmatched[UNMATCHED with searched-scope evidence]
 Provisional --> Review[Required independent review]
 Investigation --> Review
 Unmatched --> Investigation
 Review --> Approval[Approval policy + fresh source/capacity]
 Approval --> Final[Atomic existing immutable snapshot/allocation]
 Investigation --> Correction[Authorized user corrects SAP externally]
 Correction --> Resync[Explicit read-only resync and revalidation]
 Resync --> Search
```

## AR/AP evidence contract

Existing required families: invoices/bills, payments, credits, JE, COA; internal reconciliation keyed reads add known allocations only when available. Settlement uses source PaymentInvoices/credit base/internal reconciliation/economic JE identities, dates, currency/control/BP, cancellation and capacity. Unknown evidence yields unknown open/aging amounts; no approval-to-settled shortcut. As-of cutoff excludes future allocations even if current SAP says paid.

DP advances/draws, composite credits/net-zero invoices, discounts/withholding/reversal and historical opening baseline need a verified source-specific extension. Latest SMA historical evidence leaves one AP control blocked; retain SETTLEMENT_OVERAPPLIED until semantics proved. A local editable proposal may be separate planning with explicit provenance; it must not edit SAP actual or become a second settlement truth. Exact separate AR/AP editor semantics are not resolved by this V2 prompt; reuse existing allocations/planning until specifically scoped.

## Individual and batch

Both modes confirmed by user. Batch is an envelope over the same per-case service, not one blanket approve flag. Freeze account/period/source/action/item versions; recheck each item inside its transaction; record successful/failed/skipped/stale reason per item. Proposed default is per-item commit, so one failed item does not invent all-success or roll back an unrelated already committed item. UI must say partial completion and allow idempotent retry only for eligible remaining items. A future all-or-nothing mode requires a separate lock/size/latency contract.

Batch may contain clean eligible exact items; ambiguous/partial/held/revoked/stale or missing-source items stay excluded with reasons. Approval thresholds apply per policy's financial subject and scope; splitting a batch must not evade amount thresholds. Maker/reviewer/approver rights, active grants, Testing exception and both-company transfer checks remain enforced per item. No worker service account inherits a user's approval power.
