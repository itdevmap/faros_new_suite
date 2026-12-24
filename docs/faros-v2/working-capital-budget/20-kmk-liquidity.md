# KMK liquidity correction ? scope and contract

Authorized 18 December 2026: MAP PANIN is a working capital credit account. Correct management presentation without erasing original negative bank evidence.

REUSE: bank_accounts identity and namespace; approved statements; Decimal; weekly plans, frozen snapshots and existing funding validation; existing audit and RBAC.
EXTEND SAFELY: explicit bank account liquidity designation with its own optimistic version; management-only cash/credit breakdown in Working Capital Ringkasan, Budget Mingguan, cutoff and holding positions.
NO CHANGE: Bank/GL signed balances, SAP, statement parser, historical approved plans, actual matching, Closing and Dashboard 2 source balances.

Before coding: exact runtime paths/preimages recorded under docs/evidence/kmk-liquidity/2026-12-18/scope.json. Only this corrective scope is active; no phase/gate advancement.

Acceptance: classified KMK balance b presents operating cash=max(b,0), used KMK=max(-b,0). Ordinary account negatives remain signed. NULL stays NULL. Account cash minus utilization equals signed source, by company/currency/cutoff. No inferred credit limit. Future receipts into a negative facility repay utilization first. Additional credit utilization is disclosed separately, not assumed drawable and not an automatic holding request. Funding cannot originate/terminate directly in a KMK account without separately supported repayment/drawdown policy. Source and approved plan finance data remain immutable. Reclassification needs admin.companies plus company-scoped working_capital.view, explanation, and optimistic lock, with signed audit.

Rollback: owned deltas only; retain columns/data/audit; restore designation via audited setting, never alter approved evidence. Source and business snapshots remain immutable.

## Data dictionary and relationships

Additive migration `2026_12_18_000001_add_bank_account_liquidity_designation.php`, three non-financial metadata fields on existing `bank_accounts`:

| Field | Type/default | Meaning |
|---|---|---|
| liquidity_type | varchar(20), operating | Explicit operating/kmk classification. Never inferred from bank name or a negative amount. |
| liquidity_version | unsigned integer, 1 | Separate optimistic version. Does not change source account version or historical approved plans. |
| liquidity_reference | nullable varchar(500) | Finance rationale, escaped in HTML, captured in signed audit description. |

No new tables, money columns, indexes, foreign keys, permissions, loans or limits. Existing account PK and company/source/currency indexes reused. Columns retained on rollback; migration down refuses a destructive drop. Runtime DB credentials remain restricted; local and isolated test migrations used the existing exact-loopback setup mechanism in a process only. No persisted grants or credential changes.

```mermaid
flowchart LR
  C[Company / SAP source / environment / currency] --> A[Existing bank_accounts]
  A --> L[Liquidity type + separate version + Finance rationale]
  A --> S[Immutable approved statement / signed bank balance]
  L --> M[Management cash / KMK breakdown]
  S --> M
  S --> R[Original Bank-to-GL and frozen plans]
  L --> E[Signed audit old/new classification]
  M --> W[Weekly company table / drawer / daily cash / funding]
```

## Calculation and controls

For an explicitly classified KMK account: cash=max(signed balance,0); utilization=max(-signed balance,0). For an ordinary account, original negative cash remains negative. Missing balances remain unknown. Split per account before company aggregation, never clamp a company's net total. Cash minus utilization equals signed bank balances. Currency and cutoff remain separate.

Projected cash is derived from the original signed weekly forecast, not a fresh cash-zero-based forecast. This ensures receipts into an overdrawn KMK reduce utilization before producing cash. Daily bridge: cash closing = cash opening + receipts - payments + funding in - funding out + change in KMK utilization. Additional utilization is a separate peak against initial utilization; an absent plan leaves this unknown. No unverified limit or unused facility counts as cash.

Existing KMK principal is not an automatic holding deficit. New extra credit use remains a clearly marked unverified draft and is blocked at submit/review/approve without supported limit evidence. Both new holding legs and legacy funding capacity reject KMK as a direct source/target without a separate drawdown/repayment policy. Normal cash funding, reserves and obligations retain their guards. Approved signed snapshots are not restated. Scope exports add explicitly labelled `liquidity_current` breakdown alongside frozen signed results.

## Manual guide

1. Open Working Capital, apply company/environment/currency and cutoff. Use Ringkasan or Budget Mingguan for operating cash and separate KMK usage.
2. Expand Rincian rekening KMK for original signed source, account suffix, classification rationale and version. Click company opening for per-account cash/usage/source drilldown.
3. An authorized admin with company-scoped Working Capital access can use Saldo Cut-off > Klasifikasi rekening. Select type, give Finance rationale and save. Stale versions are refused; source/identity changes, cross company/environment/source, lack of grants or invalid master are refused server-side.
4. Statement balance, reconciliation, official approved baselines and loan reality stay unchanged. Use ordinary cash accounts for holding planning. Do not use the displayed debt as an automatic transfer instruction.
5. Existing principal, fees and interest become cash outflow only through the controlled relevant repayment schedule/plan. No automatic debt discharge or SAP/bank execution.

## Actual local correction

Only MAP / Production / source4 / PANIN account15 suffix070059 was classified, using the user's explicit confirmation. Cutoff10Dec2026 source balance remains -9,912,511,399.1300; displayed used KMK is +9,912,511,399.1300. MAP operating cash across its four accounts becomes 125,265,587.3100. Known group cash is 1,276,239,193.5600; net signed bank subtotal stays -8,636,272,205.5700. Group is PARTIAL because PTI has no active IDR account. This issue does not manufacture that missing company's balance or absent approved weekly budgets.

Authenticated designation event: `1262057e-f326-4ff0-8449-7bc05b0409cd`. Original account identity/source version preserved. Five financial tables retain their full hashes (7 workflows,0 cash snapshots,649 bank transactions,786 reconciliation cases,14 approved statement snapshots). Only intended account classification plus normal view/technical audit changes. No SAP transport was allowed by the runtime verifier.

## Verification provenance and limits

See `docs/evidence/kmk-liquidity/2026-12-18/`. Initial test failures were fixture-only: admin initially lacked WC scope; a self-grant was rightly rejected and replaced by an independent fixture admin; an adjacent inconsistent statement opening was correctly rejected and replaced by a separate covered period; a freshly created fixture account had an unrefreshed default version. Guards were retained. An early shell command used the app working directory with a root-relative fixture path and made no edit; its ensuing rerun retained the old failed fixture. All attempts remain in evidence.

Actual native Chrome captures use authorized local read-only rendered Blade and no financial POST, plus a labelled browser-only synthetic draft for receipt/payment recalculation. These are technical tests, not business UAT, live SAP proof, legal/accounting certification or deployment approval. Green Premium shell retained; new compact KMK disclosure has no dedicated master visual reference and is not claimed pixel-perfect. Dashboard 2, Bank/GL, statement parsing and Closing source calculations are outside this correction and retain signed balances.

Final focused evidence:30 unique latest technical tests/244 assertions PASS, native Chrome36/36 PASS. Source-bound form HTTP verified including absent/stale revision and wrong environment. The initial approved-export fixture used a Finance staff without export rights and was rightly denied; rerun uses the existing authorized Finance approver. Production grants were not changed. Final UI review added the canonical source-fields partial to the new setting form; all current revision tests pass. See report21 and case-level test-register.json; older failed attempts retained.
