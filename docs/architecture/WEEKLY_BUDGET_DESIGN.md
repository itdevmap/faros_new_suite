# Working Capital — Weekly Budget, Actual and Cash Planning

## Business purpose
A new FAROS module using the prior FAROS Working Capital concepts: per-company and per-bank weekly ending balance, next-week planned AR receipts and AP payments, **weekly budget**, budget-versus-actual, funding shortfall, and Holding funding for subsidiaries. Across 13 companies, not PMO only. SAP Business One is read-only source of AR/AP and journal evidence; parsed bank statements are bank actual evidence; FAROS hosts planning budgets and approvals in MySQL.

## One menu / related tabs
Working Capital → Ringkasan | Saldo Cut-off | Budget Mingguan | Funding Holding | Budget vs Actual | Laporan.

User-directed UI consolidation,15December2026: AR receipts, AP payments, non-AP expenses and cash projection are distinct sections/components within Budget Mingguan. Choose the invoice type using a form selector; there are no separate Rencana AR/Rencana AP/Forecast navigation tabs. Historical GET links resolve to Budget Mingguan with the corresponding invoice type. Existing planning, source, approval and calculation contracts below remain in force. No schema change. See [delivery](../reviews/WEEKLY_BUDGET_SINGLE_TAB_20261215.md).

## Required budget workflow
1. Finance selects company or permitted consolidation, week range (local ISO Monday–Sunday), currency and cut-off.
2. System loads latest evidenced cutoff bank balances and prior approved week closing; show VERIFIED, PROVISIONAL, MISSING, INVALID_MASTER distinctly. Provisional requires explicit user choice and must never be silently treated as verified.
3. Finance creates weekly **budget** lines independently for AR receipts and AP payments; may load a baseline from SAP due dates and edit copies in FAROS without modifying SAP.
4. Choose which AR/AP source documents are expected next week; record amount, forecast date, probability/priority and why. Ensure one document cannot be counted twice in the same approved plan unless allocated amounts allow it.
5. Supervisor approves budget baseline; approved versions are frozen. Reforecast creates new version, preserving original baseline for Budget vs Actual.
6. Actual derives from validated bank transactions and associated SAP evidence, not from user-filled budget. Unmatched receipts/payments must show their validation state and not be silently included as verified actual.
7. Weekly actual may be incomplete midweek; distinguish **null/not yet available** from numeric zero. Report as-of date and actual coverage explicitly.
8. Variance AR = actual receipt − budget receipt (positive favorable). Variance AP = budget payment − actual payment (positive favorable spending reduction, although business interpretation must account for overdue nonpayment).
9. Projected ending cash = eligible opening balance + expected receipt − expected payment + approved/explicitly included intercompany funding. Never add draft funding to available cash.
10. Identify company-level shortfalls, recommend Holding funding and track approval; no SAP posting from FAROS. Subsequent SAP/bank evidence reconciles actual transfers independently.
11. Track minimum cash reserve, free cash, bank account currency and consolidation; where missing, indicate unknown rather than 0. Prevent double-counted intercompany transfers when consolidating.
12. Lock approved budget and maintain revision, who/when/why, evidence, source provenance, and immutable audit trail.

## Proposed relational schema (design ONLY; do not migrate during Phase 0)
| Table | Parent / key | Explanation |
|---|---|---|
| `cash_plan_weeks` | FK `company_id`, unique (`company_id`,`week_start`,`currency_code`,`version`) | Weekly planning header and approved revisions |
| `cash_weekly_budgets` | FK `cash_plan_week_id`, `created_by_user_id`, `approved_by_user_id` | Versioned budget header, workflow, baseline lock |
| `cash_weekly_budget_lines` | FK `cash_weekly_budget_id`, optional `sap_document_id`, `bank_account_id` | AR/AP/expense/other typed planned budget amounts and evidence |
| `cash_weekly_actuals` | FK `cash_plan_week_id`,`bank_account_id`, source bank transaction or aggregated evidence ref | Actual weekly receipts/payments with verification coverage |
| `cash_weekly_budget_comparisons` | FK budget version and cash actual rollup | Reproducible budget-vs-actual and variance, with as_of timestamp |
| `cash_plan_lines` | FK `cash_plan_week_id`, optional SAP doc | Operational AR/AP selected receipts/payments; separate from approved budget |
| `bank_cutoff_balances` | FK bank account, evidence statement | VERIFIED/PROVISIONAL/MISSING/INVALID_MASTER proof |
| `intercompany_funding_requests` | FK source/target company, cash plan week | Funding request, approval, provenance; never a real SAP transfer |
| `cash_budget_approval_events` | FK weekly budget, actor | Immutable workflow trail; leverage shared approval engine if appropriate |

**Do not create any new table before checking reuse/normalization and documenting Laravel migrations/FKs/indexes in Phase 09.** Each record has `company_id`, currency, source IDs, effective dates, created/updated-by and audit linkage where appropriate.

## Calculation and quality
- Currency amounts `DECIMAL(20,4)` in MySQL, never JavaScript float in backend. Demo uses integer IDR only.
- Week boundary Asia/Jakarta Monday 00:00 to Sunday 23:59:59, cross-midnight included explicitly; choose source transaction dates consistently.
- Future-week actual is **NULL**; do not display zero. Overlapping statement periods must not count bank receipts twice.
- Prepayments, bank fees, transfers, intercompany and AR/AP cross-period payments require independent classifications and evidence.
- Approved funding must be counted once in relevant company, and eliminated appropriately for consolidated cash movement analysis.
- Missing bank statement/cutoff evidence means reported balance unavailable, not zero. Show provisional as separate scenario with warning and provenance.

## Required role actions
Finance staff draft/adjust budget and select AR/AP; Accounting validates GL/document mapping; Supervisor reviews; Manager approves budgeting/funding according to configurable policy; Business Control checks group and cross-company; Management reads reports. `view`, `draft`, `submit`, `review`, `approve`, `override_provisional`, `request_funding`, `approve_funding`, `export` are separate permissions. Preparer cannot approve own budget.

## Audit event design
Record each budget create/edit/version, allocation add/remove, basis change, approval/rejection, cutoff override, actual reclassification, forecast recalculation and funding request/approval. Include company, bank account, period, previous/new amount, calculation version, source reference, request ID, reason, actor, timestamp. For group reports, include member company source provenance.

## UI reference & fixture
- `assets/ui/08-working-capital-weekly-budget-light-green.png`
- `assets/ui/09-working-capital-budget-detail-light-green.png`
- `demo/data/working_capital_weekly_budget.json` (W46 historical synthetic actual; W47+ future/incomplete actual=null as of 2026-11-16).
- `docs/UI_DESIGN_TOKENS.md` (mint palette across entire FAROS).

## UAT / negative cases
Budget vs Actual positive/negative variances, week in progress, actual unavailable, approval and revision, maker-checker, incomplete cutoff, company bank missing, multi-currency, overlap, duplicate AR invoice plan, withholding overdue AP, Holding funding draft vs approved, consolidation elimination, first week without prior closing, 13-company account coverage, midweek resync versioning. Report expected/actual/blocked outcomes with evidence; do not claim integration completed from UI fixtures alone.
