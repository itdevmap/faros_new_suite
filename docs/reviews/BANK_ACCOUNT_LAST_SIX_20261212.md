# Six-character bank account display — scope before code

User requests last six digits for every bank account label throughout FAROS. Reuse encrypted account_number to derive a read-only last_six model accessor; retain existing last_four storage, hashes, account identity, permissions, snapshots and financial values. No schema/migration/data backfill. Explicit projected account queries must include encrypted account_number internally; hidden attributes remain excluded from JSON. Never reconstruct missing digits from last_four or expose full account number. Leading zeroes retained; absent/invalid encrypted source yields unavailable marker.

Owned scope: BankAccount accessor; display-only references in existing Blade account labels (statements/intake/history, Bank Matching/CommandCenter/Bank-to-GL, AR receipt bank selector, WorkingCapital/weekly/funding and reporting labels); related narrow account query projections; BankBalanceOverview safe last_six field, CashConsolidation current masked label, new report labels. Historical immutable captures retain original signed payload; do not rewrite reports or approvals. Add focused accessor/security and representative cross-menu display checks, inspect actual masked selector/screenshot, update manual and handover. Preserve pre-existing dirty code and user UAT; no phase advance or business logic changes. Rollback only new contextual deltas from preimages. Acceptance: same six-character suffix across current labels; no full number in rendered pages/JSON/logs; encrypted persistent identifiers unchanged; no N+1 lazy account lookups; unchanged tenant/source isolation and finance.


## Delivered

<!-- BANK_ACCOUNT_SIX_DIGITS_20261212 -->
12December2026: user-authorized six-character bank account suffix now shared by current FAROS labels. Added derived BankAccount.last_six from existing encrypted account_number, preserves leading zeroes; original last_four4column/hash/identity untouched. Missing/invalid ciphertext returns unavailable marker without query or invented digits; account_number/account_hash remain hidden in serialization.22Bladeviews across statements/history/bank/ARreceipt/WorkingCapital/weekly/funding updated; narrow Matching/CommandCenter account projections include encrypted source internally; overview safe suffix, cash consolidation and newly built report labels updated. Historical immutable captured reports retain original signed labels.

12focused tests/96assertions PASS: accessor/privacy/zero SQL; actual upload/history/Matching/Bank-to-GL; CommandCenter/narrow Matching; WC masked detail/all weekly tabs/AR search and export negatives. All Blade templates compiled.9actual authorized Production account labels verified six characters, full numbers absent from HTML/JSON, account table hash unchanged during view, no SAP HTTP/forms. Two static actual-component screenshots1366/390 inspected, selector expanded in QA DOM only, no page overflow after restoring extracted wrapper classes; not authenticated browser/businessUAT. No runtime CSS redesign, schema/migration/financial/SAPwrite/phase/UAT/worker change.28runtimefiles (22views+6PHP),3testfiles; manifest/preimages/contextual patch and evidence docs/evidence/bank-account-last-six/2026-12-12. Manual/review docs/guides/USER_MANUAL_BANK_STATEMENT.md and docs/reviews/BANK_ACCOUNT_LAST_SIX_20261212.md. User Ctrl+F5; no account re-registration needed. Preserve concurrent dirty work; rollback only owned deltas.
<!-- /BANK_ACCOUNT_SIX_DIGITS_20261212 -->


## Exact runtime ownership

- `faros-app/resources/views/workspace/operations/bank.blade.php`
- `faros-app/resources/views/workspace/operations/import-scan-history.blade.php`
- `faros-app/resources/views/workspace/operations/statements.blade.php`
- `faros-app/resources/views/workspace/operations/working-capital.blade.php`
- `faros-app/resources/views/workspace/pages/ar-receipt-checklist.blade.php`
- `faros-app/resources/views/workspace/pages/bank-balance-overview.blade.php`
- `faros-app/resources/views/workspace/pages/bank-command-center.blade.php`
- `faros-app/resources/views/workspace/pages/bank-filters.blade.php`
- `faros-app/resources/views/workspace/pages/bank-gl-analysis.blade.php`
- `faros-app/resources/views/workspace/pages/bank-master.blade.php`
- `faros-app/resources/views/workspace/pages/bank-matching-v2.blade.php`
- `faros-app/resources/views/workspace/pages/bank-summary.blade.php`
- `faros-app/resources/views/workspace/pages/bank-workbench.blade.php`
- `faros-app/resources/views/workspace/pages/cash-consolidation.blade.php`
- `faros-app/resources/views/workspace/pages/statements.blade.php`
- `faros-app/resources/views/workspace/pages/weekly-workspace.blade.php`
- `faros-app/resources/views/workspace/pages/working-capital.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/cutoff.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/editor.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/forecast.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/funding.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/invoices.blade.php`
- `faros-app/app/Models/BankAccount.php`
- `faros-app/app/Http/Controllers/BankMatchingController.php`
- `faros-app/app/Services/Reconciliation/BankCommandCenter.php`
- `faros-app/app/Services/Reconciliation/BankBalanceOverview.php`
- `faros-app/app/Services/WorkingCapital/CashConsolidation.php`
- `faros-app/app/Services/Reporting/ManagementReports.php`

Tests: new Unit/BankAccountSuffixTest, new Feature/BankAccountSuffixDisplayTest and single expected display assertion in existing CashConsolidationTest. Existing suite results: focused.xml6/37 + related.xml5/51 + compact.xml1/8 =12unique/96assertions, no skips. Related test scope restricted to display consumers: WC consolidation detail, weekly tab GET smoke, AR selection search GET and export formatting/privacy, not broad financial engine sweep. Synthetic tests rolled back in testing database; no actual account/role/approval changes. Source scan finds no last_four display references in application Blade; internal stored field remains intentionally4characters. All templates compile with artisan view:cache.

## Data dictionary / relationships

No physical ERD/schema change. Existing bank_accounts.account_number encrypted remains the sole complete identity; existing last_four varchar4 retained for compatibility. New last_six virtual read-only attribute derives last6characters per read, no persistence, no accessor-triggered SQL, no automatic model JSON append. Short legacy values return their existing characters, not invented padding. Missing/invalid ciphertext returns??????. Compact account catalog reads encrypted account_number in original authorized query; hidden serialization still omits complete number and account_hash. Overview adds display-only rows.last_six while retaining last_four contract. Current CashConsolidation.masked_account and new ManagementReports.account_label use same suffix. Frozen report payloads/hashes remain immutable and can retain original4digit labels; new captures use6. No rewrite of existing signed reports or financial proofs.

```mermaid
flowchart LR
 E[Existing encrypted account_number] --> M[BankAccount last_six accessor]
 M --> V[22 current Blade label consumers]
 M --> O[Bank overview and cash consolidation safe suffix]
 M --> R[New report labels]
 E --> H[Hidden from array / JSON]
 L[Existing last_four and account hash] --> I[Unchanged stored identity]
```

## Actual checks / operation / rollback

Engineering audit helper first attempted bank.statement.view without a company; existing AccessControl correctly denied and retained a security event. Corrected helper to authorize existing company1 grant explicitly; no role/permission bypass or finance mutation. Completion event separately authenticates manifest checksum.

Actual authorized actor4 Production upload catalog has9accounts, all six-character suffixes visible and full account numbers absent from rendered HTML/JSON. Two PMI BCA accounts formerly sharing2525 now visibly distinct by6characters; no public full identity printed/logged. Actual-display-checks.json stores counts/booleans and raw-table hashes only. Screenshot1366/390static components; dropdown size expanded solely in inspection DOM. Original extracted preview lacked wrapper class, initial mobile overflow corrected in QA harness by restoring application wrapper/min-width/reset, without changing runtimeCSS. No login browser/SAP/live posting/businessUAT assertion. Existing managed services untouched; regular web requests load accessor; no account upload/re-registration or worker restart required.

Helpers: bank-account-last-six-edit.py (one-time scoped edit/preimages), preview.php, screenshot.py, delivery.py, audit.php. Engineering audit binds file manifest hash; no finance action. No schema/migration added or applied, physical relationships unchanged. To rollback, reverse only contextual owned diffs and new virtual attribute; do not restore entire shared dirty controllers/services/views, alter encrypted source/last_four/hash or delete reports/audits. Keep earlier Bank-to-GL proof/latency work and independent concurrent changes. No new phase gate requested or opened.
