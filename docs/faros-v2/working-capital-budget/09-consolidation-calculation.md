# Consolidation and data dictionary

Existing relationships: Company → BankAccount → CashWorkflow(version) → CashSnapshot(approved); AR/AP selection → mirrored document/run/snapshot; opening → ApprovedStatementSnapshot/BankStatement; holding leg → two permitted accounts and contribution pool; actual attribution → approved plan + verified BankTransaction.

No database table/column changes. Optional plan payload extension `receipts[]` is documented in 05; frozen result adds `other_receipt` and `receipts` (AR + non-AR). Old payloads imply no manual receipts, preserving old approved baseline figures without rewriting their snapshots.

Opening includes only valid scoped bank evidence on the selected date. Known subtotals are labelled partial and never replace an incomplete official total. The table includes every permitted selected company, including companies without accounts. Multiple accounts are aggregated exactly once in native currency.

Operating receipts exclude holding transfers; operating payments exclude funding. Each internal funding debit/credit appears once per affected account and nets to zero when both legs' entities are in the consolidation. Negative balances remain negative. Actual never adds to a planned line to inflate forecast.

Minimum cash follows the existing Finance reserve contract. Restricted cash is an optional disclosed portion of gross reserve, not an extra deduction. A centralized recurring installment master remains blocked under contract 16.

## Relationships (existing tables; zero migrations)

```mermaid
erDiagram
    companies ||--o{ bank_accounts : owns
    bank_accounts ||--o{ cash_workflows : plans
    cash_workflows ||--o{ cash_snapshots : freezes
    bank_accounts ||--o{ bank_statements : evidence
    bank_statements ||--o{ approved_statement_snapshots : validates
    cash_workflows }o--o{ bank_transactions : verified_actual_links
```

Signed payload references additionally bind AR/AP mirrored document/run/snapshot identities and funding source/holding/recipient pool. These are existing logical references, not new foreign keys. Derived encrypted display JSON is a disposable read model.

| Optional payload/result key | Meaning / integrity |
|---|---|
| receipts[].id, reference | Retry-stable UUID and company-unique active/approved commitment reference |
| receipts[].category, description, payee | Permitted non-AR source and purpose; never an AP/AR invoice substitute |
| receipts[].amount, date | Exact Decimal4 native currency and selected-week ISO date |
| receipts[].non_ar, pic, note | Explicit source declaration and operational audit context |
| restricted_cash | Nullable Decimal4 portion of minimum_cash; never deducted twice |
| forecast.other_receipt | Exact planned non-AR receipts |
| forecast.receipts | AR plus other_receipt, funding excluded |

Daily close = prior close + planned AR + other receipts - planned AP - non-AP costs + conditional dated funding in - funding out. Free cash = closing - gross minimum cash. Missing opening, plan or minimum leaves dependent results unknown. Earliest daily breach and peak account shortfall drive need even when Sunday is positive. Group totals never net currencies or erase account deficits with another company's surplus.
