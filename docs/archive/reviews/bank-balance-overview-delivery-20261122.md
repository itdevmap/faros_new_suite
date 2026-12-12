> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank-to-GL company balance overview ? delivery 22 November 2026

Request implemented in existing Bank-to-GL above the four original comparison metrics. Scope, ownership, acceptance and rollback were recorded before coding in BANK_BALANCE_OVERVIEW_SCOPE_20261122.md. Phase unchanged. No migration, schema change, SAP transport, financial write, approval or matching-engine change.

Before: only selected-account movement/closing cards. After: company/source/environment/date header; currency-separated company bank/GL totals, known subtotals and coverage; all active source accounts, masked account identity and linked COA, bank/GL closing, difference and evidence status. Shared COA contributes once to GL total, no inferred per-account shared-COA difference. Original analysis preserved.

Bank requires original validated approved statement, signed immutable approved snapshot, matching account/company/environment/currency and exact end date. GL reuses authenticated publication and daily BankWorkspaceProjection/BankReconciliation lines; complete-history rule identical to existing comparison. Other-account cold projections enqueue existing unique display warmer instead of synchronous full-source rebuild. Pending shows loader and read-only refresh link. Historical evidence gaps skip unnecessary projection work. Account/source filters retain GlobalSourceContext; bank.match.view is enforced inside service. No raw bank number or PII exported.

## Read relationships (no ERD/schema change)

```mermaid
flowchart LR
 U[User company permission and global source] --> S[Authenticated SAP snapshot publication]
 S --> A[Active accounts of same company/source/environment]
 A --> B[Approved statement snapshot and original scan/parse evidence]
 A --> C[Registered COA mapping]
 C --> G[Authenticated daily GL projection and complete-history proof]
 B --> V[Company totals and account detail at one explicit date]
 G --> V
 V --> D[Currency-separated totals; unique COA; explicit unknowns]
```

## Focused evidence

- Final sequential run:8cases/74assertions PASS (5new overview cases plus3direct original BankGlAnalysis regressions). Covers all source accounts, incomplete/missing statement totals, date/currency isolation, inactive/other-source exclusion, complete and missing historical proof, negative/shared GL, pending projection, permission/cutoff/stale source, original arithmetic and no financial/SAP writes. Initial fixture test incorrectly changed mocked first-journal history as well as period rows; corrected fixture retains original earliest journal. Initial failure preserved. An intermediate passing run overlapped browser fixture lifetime, so final suite was repeated sequentially; intermediate logs retained, not counted twice.
- Native synthetic Testing browser:9checks PASS,3screenshots (1672/1280/390). Normal login and source selection; company totals/detail, placement above original cards, responsive no page overflow, no financial POST and no JavaScript exception. QA company/grants retired and owned browser/server processes stopped. Existing local services retained.
- Actual retained SMA Testing service read:2accounts,1approved bank balance, bank subtotal64154337.3800, global bank total null;2mapped COA with unproved GL, global GL/difference null. Read0.122s (one local sample, not HTTP SLA). See actual.json. actual-component.png is an explicitly labeled component preview of actual read-model output, not an authenticated-browser screenshot. Browser screenshots use synthetic QA values, not SAP live.
- Local finance/security before/after unchanged:5cases/5snapshots/223allocations,9AR/3APruns; no role/grant changes; queue0. Original engines and immutable financial histories not modified. Migrations33/tables72. Audit chain checked separately in consistent read-only transactions. User workspace view audit now records overview account count, without financial/PII payload. Engineering delivery audit binds manifest and evidence.

## Changed files

Application: app/Services/Reconciliation/BankBalanceOverview.php (new); app/Http/Controllers/BankReconciliationController.php (additive read/audit/view variable); resources/views/workspace/pages/bank-gl-analysis.blade.php (include); resources/views/workspace/pages/bank-balance-overview.blade.php (new); public/css/bank-balance-overview.css (new); tests/Feature/BankBalanceOverviewTest.php (new), all under faros-app/.

Guides/status: docs/guides/BANK_GL_ANALYSIS.md, docs/CURRENT_PHASE.md, docs/DECISION_LOG.md, docs/HANDOVER_LOG.md; this report/scope; scripts/bank-balances-{audit,preservation,check,sign}.php and bank-balances-browser.py; evidence manifest lists all owned paths and hashes.

Impact limited to Bank-to-GL, directly related statement evidence/account mapping, daily GL display projection and original comparison. No AR/AP/Working Capital/full-application sweep or UAT acceptance update. Existing shared Matching latency and BankGlAnalysis work retained.

## Operation, limitations and rollback

Reload Rekonsiliasi Bank ? Bank-to-GL (Ctrl+F5 if stylesheet cached). Choose company/source globally; totals describe that one source/company and registered active accounts, not all companies consolidated or all SAP cash GL accounts. Use same date and currency. To complete actual SMA totals, obtain approved same-date statement for account ending2133 and verified complete historical GL evidence; partial activity and current COA balance are not certified historical closing. No data manufactured to fill gaps.

Preimages ZIP, SHA manifest and owned diff under docs/evidence/bank-balances/2026-11-22/. Roll back new files/owned hunks only after checking for newer changes; never whole-file restore shared controller/docs. No data rollback or migration required. Work is implemented and technically verified; user/business acceptance remains separate.
