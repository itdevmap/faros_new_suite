> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** IP/OP-JE satu event; DP/credit yang tidak terbukti tidak dianggap final cash. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 07 — SAP recommendation design

Every accepted canonical Bank transaction has a persisted current search/result identity or an explicit pending/failed/held reason. Reuse existing economic GL matching core; add the missing recommendation graph/storage, not fabricated SAP documents. [Source contract](05-sap-data-source-mapping.md), [matching eligibility](06-smart-matching-engine.md).

## Recommendation record/UI contract

Display authorized company/source/environment/CompanyDB, account masked identity, bank transaction date/value date if known, signed amount/currency, selected snapshot/cutoff and policy/run versions. Candidate fields: SAP type, DocEntry, DocNum/TransId if source-proven, posting date, BP only with rights, amount/residual/difference, bank/GL, economic JE/line identity, score/rank, evidence/reasons/failed gates, alternatives and recommended action. Missing values show unknown, not zero or guessed DocNum.

One economic candidate may have several display documents (payment + JE + invoice/credit/DP relationships); show one capacity and contextual links. Do not count document aliases as multiple candidates or allow separate capacity selection. One-to-many allocations have explicit child legs with exact totals and remaining balances, not a concatenated description match.

## Truthful outcomes

| Search/result state | User-facing outcome |
|---|---|
| queued/running | Searching; real progress/unknown denominator, no simulated completion |
| completed, one hard-eligible exact candidate | Exact candidate, provisional Matched, waiting required review/approval |
| completed, ranked alternatives/tie | Review candidates; explain ambiguity, constraints and exclusion reasons |
| completed, zero reliable candidates | **NO RELIABLE CANDIDATE**; show searched scope/date/policy/source coverage and next action |
| missing metadata/link/history/source/cutoff | Search incomplete / evidence unavailable; NEEDS_REVIEW or ON_HOLD with exact safe reason, not a completed negative search |
| source version/revision changed | Stale; reload/resync under explicit authorization and recompute |
| parser/rejected source | Open import issue; no canonical zero transaction or financial Match action |

Reasons are deterministic business explanations, not opaque probability/LLM confidence. No description-only auto-match and no invented customer identity. Persist reason codes plus minimal encrypted evidence references/hash. Audit payloads remain metadata-only.

## Workspace actions and permission mapping

Review Candidate / View Evidence are authenticated scoped reads with audit. Accept Suggested Match / Select Other Candidate reuse guarded draft creation plus reservation revalidation; browser's amount/score/eligibility is untrusted. Save & Review maps to explicit workflow stages with current rights/version; it cannot approve itself unless the existing explicit Testing exception applies. Assign/Escalate uses task permission and scope; assignee's active company rights checked. Open Statement resolves original private authorized source; downloads preserve clean-evidence/hash checks.

Recommendations are append-only per run; current pointer is mutable with revision. Offset/keyset server paging and filters query stored typed result fields rather than recomputing all candidates during every row click. Persisted recommendation is never an independently trusted SAP source: validate its snapshot and evidence hash before financial action.

## Acceptance

Trace a real permitted Testing bank transaction to verified SAP payment/JE and alternatives with explainable constraints. Test no-candidate vs missing-evidence outcomes, unsupported DP/credit, duplicate aliases, stale/revoked source, wrong company/currency/GL, used residual and after-cutoff date. Synthetic labels and historical screenshots do not establish actual matching accuracy. Default feature flag off until source contract and focused negatives pass.
