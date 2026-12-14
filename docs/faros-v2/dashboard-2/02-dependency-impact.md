# Dependency impact / ownership

| Component | Classification | Impact / check |
|---|---|---|
| `/dashboard`, WorkspaceController, DashboardPage | NO CHANGE | Existing route, default and financial calculation retained; canonical Dashboard regression |
| `layouts/dashboard-v3.blade.php` | EXTEND SAFELY | Two authorized Dashboard children; Dashboard 2-only header/class; existing menu order retained |
| GlobalSourceController, ApplyGlobalSource, global-source-picker | EXTEND SAFELY | Whitelisted Dashboard 2 return destination and financial GET scope; existing source isolation retained |
| AccessControl / company grants | REUSE | Intersection reports.view + bank.statement.view + bank.match.view; export also reports.export |
| BankAccount / Company / SapDataSource | REUSE | Active accounts, native currency, encrypted identity displayed last six only; no master mutation |
| StatementEvidence / approved statement snapshots / AuditTrailService | REUSE | Original scan/parse/identity validation plus signed immutable approved payload; no new balance source |
| BankBalanceOverview / BankWorkspaceProjection / BankDisplayReadScope | REUSE | Existing historical GL/opening calculation, authenticated source and deferred projections; exact balance date preserved |
| DashboardDisplayProjection / WarmDashboardDisplay | EXTEND SAFELY | Separate bank_consolidation kind, encrypted actor/scope/version-bound display, original queue |
| DashboardDisplayVersion | REUSE | Financial dependency digest including permission/source/evidence/private-file/code changes |
| BankMonitoringProjection | REUSE | Authenticated matched/finalized counts, separate from account balance classification |
| BankBalanceConsolidation, BankConsolidationController | ADD NEW | Read-only preparation and scoped page/CSV |
| Bank statement/parser, matching, approval, AR, AP, weekly budget, SAP sync/client | NO CHANGE | Shared-shell navigation regression and no-SAP/no-finance-write checks; no engine changes |

Only owned hunks may be rolled back. Preimages include dirty baseline shared files. `public/js/operations-v3.js` additionally imports one Dashboard 2-only mount; existing mounts are retained. No deployment, schema, role, financial policy, approval or canonical UAT changes.

Test-only follow-up ownership: `tests/Feature/CanonicalFinancialPageTest.php`, positive WC view/marker expectation updated for its existing weekly operational tabs after the retained initial run exposed a stale expectation. Financial/security negatives and source/future-actual checks are preserved; no WC runtime change. Preimage is saved before this test edit. Runtime shared count: 7 files (six preimages plus two-line operations-v3 import/mount delta); with five new runtime files this is 12 runtime files total. Two tests bring code inventory to 14.
