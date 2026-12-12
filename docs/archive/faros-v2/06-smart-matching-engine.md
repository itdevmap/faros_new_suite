> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Matching final bank-v2.3 memakai exact unique provisional, batas kandidat dan reservasi. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 06 — Smart Matching design

Design only. Reuse [BankReconciliation](../../../faros-app/app/Services/Reconciliation/BankReconciliation.php) allocation/currency/direction/capacity semantics and [ReconciliationWorkflow](../../../faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php) as the sole publisher of final Bank allocations. Do not create a second settlement/actual ledger.

## Current vs target

Current Bank page evaluates one selected transaction against same-direction GL lines, computes score40 amount +30 same date +30 exact normalized reference, then slices an in-memory list into pages. [Diagnostic](../../faros-v2/evidence/parser-diagnostic.json) gives the same score70 for amount/reference-equal candidates at +7 and +8 days: scorer is not a date eligibility guard. It is not an automatic engine for all accounts and has no durable run/result state.

Target pipeline: authorized approved canonical transaction → exact namespace/account/source/period/currency → verified snapshot coverage → prefiltered economic cash candidates → payment/document graph → hard eligibility → deterministic rank/explanation → conflict/capacity evaluation → atomic reservation/current result → review/approval task or exception. No HTTP request per bank row; reuse verified source evidence by bounded batch. A processing failure must yield an explicit retryable/held result or run state, never disappear a transaction.

## Hard constraints, separate from score

All gates must pass before default Tier1 auto-match:

1. Active allowed company/account/source, exact environment/CompanyDB/source version and configured GL; source revision and permissions still current.
2. Original statement clean, validated and approved with intact source/row/snapshot links; canonical amount positive and exact decimal/currency/direction.
3. Completed authentic SAP snapshot/relationship coverage, cancellation/as-of proof and supported object semantics; never infer a credit/DP cash movement.
4. Candidate date within **±7 calendar days inclusive**, and neither economic posting nor required allocation evidence after cutoff. Wider human investigation may show excluded alternatives labeled ineligible, never silently widen auto eligibility.
5. Exact amount in the same currency/residual, confirmed payment↔bank GL economic relationship and strong structured reference. Fuzzy description alone cannot establish a strong reference or beneficiary identity.
6. Exactly one reliable economic candidate after duplicate/alias collapse; no equal/near ambiguous alternative, unresolved duplicate source or competing allocation/reservation.
7. Available bank and economic GL capacities permit the entire match under current transaction locks. No partial/fee/FX auto-adjustment by default.

No score threshold substitutes for these gates. Failures retain reason codes and safe evidence; no reliable candidate versus unavailable/incomplete search are distinct outcomes.

## Ranking policy proposal

Versioned configurable rules, default suggestion (not runtime settings): exact amount30, structured reference30, verified payment/document/journal relationship20, proven BP10, date proximity10 decreasing deterministically to day7. Namespace/account/currency/direction/cutoff/capacity are mandatory constraints, displayed as pass/fail, not cheap points that can compensate for a failed gate. Missing BP receives no invented points; whether optional BP still permits an exact-reference Tier1 must be explicit in source-specific policy and acceptance tests. Publish one typed immutable rule version/hash per run; explain each awarded component and each failed gate. Matching policy publication is distinct from approval policy.

## Tiers and complex allocations

| Tier | Result/action |
|---|---|
| 1 exact eligible | Provisional MATCHED + pending required review/approval; no final allocation/SAP write yet |
| 2 strong evidence with missing gate | Rank recommendation, NEEDS_REVIEW or AMBIGUOUS; human investigates |
| 3 group/partial/split/fee/refund/transfer | Generate bounded exact arithmetic proposals, default review only; no invented balancing entry, fuzzy-only auto or unbounded subset search |
| 4 absent/unreliable source | UNMATCHED when valid search completed without reliable candidate; NEEDS_REVIEW/ON_HOLD for missing evidence/mapping/worker source problem; DISCREPANCY for demonstrated inconsistency |

Group allocations reuse current maximum100 allocation items unless a separately tested bound is approved. Many-to-one/many-to-many proposals must dedupe economic identity, sum all legs exactly and account for prior consumption. Proposed combination-search cap10 candidate legs/500 evaluated groups per transaction is a planning bound to benchmark; on overflow report complex-case review, never claim exhaustive search. Interbank/intercompany uses explicit both-leg workflow and both-company rights, not a cross-company candidate join.

## Allocation and concurrency contract

Existing final bank_allocations are immutable and consume capacity after approval. V2 provisional MATCHED requires reservations so two workers or users cannot promise the same residual before approval. Reservation capacity = economic/source capacity − authenticated approved allocations − other active reservations. It does not alter actual balance, final matched totals or AR/AP settlement.

Use DB transaction; deterministic source IDs then account IDs then transaction/economic locks; fresh permission/source/policy/version check; idempotent run/result/reservation key; compare-and-swap current pointer. Account/source locks already serialize final workflow; retain safe coarse locks initially and measure contention before narrowing. All new/legacy manual and automated paths touching reserved resources must use the same adapter before feature activation. Expiry alone never silently frees a valid approved/draft promise: lease/version and owner state rechecked, explicit audited expire/release/revalidate action. Approve atomically revalidates evidence/capacity, creates existing final allocations/snapshot, converts/releases owned reservations and advances current state. Failed item rolls back completely.

Never edit historical snapshots to replace a current recommendation. Re-sync/source version/policy change makes unapproved results stale and requires recomputation/review; immutable approved evidence stays historically readable under its original context. New revision is explicitly linked and reviewed.
