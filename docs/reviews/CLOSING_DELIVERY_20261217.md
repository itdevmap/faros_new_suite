# Closing — local implementation and partial SAP acceptance

17 December 2026 WIB. Implemented a new **Closing** menu with **Cash Flow**, **Profit & Loss**, and **Tren COA** in the existing Laravel application. The interactive implementation is reviewable locally. **Official SAP report acceptance remains incomplete**: source-specific P&L semantics, cash-flow method/query/template, complete opening evidence, and cross-SBU mappings are not yet proven. Missing values remain N/A. No new business phase/deployment or financial approval is opened.

The three supplied PNG references were opened directly before coding. Existing FAROS sidebar is preserved; new CSS is scoped to Closing. Six responsive P&L cards keep Gross/Operating/Net margins adjacent, with two decimal percentages and supported prior-month pp differences. COA search/multiple selection/tags, native SVG multiple series, legend toggles, per-SBU mode, dynamic matrix, hierarchical statements, right-side detail, server search/paging/totals and retained source journal are implemented. No screenshot is used as a static page.

## Evidence and focused impact

| Check | Latest result | Evidence |
|---|---|---|
| New Closing unit/feature contracts | 31 tests /195 assertions PASS | [latest full run](../evidence/closing/2026-12-17/phpunit-udf-final.txt), [JUnit](../evidence/closing/2026-12-17/phpunit-udf-final.xml) |
| Existing source context and report/RBAC regressions | 9 tests /96 assertions PASS | [run](../evidence/closing/2026-12-17/regression.txt) |
| Unique combined latest cases | 40 tests /291 assertions,0 unresolved failures | [per-case summary](../evidence/closing/2026-12-17/test-summary.json) |
| Native Chrome fixtures | 83 checks PASS,0 observed runtime exceptions,14 captures | [browser evidence](../evidence/closing/2026-12-17/browser.json) |
| Retained actual source arithmetic | 6/6 values equal independent raw-journal sums | [actual check](../evidence/closing/2026-12-17/actual-source-check.json) |
| Formatting/routes/migrations | Pint PASS;4 authenticated GET routes;38 existing migrations Ran | [Pint](../evidence/closing/2026-12-17/pint-final.txt), [routes](../evidence/closing/2026-12-17/routes-final.txt), [migrations](../evidence/closing/2026-12-17/migrations-final.txt) |

Impact is Closing and directly shared sidebar, global source handling, permission administration, original authenticated SAP reader and report access. Tests exercise exact company/source/environment/currency, cross-source journal, revoked/inactive user/company, tab/detail rights, malformed scope, altered COA/month/SBU detail, missing/partial periods, unknown mappings, native negative reversal amounts, duplicate journals/line IDs, source version drift, parent/child/group reconciliation, cash assignment equality, weighted margin/zero denominator, prior period, cache actor/filter/version separation, corruption/future clock, cold queue dispatch and superseded worker publication. Existing source/RBAC checks were selected by concrete dependency; no unrelated module/application sweep or business UAT was run.

Initial attempts are retained in [provenance](../evidence/closing/2026-12-17/run-provenance.json): inherited helper-name conflict, generator/mock identity fixture errors, a missing array in a manually constructed async test input, browser harness encoding/redeclaration errors, and the original real negative-debit rejection. These were corrected with assertions retained. A run waiting behind another tester's transactions was stopped only for the owned Closing process; other test/server/worker processes were preserved. Latest full Closing run passes. No overlapping retest assertions are added to the unique total.

## Actual SAP boundary and user UDF clarification

The actual check uses existing SMA/source2/version4/Production snapshot `3841020c-a775-4abe-8b85-5a780a12f9fe`, October–November2026, authenticated by the original full publication reader. Three COA identities (native revenue/expense classifications) produce six monthly values that equal independent raw journal arithmetic at four decimals. Four sampled values are nonzero and two are zero. This is **retained-source arithmetic**, not an official SAP statement comparison, live refresh, business UAT or Production readiness claim. Diagnostic full verification plus two scans took176.186seconds; no web latency/SLA claim. Web report/detail preparation therefore uses the existing display worker and bounded GET polling; uncached detail/search contexts can still require substantial verification time.

The user supplied TableID AACT/OACT aliases `AA_CF_OPERASIONAL`, `AA_CF_INVESTASI`, `AA_CF_PENDANAAN`, `AA_LB_PROFIT`, `AA_LB_COST`. All five corresponding `U_` properties were independently found with Y/N values on retained COA for all four active source records. Actual native revenue enum is `at_Revenues`; reader and fixtures use that verified value. [Inventory](../evidence/closing/2026-12-17/source-inspection.json) records separate source/environment/version and metadata availability. AACT was not accessed through an invented endpoint, and no direct HANA DML was issued.

Those aliases now drive a typed classification reader and appear as master facts in COA choices. Unexpected flag values fail closed; missing flags remain unknown. Group-CF codes remain opaque. The aliases alone do not establish that `AA_LB_COST` means HPP, whether `AA_LB_PROFIT` means Net Revenue, or whether Cash Flow is direct, indirect or a custom query. A follow-up clarification asks for those meanings and the SAP layout/query. No automatic report profile was installed from field names alone.

Current actual P&L and Cash Flow remain unavailable until verified report definitions exist. The implementation can consume explicit verified P&L mappings and native cash assignment definitions; it does not guess an indirect/UDF report. Native trend movements are available for verified revenue/expense account types, while balance-account values require declared basis and complete history. Same names across CompanyDB never merge without a declared consolidation key. No FX conversion, intercompany elimination or legal consolidation is asserted. SBU follows existing active company master and access; no new separate SAP dimension master was fabricated.

## Files, schema, access, and setup

Exact created/changed paths, hashes, ownership, preimages and evidence are in [delivery manifest](../evidence/closing/2026-12-17/delivery-manifest.json). Runtime ownership: new Closing controller,7 Closing services, setup command, display job, config,2 Blades,CSS/JS; seven shared hunks only in `routes/web.php`, `config/security.php`, `PermissionCatalog`, `GlobalSourceContext`, `ApplyGlobalSource`, `layouts/dashboard-v3.blade.php`, `operations-v3.js`. Also owned:5 focused test files,4 helper scripts, scope/manual/architecture/delivery, evidence and marked append-only continuation blocks. Concurrent Working Capital budget edits are excluded from ownership and rollback.

No migration/table/column/index/relationship changed. [Architecture/relationship diagram](../architecture/CLOSING_REPORTS.md) and [manual/mapping dictionary/formulas](../guides/CLOSING.md) describe the existing source relationships and disposable encrypted display contracts. The original SAP sync remains the only source acquisition path; Closing adds no SAP endpoint or business mutation.

Five new company-scoped permission definitions were installed locally using `faros:closing:install-permissions`; [setup evidence](../evidence/closing/2026-12-17/local-setup.json) confirms **zero Closing role grants**. Existing permissions/roles/company grants were not synchronized or reset. An administrator must assign a custom Closing reader role and existing Company Access as described in the manual. Configuration Admin is not automatically a financial reader. Once authorized, open the new sidebar item; direct route is `/closing`.

Source profiles live in `config/closing.php`, intentionally empty for live mappings until the report contract is verified. Each profile binds exact company/source version/environment/CompanyDB, currency evidence, report reference, actual accounts and sign/basis/group/consolidation mappings. Complete source proofs are still required before any figures are published. Known missing mapping/currency/coverage errors are surfaced without an unnecessary full financial scan.

## Visual review

All captures below are clearly marked **synthetic technical fixture — not live SAP/UAT**. Main desktop1440 and mobile390 include all tabs, panel closed/open; wide1800 verifies six KPI cards in one row; additional per-SBU capture verifies one COA with distinct company series. Desktop P&L/Trend and mobile P&L were visually inspected.

| Tab | Closed desktop | Open desktop | Mobile |
|---|---|---|---|
| Cash Flow | [capture](../evidence/closing/2026-12-17/cash-flow-1440-closed.png) | [capture](../evidence/closing/2026-12-17/cash-flow-1440-open.png) | [closed](../evidence/closing/2026-12-17/cash-flow-390-closed.png), [open](../evidence/closing/2026-12-17/cash-flow-390-open.png) |
| P&L | [capture](../evidence/closing/2026-12-17/profit-loss-1440-closed.png) | [capture](../evidence/closing/2026-12-17/profit-loss-1440-open.png) | [closed](../evidence/closing/2026-12-17/profit-loss-390-closed.png), [open](../evidence/closing/2026-12-17/profit-loss-390-open.png) |
| Tren COA | [capture](../evidence/closing/2026-12-17/coa-trend-1440-closed.png) | [capture](../evidence/closing/2026-12-17/coa-trend-1440-open.png) | [closed](../evidence/closing/2026-12-17/coa-trend-390-closed.png), [open](../evidence/closing/2026-12-17/coa-trend-390-open.png) |

[Per-SBU mode](../evidence/closing/2026-12-17/coa-trend-sbu-1440-open.png), [wide six-card P&L](../evidence/closing/2026-12-17/profit-loss-1800-closed.png). No exact pixel-identity claim. The original reference PNGs and all unrelated user files remain untouched.

## Audit and rollback

Signed audit actions cover permission installation, report/detail/journal access, denied access through existing AccessControl, display preparation/failure, plus engineering completion and retained-source inspection. Payloads contain hashes, scopes/counts and sanitized reason codes; no credentials/tokens/partner PII. [Completion proof](../evidence/closing/2026-12-17/completion.json) binds the manifest and is an engineering audit, not a human financial approval.

Rollback only new owned files and owned shared hunks using [reverse-checked patch](../evidence/closing/2026-12-17/owned.patch) and exact preimages. Preserve concurrent Working Capital work, original images, financial/source/audit histories and all role grants. Do not fresh/seed/migrate down, delete filled evidence, flush global cache, purge unrelated queues or stop healthy workers. Already-referenced permission rows stay; revoke rights through audited administration when appropriate. Let any owned display jobs finish before removing their class.

Review request: inspect the UI and provide the remaining report semantics/template/sample company-period for official SAP comparison. This is an acceptance/data request, not a repeated implementation or deployment permission gate. Canonical business UAT remains unchanged.
