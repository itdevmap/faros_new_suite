# KMK liquidity correction - implementation report

18 December 2026. User-authorized local correction of MAP PANIN KMK presentation in Working Capital; no phase advance or production deployment.

## Result

MAP PANIN account15 / source4 / Production / suffix070059 is explicitly KMK. At verified cutoff10Dec2026, used KMK is Rp9.912.511.399,13, operating cash in that negative facility is Rp0,00, and the original signed statement remains -Rp9.912.511.399,13. MAP operating cash over four accounts is Rp125.265.587,31. Known group operating cash is Rp1.276.239.193,56; this is a partial subtotal because PTI has no active IDR account. Missing plans do not become zero forecasts.

Management cash and borrowing are separate per account, with original signed source visible in detail and Bank-to-GL unchanged. Existing debt is not an automatic Holding obligation; unverified additional credit use cannot submit for approval. Native cash funding guards, source isolation and immutable approved baselines remain.

## Implementation and ownership

Reused bank account identities, signed statements, original forecast, approved plans, audit, role/source middleware and prepared worker. Added three metadata columns to bank_accounts, no money column/table/index/FK. The presentation version is independent of account/source finance versions. Schema, ERD, formulas, rollback and user guide: [contract20](20-kmk-liquidity.md).

Existing files changed (owned hunks only; prior budget and concurrent Closing changes preserved):

- `faros-app/app/Http/Controllers/WeeklyWorkspaceController.php`
- `faros-app/app/Services/WorkingCapital/CashConsolidation.php`
- `faros-app/app/Services/WorkingCapital/WeeklyFunding.php`
- `faros-app/resources/views/workspace/pages/weekly/budget-overview.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/budget-kpis.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/budget-drawer.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/cutoff.blade.php`
- `faros-app/resources/views/workspace/pages/cash-consolidation.blade.php`
- `faros-app/public/js/weekly-budget-detail.js`
- `faros-app/routes/web.php`
- `faros-app/app/Services/WorkingCapital/CashWorkflowService.php`
- `faros-app/app/Services/WorkingCapital/WeeklyOverview.php`
- `faros-app/resources/views/workspace/pages/weekly/funding.blade.php`
- `faros-app/app/Services/WorkingCapital/WeeklyPlanning.php`
- `faros-app/app/Services/WorkingCapital/WeeklyCashProjection.php`
- `faros-app/resources/views/workspace/pages/weekly-workspace.blade.php`
- `faros-app/app/Services/WorkingCapital/WeeklyScopeReport.php`
- `faros-app/resources/views/workspace/pages/weekly/reports.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/funding-positions.blade.php`

New runtime/test/helper files:

- `faros-app/app/Services/WorkingCapital/AccountLiquidity.php`
- `faros-app/app/Http/Controllers/AccountLiquidityController.php`
- `faros-app/database/migrations/2026_12_18_000001_add_bank_account_liquidity_designation.php`
- `faros-app/tests/Feature/AccountLiquidityTest.php`
- `faros-app/tests/Unit/AccountLiquidityTest.php`
- `faros-app/resources/views/workspace/pages/weekly/liquidity-summary.blade.php`
- `faros-app/resources/views/workspace/pages/weekly/liquidity-settings.blade.php`
- `scripts/kmk-liquidity-runtime.php`
- `scripts/migrate-kmk-liquidity.php`
- `scripts/kmk-liquidity-db-state.php`
- `scripts/kmk-liquidity-browser.py`

The shared legacy CashWorkflowService change is limited to preventing KMK from bypassing the two-leg liquidity policy through the old funding API. UI event updates also refresh the daily cash table and footer with the chart to avoid stale draft numbers.

## Verification

Final latest-case register: **30 unique tests /244 assertions PASS; native Chrome36/36 PASS;17PHP syntax checks PASS; owned reverse patch check PASS.** No full-application sweep or business-UAT pass is claimed.

Canonical case-level test evidence is `docs/evidence/kmk-liquidity/2026-12-18/test-register.json`; it records the latest result per unique case with its JUnit source. Earlier failures remain in the same directory. The broad focused run initially had one fixture export-role rejection; the approved-baseline export fixture was corrected to use the existing authorized approver, without changing grants or production policy.

Native Chrome evidence: `browser.json`; screenshots budget/drawer1672x941,768x941,390x941 plus Ringkasan, Cutoff settings and Funding1672x941. Actual authorized read-only Blade, with a separate browser-only draft fixture. All browser financial POSTs disabled. The new designation form was also verified through real isolated-test HTTP with current source revision; absent/stale revisions and wrong environment are refused. The canonical source-fields partial was reused so the UI save carries its required source revision. Screenshots visually reviewed; no page overflow. Comparison: [before/master/after](../../evidence/kmk-liquidity/2026-12-18/visual-comparison.html). Green Premium retained; compact new KMK disclosure is an intentional addition without a dedicated master. No pixel-perfect or business UAT claim.

Local actual proof: runtime-applied.json and runtime-read.json, plus runtime-cutoff.json for source-bound settings. All five finance table hashes and bank account identity/source version remained equal; the exact classification audit event authenticated. Other account designations were not changed. No SAP request or business write, payment/transfer execution, source balance rewrite, or approval change.

Managed display queue: initial PREPARING returned in0.7554s, READY in9.8569s including preparation and polling, warm metadata reads0.494-0.508s, requester peak85,983,232bytes (82MiB). Actual local CLI, not browser/network SLA. Cold direct CLI worker preparation/render was22.51s initially and7.88s on final repeat; preparation remains in the existing worker. Ringkasan direct final render1.17s. No DB buffer/RAM/worker concurrency increase. Full source evidence checks retained.

## Limits and handover

KMK limit/drawability and separate drawdown/repayment policy have not been supplied or verified; no available-facility amount is invented. Additional credit utilization may be saved as a disclosed draft, but its approval is blocked. Current forecasts still require actual weekly plans and reserve; PTI missing-account status stays explicit. Existing principal is only repaid through an explicitly planned/verified repayment workflow, never by changing a display value.

Migrations applied only to this exact local instance and isolated test DB using the existing setup mechanism; runtime credentials/grants unchanged. Rollback: reverse only owned patch hunks after preserving other work; retain the additive metadata/audit and use the audited classification setting to undo a designation. Financial snapshots remain unchanged. Dashboard2/Closing/source reconciliation preserve original signed balances. Canonical UAT and phase approvals were not changed.
