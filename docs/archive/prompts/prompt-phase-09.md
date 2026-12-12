> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CODEX EXECUTION — PHASE 09: Working Capital

Read `docs/prompts/MASTER_CODEX_PROMPT.md` and `docs/phases/PHASE_09.md`. Begin only if the prior phase has explicit user approval recorded and `docs/CURRENT_PHASE.md` authorizes this phase.

Task: Bank cutoff validation, weekly AR/AP planning, shortfall, holding funding proposals, reports.

Before changing code, list existing files and analyze code/schema/dependencies; show file-change plan, UI image(s) and their relative paths, Odoo workflow references, risk boundaries, permission and audit requirements. Implement smallest working vertical slice with deterministic fixtures; run tests. Deliver updated routes, migrations, ERD, data dictionary, system flow, detailed user guide, audit history, performance/load state evidence, and handover. Do not move on without approval. SAP business writes forbidden. Do not falsify test results or real integration claims.

### Must implement after phase gate: weekly budget
Read `docs/architecture/WEEKLY_BUDGET_DESIGN.md`, `docs/UI_DESIGN_TOKENS.md`, `docs/guides/USER_MANUAL_WORKING_CAPITAL.md` and canonical green screenshots `assets/ui/08-working-capital-weekly-budget-light-green.png`, `09-working-capital-budget-detail-light-green.png`.

Build per-company/per-bank weekly budgets, AR/AP plan, actual, budget-vs-actual, variances, cash roll-forward, forecasting, cut-off quality, Holding funding approval, audit snapshots. Preserve budget version when reforecast; actual from validated bank evidence only; SAP readonly. Use clear human-readable table names/relationships and document FKs/indexes; check existing tables before creating new ones. Include detailed UI manual and screenshot comparisons. Reject fake success where future actual is zero or draft funding already counts as bank cash.
