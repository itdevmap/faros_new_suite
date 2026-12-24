# Working Capital budget workspace — audit, 17 December 2026

Authorized maintenance within the current phase; no phase transition or production deployment. Existing user request authorizes implementation and focused verification.

## Ownership and acceptance contract

Own only WeeklyWorkspaceController, additive WeeklyBudget display/projection classes and job, weekly workspace Blade/CSS/JS, focused tests/scripts and this documentation. Preserve other contributors' files, including untracked docs/ui-reference/closing/. No schema change planned. Rollback: revert only this task's owned hunks/new files; expire its namespaced display cache. Never roll back financial documents or snapshots.

Acceptance: six existing main tabs; permission-scoped companies/accounts; six clickable KPIs and company balances; right detail drawer; original partial invoice selection, non-AP costs, save/review/approval; seven-day projection preserving unknown/negative values and daily shortfalls; existing two-leg holding workflow and approved actual baseline; prepared HTTP reads without SAP calls; documented functional, visual and performance evidence with explicit gaps.

## Exact source inventory and reuse

| Classification | Existing source | Decision |
|---|---|---|
| REUSE | faros-app/app/Services/WorkingCapital/WeeklyPlanning.php | Canonical immutable version, allocation capacity, concurrency, permission and transition engine |
| REUSE | WeeklyInvoiceCatalog.php in that directory | Synced AR/AP catalog; original outstanding/source validation |
| REUSE | CashEvidence.php, CashConsolidation.php | Bank closing evidence; candidates remain provisional, missing stays unknown |
| REUSE | WeeklyFunding.php, HoldingConfiguration.php | Explicit holding configuration, two separate legs and dated capacity checks |
| REUSE | WeeklyActual.php, WeeklyActualLink.php, WeeklyScopeReport.php | Approved frozen baseline, verified actual links, scoped exports |
| EXTEND SAFELY | faros-app/app/Http/Controllers/WeeklyWorkspaceController.php | Explicit focus and prepared page data; preserve commands |
| EXTEND SAFELY | faros-app/resources/views/workspace/pages/weekly-workspace.blade.php and weekly/*.blade.php | Existing six tabs, operational editor inside right drawer |
| EXTEND SAFELY | faros-app/public/js/weekly-workspace.js and css/weekly-workspace.css | Existing exact money, draft persistence and selection across pages |
| ADD NEW | WorkingCapital daily projection/prepared display, worker and focused tests | Derived read model only, no second planning source |
| NO CHANGE | Bank/AR/AP reconciliation, SAP sync, underlying migrations, global shell | Related regression checks, no SAP business writes |

Routes: workspace.show delegates operational working-capital to WeeklyWorkspaceController; capital.weekly.save, transition, cutoff, export-scope and snapshot export remain canonical. Tables: existing cash_workflows/cash_snapshots and bank/SAP mirrors. All 38 migration files reported Ran by artisan migrate:status before edits (34 recorded batches).

## Findings

1. Account iteration and invoice verification run synchronously on page opening.
2. Absent explicit focus defaults to the first account; links/filter then propagate this implicit choice.
3. Four KPIs and account editor lack the requested company overview and drawer.
4. Original forecast is weekly; a positive Sunday can hide a Monday deficit.
5. Manual non-AR receipts and controlled installment master require additional financial contracts; do not silently invent actual evidence or classify intercompany transfers as capital.

Data provenance: approved bank snapshot/statement closing for opening; synced read-only SAP snapshot + authenticated AR/AP analysis for invoices; cash_workflows for draft; cash_snapshots for approved freeze; verified bank transaction attribution for actual. Scope includes company/source/environment/CompanyDB/currency and current permissions.

Relationship: Company → BankAccount → CashWorkflow (weekly plan/version) → CashSnapshot (approved); plan selections → existing AR/AP document/run; opening → approved bank statement snapshot; holding_leg → source account + holding/recipient account + pool; weekly_actual → approved plan + verified bank transaction.
