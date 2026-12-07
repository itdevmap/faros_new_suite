# AGENTS.md — WAJIB UNTUK SETIAP CODEX

FAROS adalah **proyek baru**, Laravel + MySQL 8, terhubung SAP Business One melalui Service Layer read-only untuk data bisnis. Kode existing proyek lain tidak otomatis menjadi sumber aplikasi ini.

## START EVERY SESSION
1. Baca `00_START_HERE/README.md`, `docs/CODEX_READ_FIRST.md`, `docs/CURRENT_PHASE.md`, `docs/DECISION_LOG.md`, `docs/HANDOVER_LOG.md`.
2. Baca `docs/architecture/*` dan modul yang sedang ditugaskan.
3. Periksa git status dan migrasi sebelum perubahan. **Jangan menimpa pekerjaan agen lain**.
4. Tulis scope, file ownership, acceptance criteria, dan rollback sebelum coding.
5. Setiap perubahan wajib audit trail, tests, manual guide, ERD/data dictionary bila tabel berubah.
6. Hanya satu fase aktif; lewati gate berikut hanya setelah approval tertulis.

## DATA, SAP, SECURITY
- NEVER write SAP business documents: no create/update/delete, no direct SAP HANA DML. Login/logout session exception sesuai Service Layer API.
- SAP source isolation: `company_id`, `sap_data_source_id`, `environment`, `company_db`; do not mix Testing with Production.
- Do not expose SAP credentials, tokens, customer PII in logs or prompts.
- Do not put dummy data in production or assume simulation has been live-verified.
- No real SAP posting even if user clicks `Reconcile`; this only affects FAROS state.
- Approval is separate from verified external evidence and completed snapshot.
- Never bypass negative tests for double counting, cutoff, approval, permissions.
- Permission must be enforced in routes/services/queries, not just navigation.

## UI RULES
Odoo-inspired user journeys, not exact code/brand/UI copies. Related functions are grouped in tabs. Use loading states, skeletons, pagination, server-side filters, explainable confidence, accessible labels.

## DELIVERABLE RULES
Every phase ends with: changed files, migration impact, relationship diagram, tests with evidence, known limitations, user guide, screenshots, audit coverage, handover, and approval request. No fabricated pass claims.

## Standing user instruction — focused impact checks (2026-11-17)
For every new request, identify the changed menu and directly related menus that may be affected. Test those flows and relevant security/business negatives thoroughly. Do not run unrelated modules or a full application sweep by default; expand only when a concrete dependency, failure, or unresolved risk warrants it. Record the impact scope and evidence in each handover.

## 2026-11-16 canonical visual and budgeting requirement
Use light mint-green `docs/UI_DESIGN_TOKENS.md` across every module. Working Capital must provide **Budget Mingguan**, Budget vs Actual, Rencana AR/AP, Forecast and Funding Holding distinctly, with verified cut-off and budget approvals. Review `docs/architecture/WEEKLY_BUDGET_DESIGN.md`, images 08/09 and fixture JSON before editing. Do not treat mockups or dummy data as actual SAP results.

## Standing user instruction — persistent parallel UAT checklist (2026-11-17)
When user says “checklist pengujian”, read `docs/testing/FAROS_UAT_CHECKLIST.json` (canonical) and `docs/guides/FAROS_UAT_END_TO_END.md`. Display current revision, functional counts, per-menu status, failed/blocked IDs and concrete next steps; link the full rendered `docs/testing/FAROS_UAT_CHECKLIST.md`. Preserve test continuity across conversations/accounts. Update only explicitly reported/tested IDs; store provenance/evidence and timestamp, increment revision, append history and regenerate Markdown. Read latest revision before editing, merge parallel results, never overwrite another tester's progress. UI acceptance/technical fixtures do not equal business UAT/live SAP pass. Same browser-session tabs share global source; separate sessions for parallel different scopes. This is documentation/status tracking, not authority to mutate finance, approve documents or open phases. Normal focused impact testing rule remains.
