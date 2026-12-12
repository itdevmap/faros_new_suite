> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** WC/Reports/Holding memakai bounded authenticated projection; plan/funding bukan actual. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 13 — Working Capital integration

Retain existing `CashEvidence`, `CashWorkflowService`, `CashReportService` and report consumers. [Canonical business design](../architecture/weekly-budget-design.md), [tokens](../legacy/ui-design-tokens.md), [existing Phase09 architecture](../reviews/phase-09-architecture.md). No WC runtime/calculation/table changes in PHASE A.

## Keep nine journeys distinct

Ringkasan, Saldo Cut-off, **Budget Mingguan**, Rencana AR, Rencana AP, Forecast, Funding Holding, **Budget vs Actual**, Laporan. Budget approval baseline is not an actual payment; later reforecast is a new approved version, preserving original baseline. FAROS planning copies never edit SAP business documents. Phase08 Holding payment attribution is different from WC funding proposals/realization.

| Input | Permitted meaning | Not permitted |
|---|---|---|
| Bank statement + verified cutoff evidence | Cash position with VERIFIED/PROVISIONAL/MISSING and scope/coverage | Unknown opening→0; provisional auto-match→available finalized cash |
| Approved Bank allocation/classification | Independently evidenced actual cash/AR/AP classification, once | Counting Bank and linked payment/JE twice |
| SAP AR source/applications | Outstanding/expected receipts when as-of proof complete | Bank matched→AR settled; missing history→full open assumed |
| SAP AP source/applications | Outstanding/planned payments under verified contract | Unsupported DP/credit→capacity bypass or fabricated zero bill |
| Weekly budget/plans | Baseline/reforecast/expected date/probability/priority | Forecast→actual; approval→external receipt/payment proof |
| Holding funding | Approved proposal separate from evidenced realization | Draft/approved funding proposal→cash already available/disbursed |

## Invariants to preserve

ISO Monday–Sunday Asia/Jakarta; explicit cutoff/as-of. Future/incomplete actual remains null with coverage. AR variance = actual receipts−budget receipts; AP variance = budget payment−actual payment, with overdue nonpayment explanation. Ending forecast uses evidenced/provisional opening + expected receipts−planned payments plus explicitly included eligible funding scenario. Approved proposal is still a proposal; actual transfer requires separate Bank/SAP evidence. Minimum reserve/free cash/shortfall remain unknown when basis unavailable.

Deduplicate daily/monthly overlap at canonical bank identity, payment↔JE aliases at economic identity, and intercompany transfer at consolidation. Both-company rights and one-currency totals apply; no invented FX rates. Original approved plan source capacity prevents duplicate AR/AP planning allocations. A status/result table is a UI/search read model and must not become another cash ledger.

## Integration boundary and tests

Start with **NO CHANGE** to WC. Feed only already accepted source/final allocation contracts through existing readers. If adapting performance/source projections, identify exact `CashEvidence`/Reports/Holding raw-reader consumers: Bank/AR/AP `readFinancial` repair does not prove their large-payload readiness. Keep bounded failures truthful; do not remove memory guard. Targeted WC tests become necessary only when an input contract actually changes: classification, source-plan capacity, baseline/reforecast, cutoff, unknown/null, funding realization/cancel, source isolation, duplicate transfers and reports. Full WC live UAT is not claimed by historical UI fixtures or this audit.
