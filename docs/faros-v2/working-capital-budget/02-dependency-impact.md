# Dependency and impact scope

Changed menu: Working Capital & Budget Mingguan. Direct dependencies: Saldo Cut-off, Funding Holding, Budget vs Actual, Laporan, approved snapshots, permissions/source context, Bank-to-GL read proof and mirrored AR/AP catalog. Existing Ringkasan and legacy report body remain; weekly approved exports extend with non-AR receipts.

No migrations, new planning tables, SAP endpoints or global shell replacement. WeeklyBudgetDisplay/worker stores encrypted actor-specific derived view data; it is not a financial source. Daily projections use the same selected lines and exact Decimal utility. Manual receipts live inside the existing signed/versioned plan payload. Commands retain existing company/source locks, maker/reviewer/approver separation, immutable snapshots and transaction capacity checks.

Scope ownership extends the initial audit to WeeklyPlanning, WeeklyFunding, WeeklyActual/Link, WeeklyScopeReport, weekly invoice search, manual receipt helper/form and focused tests. These extensions are needed to keep planning, daily projection, actual and exports consistent. Preserve concurrent Closing work in shared source middleware, global layout, routes, permissions and operations-v3; those changes are not this task's delivery.

Focused negatives: unauthorized company/source, stale source revision/version, future/outside dates, partial allocation exceeding outstanding, repeated invoice/manual receipt, AP or AR reference smuggling, missing opening/reserve, immutable approval, internal transfer neutrality and actual direction/source proof. No unrelated full application sweep.

Rollback only owned hunks and new files. No financial records are removed or reverted. Old snapshots without the optional receipts key retain an empty non-AR baseline; original four-category figures and sources are preserved.
