> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Global source selection correction — 23 November 2026

Scope before coding: global source/company application in Working Capital and navigation among its existing tabs. Related checks: shared selector on Statements, Bank, AR/AP and Dashboard; only source isolation/navigation tests, no financial engine sweep.

Ownership: ApplyGlobalSource.php (remove WC-only broadening); GlobalSourceTest.php, CashConsolidationTest.php and WeeklyWorkspaceTest.php (selection/scoping contract); focused browser helper and documentation. Preserve all other prior delivery edits.

Acceptance: explicit SAP/company selection survives redirect, refresh and tab navigation; rendered picker and queried accounts match the stored context. All-company consolidation requires deliberately choosing FAROS Testing/all permitted companies. Wrong source/company/environment and stale write revision remain blocked; reads do not mutate finance or call SAP.

Rollback: reverse owned hunks using docs/evidence/source-selection/2026-11-23/preimages, after checking intervening edits. Never restore entire shared files over later work or revert finance/audit data. No migrations or ERD changes. Existing 33 migrations Ran. Git unavailable: use scoped hashes/preimages/diff. Phase09 remains active.

Root cause confirmed in code: WC GET middleware replaced effective company_id/source_id with null while preserving the stored session. This broadened data queries and made the toolbar render FAROS Testing after a successful SAP selection. This correction supersedes the old automatic all-source WC GET contract.

## Implementation and evidence

Only runtime change: `faros-app/app/Http/Middleware/ApplyGlobalSource.php`, removing automatic null company/source override. Existing controller, RBAC, source version and POST revision enforcement remain. Picker, scoped Eloquent queries and injected request filters now share the stored context. The old unused Ringkasan-origin fallback remains harmless; no Blade/theme modification is needed.

Tests changed: `GlobalSourceTest.php` adds real apply/redirect plus all nine tabs, checks exact account IDs (another source in the same company excluded), explicit all-source/company-only selection, wrong source/company/environment, unchanged workflows and zero SAP requests. `CashConsolidationTest.php` and `WeeklyWorkspaceTest.php` replace their previous automatic-broadening expectations with explicit scope expectations. No financial negative test removed.

Baseline: the existing cross-module source-persistence test failed at the WC source ID before the fix (`baseline-test.txt`). Final focused suite: **15 passed / 280 assertions**, 273.10 seconds, isolated guarded MySQL Testing (`tests.txt`). Covers GlobalSourceTest and three directly related WC scope/revision tests. Four edited PHP files pass lint; browser helper passes Python compilation. No broad unrelated module sweep.

Audit coverage: existing `source_context.changed/rejected/invalidated` and `cash.consolidation_viewed`/`cash.weekly_workspace_viewed` events remain; test suite verifies the authenticated audit chain. Engineering change recorded through preimages, hashes, contextual diff and this review. No direct financial approval or data mutation is part of the fix.

Relationship unchanged: Apply selection → stored session revision/company/source/environment → middleware effective context → picker + query scopes + request filters → WC read models. Approved plans, statement evidence, AR/AP analysis and tables are unchanged. No migration/ERD impact, SAP call/write, worker restart, role reset or Production deployment. UAT checklist not changed: technical checks do not certify business UAT.

## User steps

1. Refresh FAROS with Ctrl+F5.
2. Select company SMA and SAP SMA · Testing, then **Terapkan Global**.
3. Confirm both remain selected after opening the WC tabs. No logout or re-sync required.
4. For group consolidation, explicitly apply **Semua yang diizinkan** and **FAROS · Testing · semua sumber**. A local filter cannot broaden an applied single-company/source scope.

Limitations: browser checks use owned synthetic Testing fixtures, not the user's authenticated local session or live SAP. Missing statements/Holding configuration from the prior WC delivery remain separate input requirements.

## Browser result and screenshots

Final normal-login Chromium verification **26/26 PASS**, no JavaScript errors. Real Apply Global, SPA clicks across all nine tabs, persistent source/company after refresh, company-only selection, explicit all-source selection and three-company consolidation, related Statements navigation and zero financial HTTP mutations. Screenshot inspected: toolbar source/company and local scope agree (one company/account in the SAP case). Owned fixture identities retired and owned server/browser stopped. See `docs/evidence/source-selection/2026-11-23/browser/results.json`.

- SAP applied: `docs/evidence/source-selection/2026-11-23/browser/sap-source-applied.png`
- Explicit consolidation: `docs/evidence/source-selection/2026-11-23/browser/all-source-consolidation.png`

The screenshots are synthetic isolated Testing, clearly labeled QA, not actual SMA or SAP live proof. No theme/layout changes made. Earlier `browser-attempt-1` and `browser-attempt-2` retain failed harness evidence: socket/readiness timeouts, no completed scope checks; second run logged a 30-second PHP database timeout while another Testing suite overlapped. Exact blocking query/lock owner not captured. Both retired owned fixtures safely. Final harness uses login intended `/context`, waits for a nonempty applied revision before navigation, and allows a longer timeout only for its isolated test server/CDP; application runtime configuration unchanged. Final successful run occurred after the overlapping suite ended. Do not count initial incomplete attempts as passed.

All acceptance checks complete locally; no outstanding code changes for this reported source reset. Actual browser-session business UAT remains the user's verification, and existing missing financial-source inputs are unchanged.
