# Bank account currency evidence - 15 December 2026

Registered bank identity is the currency authority for bank transactions. Statement currency remains a consistency assertion, never an account-setting override. StatementIntake registration/SapBankGl/StatementValidation remain unchanged and continue enforcing their permissions, signed evidence and source isolation.

BankCurrencyBasis.local returns true for known matching source-local currency or, when that source value is absent, matching fixed-currency authenticated COA and bank identity. A known contradictory value returns false; absent fixed proof/multicurrency returns null. This is an account-scoped basis, not a persisted or inferred company-wide currency setting. No new global registry value is written.

BankReconciliation.lines still validates mapped COA currency/conflicting aliases before reading journals. Blank FC requires local basis=true and cannot contain nonzero FCDebit/FCCredit. Explicit matching FCCurrency selects FC amounts, with no fallback to LC. New internal field `amount_basis` is local/foreign on verified GL lines and follows them into signed candidates; existing source/currency/signed-amount fields are retained. BankCandidateGraph uses this basis for TransferSum/CashSum versus their FC fields. BankAllocationDocuments uses it for SumApplied/AppliedFC; standalone informational document amounts resolve the same account basis and remain unavailable as cash legs.

Engine bank-v2.6 invalidates old recommendation contexts and request identities through original version checks/idempotency. Old signed runs/results/finalized allocations remain immutable history; no raw update of their policy/hash/status occurs. Existing workspace display code hashes change with the consumers, forcing ordinary read-model regeneration. No alternative matching, financial publisher, approval rule or SAP-write path is added.

```mermaid
flowchart LR
  A[Registered bank currency] --> B[Compare authenticated fixed GL currency]
  S[Known source local currency] --> B
  B --> C[Verified journal LC or explicit FC basis]
  C --> D[Journal amounts]
  C --> E[Payment and application amounts]
  D --> M[Original matching and capacity gates]
  E --> M
  F[File currency] --> V[Compare against registered account]
  V --> T[Approved canonical bank transactions]
  T --> M
```

No table, column, migration or relationship changes; 38 existing migrations. Existing relationships remain BankAccount -> ApprovedStatementSnapshot -> BankTransaction -> BankMatchCurrent/BankMatchResult -> BankMatchingRun -> SapSnapshot, with original cases/reservations/allocations and immutable audit. Optional `amount_basis` is payload/read-model metadata only. Existing namespace/cutoff/permission/double-allocation/approval negatives remain required. This repair does not alter AR/AP invoice balance interpretation, source configuration, historical GL closing evidence or formal company-wide reporting currency.
