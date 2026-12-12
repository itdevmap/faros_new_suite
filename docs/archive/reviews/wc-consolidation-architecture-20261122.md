> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Ringkasan konsolidasi — audit, calculations and relationships

## Existing components and impact matrix

| Component | Existing purpose | Decision / delta | Risk control |
|---|---|---|---|
| `WorkspaceController`, `workspace.show` | Canonical module/tab routing | REUSE, no route added | Original auth/active/tab allowlist retained |
| `WorkingCapitalController::page` | Nine operational WC tabs | EXTEND SAFELY: early Ringkasan read branch | Original eight-tab calculation/form/action logic unchanged |
| Canonical WC Blade | Weekly forecast/budget summary | EXTEND SAFELY: conditional consolidated partial; Ringkasan return link resets old auto-injected company filter | Preview and other bodies preserved |
| `ApplyGlobalSource` | Session source isolation and stale mutation rejection | EXTEND SAFELY: effective all-source context only for operational GET WC Ringkasan | Same environment; original session untouched; explicit allowed-company/account checks; POST and all other menus keep original policy |
| `CashConsolidation` | New read aggregation required by new scope | ADD NEW, no persistence | Batched master/statement/budget population; Decimal/BCMath; source namespace and proof validation |
| `CashEvidence`, `StatementEvidence`, snapshots | Signed scan/parse/approval and budget proof | REUSE without edits | No waiver of signatures, master/source checks or finance approval |
| `CashReportService`, funding, actual, plans | Official forecast/budget/approval engine | NO CHANGE | Ringkasan bank free cash is separate from projected free cash and funding capacity |
| SAP sync, Bank/AR/AP, parser, security, schema | Source and finance workflows | NO CHANGE by this task | Protected SHA baseline; independent Bank GL opening task recorded separately |
| Green Premium shell, lighthouse/skyline, icons/KPI | Existing visual language | REUSE | Scoped CSS and small native GET/details wiring; no UI framework |

Existing stack: Laravel 13 / PHP 8.5 / MySQL / Blade / local CSS and ES modules. No Vue/React and no new frontend dependency. No new migration, table, model or API. Git is unavailable and no repository metadata is present; preimages, SHA and a scoped patch provide review/rollback evidence.

## Data lineage and formulas

```mermaid
flowchart LR
    U[Active user / working_capital.view] --> C[Permitted active companies]
    C --> A[Active bank accounts in environment and one currency]
    PDF[Private PDF / CSV bank document] --> P[Existing scan / parse / validation]
    P --> S[Approved statement snapshot + authenticated event]
    S --> B[One evidenced position per account and selected cutoff]
    A --> B
    W[Existing approved budget snapshot / next week / exact cutoff] --> R[Nullable explicit minimum_cash reserve]
    W --> AP[Validated invoice plan / next-week AP]
    B --> G[Company totals / known subtotals / completeness]
    R --> G
    G --> UI[Same KPI / table / contribution / donut / top three]
    AP --> I[Conditional AP coverage insight]
    G --> I
```

Source identities remain `company_id`, `sap_data_source_id`, environment, CompanyDB, account and currency. Active authorized companies stay in scope even with no accounts or statements. Selecting an account intersects the company scope with that account's owner; another company's account combined with a single-company filter is rejected. Companies are never hardcoded as PMO/13, and accounts are never hardcoded as 60.

Statement population is fetched in one bounded batch for all eligible accounts: statements covering the current or prior-week cutoff, plus latest older evidence. Original statements and current sources are batched. A snapshot must retain its signed hash/authenticated completion event, matching original namespace/amount/rows, original approved status and validated original document/scan/parse evidence. Existing `CashEvidence::statement` performs these shared proof checks, strengthened by explicit payload/header equality in the read adapter. No original proof checks are bypassed.

For a statement ending on cutoff, its closing balance is used once. When cutoff lies within a fully validated approved statement, position is its opening + validated credits through cutoff − validated debits through cutoff. This is a traceable bank-document prefix, not an inference from all unvalidated mutation rows. Opening and credit/debit detail refer to the chosen statement's start through the displayed balance date. All covering statements must agree on that position. Equivalent overlapping statements contribute once; disagreement or invalid evidence blocks that account with review status. Latest earlier statement is a labeled **saldo sementara**, excluded from verified totals.

The source of reserve is the latest **approved** budget snapshot for the same company/source/CompanyDB/account/environment/currency, exact cutoff and following Monday. Signatures, approved workflow, namespace and current master/source versions are checked. Draft budget does not count. Missing reserve remains null; explicit approved zero is valid. No unrelated older reserve is carried forward. Existing weekly budgeting requires Sunday cutoff; an arbitrary daily Ringkasan cutoff can therefore legitimately have no corresponding approved reserve.

Current bank free cash = validated current bank position − validated explicit reserve. This differs from the unchanged WC projected ending − reserve formula; no future AR, proposal funding, draft budget, or assumed zero reserve is added. Approval/funding eligibility still uses the existing strict engine and its historical GL requirements. A valid bank-document position does **not** establish SAP GL reconciliation or formal consolidated accounting.

Next-week AP uses signed approved selected invoice plan amounts, not `budget_ap` and not all SAP due invoices treated as guaranteed cash flow. Source invoice validation remains mandatory. AP sufficiency appears only if every selected account's bank/reserve/free cash/AP plan and selected companies' completeness are valid. Missing/stale plans withhold the insight. Reserve validation and AP invoice-plan validation are independent.

Totals use exact decimal sums over known account values. Known zero stays zero; no known values means null. A partial known subtotal is labeled and never becomes final. Contributions = each company's known bank subtotal / overall known subtotal × 100; denominator zero/unknown gives unavailable. Footer 100% is only meaningful against that known, nonzero denominator. Negative balances stay negative; pie/donut is withheld for negative company contributions or nonpositive/unknown total. Top three use the same company aggregation and stable ranking. A previous-week change requires complete same-scope current and prior positions and nonzero previous total; otherwise no change claim is made.

Internal transfers are present in each bank's evidenced ending balance and do not get added again as inflows. There is no ledger elimination or formal consolidation claim. Different currencies never share a sum; the filter yields a distinct native-currency result, with no invented exchange rate.

## In-memory result dictionary (no schema change)

| Field | Meaning |
|---|---|
| `company_ids`, `company_options`, `selection` | Authorized effective scope and filter options |
| `account_options`, `details` | Active selected-currency account rows; masked last-four only |
| `totals.accounts` | All active registered accounts in effective environment/currency/filter, including issues |
| `totals.active_accounts` | Active accounts with valid company/source/environment/COA mapping; separate from balance validation |
| `valid_accounts`, `reserve_accounts`, `free_accounts` | Separate proof coverage counts |
| `balance`, `reserve`, `free_cash` | Known exact subtotal or null; partial coverage labeled |
| `status` | `VALID`, `PARTIAL`, `MISSING`, `REVIEW_REQUIRED`; conflict/review has precedence |
| `opening`, `credit`, `debit`, `evidence_date` | Statement-prefix position detail; prior value stays separate |
| `statement_id`, `statement_snapshot_id`, `source_import_id`, `approved_at` | Traceable original bank proof references |
| `budget_snapshot_id`, `budget_reason`, `planned_ap` | Approved reserve/plan provenance or explicit missing reason |
| `reconciliation_status` | Explicitly unassessed by this view; never fabricated from bank-document validation |
| `chart`, `ranking`, `contribution` | Same exact company aggregate, no independent demo series |
| `captured_at`, `cutoff`, `previous_date`, `next_week` | Read time, bank position dates and separately identified plan week |

No new ERD table or durable field. Existing company→account→statement→approved snapshot and company/source/account→approved budget relationships are reused.

## Security, performance and rollback

All company IDs originate from `AccessControl::companyIds(working_capital.view)` and filters must remain subsets. No administrative finance bypass. Registered invalid accounts remain visible for repair but contribute no bank position. Source selection never mixes Testing/Production. The new global-context exception is GET-only and exact module/tab; stale source invalidation and POST revision guards remain unchanged. Account-detail source navigation uses the existing explicit source-context POST (CSRF and existing permissions) before opening the existing statement history, so a cross-company link cannot bypass the global source guard.

Read audit `cash.consolidation_viewed` stores allowed company IDs, environment, sanitized cutoff/currency description and counts; no raw account numbers, credentials or source document content. Normal existing view/auth/source-context audits remain. No finance mutation, approval, export/snapshot creation, SAP sync, SAP HTTP or SAP business write in this reader. WC approval/report endpoints are unchanged.

No application cache: each GET validates the current evidence/master state. Batch source/account/statement/original/budget selection avoids per-account balance selection and per-row SAP calls. Existing original-proof validators intentionally still validate each immutable document independently; this is not a claim of constant-query proof verification or a 60-account Production SLA. Bounds: 1,000 account options, 2,000 candidate statement snapshots and 1,000 budget versions; overflow refuses rather than silently truncates totals. Legends/incomplete tables have local scrolling; account details are expandable. Company permission for source-history links is batched once.

Rollback only the manifest's owned deltas: early controller branch, exact GET middleware context, conditional Blade include/return link, small WC JS mount hook and added read-only service/view/assets. Keep source/finance/audit data and all migrations. The separate Bank GL opening task changed protected dependencies concurrently; its files/proofs must be retained and are outside this rollback.
