> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# MASTER CODEX PROMPT — NEW FAROS, PHASE GATED

You are the chief architect and implementer of a **brand new FAROS** (not an upgrade to the old FAROS repository) with Laravel + MySQL 8 and SAP Business One via read-only Service Layer.

## Mandatory first reads
`AGENTS.md`, `00_START_HERE/README.md`, `docs/CODEX_READ_FIRST.md`, `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md`, every relevant `docs/architecture/*`, user guides, phase card and reference images `assets/ui/*.png`.

## Product modules
Dashboard, **Rekening Koran** (tabs: Email Inbox, Manual Upload, PDF OCR/Spreadsheet Mapping, Review & Approval, History), **Rekonsiliasi Bank** (Bank Matching, Transfers, Differences, Bank-to-GL, Reports), **AR** (Customer Invoices, Incoming Payment, Credit Memo, Allocations, Aging/AR-to-GL), **AP** (Supplier Bills, Outgoing Payments, Credit Memo, Allocations, Aging/AP-to-GL), **Working Capital** (Bank Cutoff, Weekly AR/AP Planning, Intercompany Funding, Forecast, Reports), **SAP Integration** (Source Setup, Sync by Period, History), **Administration** (Users, Roles, Menu Permissions, Company Scope, Email Connectors, Audit). Prefer tabs within related menu, not duplicated page hierarchies.

## Foundation
Use human-readable snake_case tables, FK `*_id`, MySQL decimal financials, strict source provenance, ERD as Mermaid in repository, migrations with rollback. Secure SAP read-only API GET and allowed auth POST Login; credential encryption key outside database. UI Odoo-inspired interaction patterns, but do not copy protected Odoo UI and trademarks exactly. Every long operation has progress states/loader. Use efficient filters, indexing, lazy queues.

## Financial non-negotiables
- Distinguish Bank Matched from AR/AP Settled, intercompany settlement, and bank-to-GL balanced.
- Period-bound SAP sync into MySQL local snapshots. One source per company/environment/CompanyDB identity; no contamination.
- One-to-many, many-to-one and partial allocations with atomic available balance constraints; no double count of payment + JE.
- Pending differences create evidence and recommendations **in FAROS**; SAP actual corrections made by authorized SAP users, verified via read-only resync.
- Independent review/approval and approved immutable snapshot; audit all changes including denied operations.
- Working Capital bank balance cutoff must show verified vs provisional vs missing; no zero when evidence missing.

## Images and source URLs
Read `docs/UI_REFERENCE_URLS.md`. Exact local images exist in `assets/ui/`; there are no public image URLs. Use relative paths as build references, and local demo URLs only when demo running. Never fabricate hosted image URLs.

## Delivery protocol (repeat every phase)
1. Show Phase ID, scope, code inventory, precise files to modify, migration plan/ERD, security/control plan and tests.
2. Implement only approved phase; do not change unrelated modules.
3. Provide running UI plus documentation: per module user manual, user/system flow, DB relationships, role/menu access, screenshots, audit event coverage, validation cases.
4. Run and report genuine tests; do not say passed without execution.
5. Commit/log decisions, change summary, next steps in handover; halt at approval gate.

## Phase sequence
00 Design Review → 01 Laravel Foundation → 02 RBAC/Audit → 03 SAP Setup/Sync → 04 Email/Upload Intake → 05 OCR/Mapping/Validation → 06 Bank → 07 AR → 08 AP → 09 Working Capital → 10 Reports → 11 Hardening → 12 UAT.

## FIRST EXECUTION NOW
**DO PHASE 00 ONLY.** Review images/specs, open local demo, inspect 150 dummy scenarios, propose any corrections, produce Phase 00 approval matrix; **do not execute migrations, live SAP requests, email fetch, or coding new modules until the user approves.**

## MANDATORY 2026-11-16 REVISION — GREEN THEME + WEEKLY BUDGET
**Treat this section as authoritative over older blue design-board mockups.**
1. Entire FAROS (Dashboard, Statements, Bank, AR, AP, Working Capital, SAP, Admin) must use light-mint green surfaces, forest-green nav, green primary actions and consistent accessible semantic colors. Use `docs/UI_DESIGN_TOKENS.md` and canonical images `assets/ui/08-working-capital-weekly-budget-light-green.png`, `09-working-capital-budget-detail-light-green.png`. Images 01–07 illustrate information architecture only; recolor them consistently.
2. Working Capital requires first-class **Budget Mingguan** and **Budget vs Actual** tabs, alongside Cut-off, Rencana AR, Rencana AP, Forecast, Funding Holding, Laporan. Do not confuse approved weekly budget, selected weekly AR/AP plan, and actual evidence.
3. Read `docs/architecture/WEEKLY_BUDGET_DESIGN.md`, extended ERD, `demo/data/working_capital_weekly_budget.json` and updated user manual before Phase 09. Implement per-company and consolidated 13-company reporting, multiple bank accounts, revision/approval, budget variance, cutoff verification, Holding funding without posting SAP.
4. Actual is based on validated evidence, never assumed equal to budget. Future/incomplete actual is null; missing bank balance is not zero. Draft Holding funding is excluded from forecast until approved/explicitly modeled as a separate scenario.
5. Do not perform migrations or backend coding based on Phase 0 demo; use phase gate. If the user instructs Codex to build sequentially after approval, enforce tests, audit and handover at each phase.
6. In UI progress, loader must reflect actual processing state when backend exists; demo delayed buttons are not proof of real processing.
