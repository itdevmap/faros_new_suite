> Continuation completed, 17 December 2026: the user chose **total remaining contract schedule**. The formerly blocked installment register is delivered; see [current implementation report](19-installment-implementation-report.md). Historical scope/results below remain evidence of the prior delivery.

# Controlled installment master — BLOCKED financial authority contract

The weekly workspace, manually planned installment/leasing costs, source evidence and existing approvals are implemented. A centralized recurring installment register is **not implemented** and must not be represented as available. Existing bank/AR/AP mirrors do not provide a controlled lender repayment schedule.

## Concrete proposed extension

Reuse existing signed cash_workflows/cash_snapshots for versioned schedule-data review and immutable approval. Add an independent `loan_schedule` kind and an explicit approval-policy mapping. Do not represent it as a bank statement or infer loan origination authority from weekly budget approval. Keep it inside Budget Mingguan → Pengeluaran; no additional main tab or SAP business write.

Additive data contract (no migration applied):

| Entity | Key fields / rules |
|---|---|
| cash_obligation_masters | UUID, company/source/environment/CompanyDB/currency, encrypted contract reference and payee, reference digest, default eligible account, approved snapshot pointer, optimistic version, archive flag |
| cash_obligation_installments | UUID, master/workflow version, sequence, due date, principal/interest/fees/total DECIMAL(20,4), optional verified AP source reference; immutable after approval |
| cash_obligation_claims | Master installment + weekly plan line, exact partial amount, approved reservation lineage and verified actual references; DB locks prevent cross-account/week duplication |

Finance enters dates and nominal components from an approved lender/lease schedule. No amortization, interest rate, outstanding principal or maturity is guessed. An AP-linked obligation uses the existing AP picker and invoice capacity; it never becomes a second non-AP expense. Non-AP selection copies only an approved schedule version and preserves its immutable source identity.

Master amendments preserve old approved versions and cannot release approved weekly claims through a smaller draft. Actual remains matched bank evidence + independent attribution approval. New contracts, bank transfers, loan drawdowns and SAP postings are outside this register.

## Gate requiring a business decision

`faros-app/app/Services/ApprovalPolicy.php:context()` currently maps weekly plans to the existing budget approval thresholds; its binding references cash_workflows. The financial amount basis for a new recurring schedule has not been specified: **total remaining contract schedule** versus **one week's installment** can require materially different approval authority. Selecting a permissive basis silently would alter the authority boundary. There is also no separate schedule-data approval type in the existing policy catalog.

User master prompt explicitly requires a BLOCKED report and specific agreement before a high-risk scope change; AGENTS.md retains the written phase gate. Only this new register remains at that gate. No shared approval policy, new financial kind or schema has been altered for it. The existing weekly expense path is available and audited, with installment/leasing categories, but is not claimed to be a centralized master.

Required agreement: approval amount basis and whether the existing budget authority is authorized to approve **schedule data only**, distinct from contractual borrowing or disbursement approval. Once agreed, the additive migration, policy mapping, schedule UI/picker and capacity/actual regression can be implemented against this contract.


## Decision received - 17 December 2026

User explicitly chose **Total sisa jadwal kontrak**. The authority gate is released for schedule-data approval using existing budget authority thresholds. This is not contractual borrowing/disbursement authority. Implementation and testing continue under17; historical BLOCKED text above records the prior state, not a new permission request. Existing workflow/snapshot storage is adequate, so the proposed extra three tables will not be created.
