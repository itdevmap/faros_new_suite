# Bank header movement differences for all accounts

Pre-code scope: Rekonsiliasi Bank shared summary difference card and directly related Bank-to-GL drill-down only. Own BankWorkspaceSummary portfolio read, shared bank-summary Blade/new partial/CSS, async pending response and focused tests. Preserve concurrent dirty matching/approval work.

Acceptance: all active accounts authorized within exact selected company/SAP source/environment, last-six masked labels, per-account movement difference/window/currency and working drill-down. Currency/date groups only; missing evidence never zero, partial subtotals explicit; opposite differences not hidden by net total. Shared COA blocks misleading total. Reuse existing signed displayComparison/async daily projection; never multiply synchronous full-source builds. Counts for selected account and financial workflow unchanged.

Rollback: reverse owned hunks only from evidence preimages. No schema/migration/phase/SAP writes/finance changes. Test focused summary/account scope/missing evidence and existing Bank-to-GL arithmetic.

## Delivered

Shared header now shows movement totals for all active bank accounts on the same company/SAP source/environment, with a full-width account breakdown immediately below the four KPI cards. Each proven account links to Bank-to-GL with its own exact approved statement ID and period. Three matching-status cards remain selected-account scope and the footer explicitly distinguishes scopes. All labels retain masked last six digits.

Display aggregation reuses original displayComparison, signed statement/scan/SAP evidence and Decimal arithmetic. Group by native currency AND actual comparison window; mixed windows/currencies never merged. Missing evidence remains NULL, visible with reason and subtotal label. Shared COA excluded from totals, explicitly explained. Sum of absolute per-account differences reveals offsetting positive/negative differences; zero net does not mean all accounts match.

Initial page defers other-account comparisons to existing read-only summary refresh so navigation incurs account enumeration only beyond the existing selected-account read. Background API uses daily encrypted projections and existing unique warming jobs; other accounts never force synchronous full-source rebuild, and unused prior trend comparisons are skipped. Existing source-revision guard retained; bounded read-only request timeout30seconds. Full four-account background read measured12.723seconds in this local run (initial13.147seconds); this is not a page navigation SLA. No shared proof shortcuts or trusted financial cache introduced.

Actual SMA/company1/source2/Production snapshot through12December: all4same-period1-10December comparisons ready. BCA005454 +150000000; BCA5521330; JATIM177778 -300005000; PANIN020421 +150000000. Net -5000.0000, absolute600005000.0000. Original90matched/17review/2unmatched/109total unchanged;90finalized/0pending. Reconciliation worker3384 retained, warming jobs drained; no worker duplication/restart, new financial approval/allocation, source/role change or SAP request/write.

## Evidence and impact checks

Latest focused coverage:20unique cases/115assertions PASS (summary.xml plus portfolio-visual-final.xml). Existing signed state, source/permission, comparison-engine equality, statement cutoff and missing-proof regressions retained. New tests cover exact account source/environment isolation, missing account evidence, masked labels and working link generation, async defer preserving counts, Decimal offset exposure, currency/date separation, shared COA exclusion, all-unknown not zero. Initial narrow run retained separately; no unrelated full sweep/UAT status edits. PHP lint and JS syntax check pass.

Actual authorized Blade component rendered in isolated Chromium at1366x900 and390x1000; four account rows/four detail links, net-5000, no horizontal overflow, no account-list clipping for current four accounts. Desktop visually inspected and layout revised from tall single-column card to full-width breakdown. Static component screenshots are not authenticated-browser/business UAT. visual-checks.json, actual.json/html and summary-1366/390.png retained; initial pending state retained in actual-initial.json. Larger account scopes remain scrollable.

## Files, relations and rollback

Owned runtime: faros-app/app/Services/Reconciliation/BankWorkspaceSummary.php; app/Http/Controllers/BankReconciliationController.php; resources/views/workspace/pages/bank-summary.blade.php and new bank-movement-overview.blade.php; public/css/bank-summary.css; public/js/bank-summary-refresh.js (all under faros-app). Tests: existing BankWorkspaceSummaryTest.php and new Unit/BankMovementGroupsTest.php. Helpers: scripts/bank-all-account-movement.php and -screenshot.py. Docs: this review, BANK_SUMMARY_CARDS architecture, BANK_GL_ANALYSIS guide, current phase/decision/handover.

No migrations or ERD schema change. Existing relations only:

```mermaid
flowchart LR
  Scope[Authorized company + source + environment] --> Accounts[Active BankAccounts]
  Accounts --> Statement[Latest applicable approved statement]
  Statement --> Comparison[Original signed displayComparison]
  Comparison --> Groups[Decimal groups by currency + exact period]
  Groups --> Summary[All-account total and offset warning]
  Comparison --> Rows[Account breakdown and exact Bank-to-GL links]
```

Reverse only owned deltas using saved preimages. Never restore whole shared dirty files or undo prior financial approvals. Delete only new task-specific files if reverting; preserve original source, signed snapshots/audits and unrelated work. Existing phase unchanged. No new phase approval requested.
