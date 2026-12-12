> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# PHASE 09 — Working Capital

## Objective
Bank cutoff validation, weekly AR/AP planning, shortfall, holding funding proposals, reports.

## Entry Gate
Prior phase explicitly approved; `AGENTS.md` and current docs reviewed; source tree ownership documented. Phase 00 requires only UI acceptance.

## Mandatory steps
1. Audit existing work in current new-project repository, even if empty.
2. Identify relevant screen(s) in `assets/ui`, refer to official Odoo workflow docs, and draw detailed user journey.
3. Specify exact Laravel routes, controllers, services, jobs, data access and policies before code.
4. Specify tables, columns, FKs, indexes, uniqueness and migration up/down. Update Mermaid ERD and dictionary.
5. Implement minimal vertical slice using source-scoped data and deterministic fixtures.
6. Test normal, partial, duplicate, cross-company/cross-period, negative permissions and failure/retry cases.
7. Add UI loaders, empty/errors, progress and page responsiveness.
8. Update guide, `DECISION_LOG.md`, `HANDOVER_LOG.md`, `CURRENT_PHASE.md`, and screenshots.
9. Report actual test evidence; request phase gate approval. Do not auto-advance.

## Exit Gate
Reviewed UI, completed user guide and flow, exact ERD/table relationships, security/authorization matrix, audit trail event spec, tests results, performance baseline, migration rollback, written approval.

## Scope limits
Do not write SAP business data; do not seed production; do not implement future phase prematurely. Demo is not proof of live SAP, Laravel, MySQL, or email/OCR integration.

## Additional mandatory deliverables — weekly budget carried over from previous FAROS
- Weekly budget input for AR receipts and AP payments by company, bank and week; separate source-derived plan vs approved budget baseline.
- Budget approval, immutable versioning, editing/reforecast trail, role/permission and approver separation.
- Actual bank receipts/payments by evidence and cutoff; budget vs actual variances and completeness states.
- Roll-forward opening/ending bank balances; minimum cash/free cash; shortfall/approved Holding funding.
- Multi-company (all 13) and multi-account views with correct transfer consolidation treatment.
- Canonical UI images 08 and 09 + mint theme; see `docs/architecture/WEEKLY_BUDGET_DESIGN.md` and `docs/guides/USER_MANUAL_WORKING_CAPITAL.md`.
- Required new tests: future actual=null, incomplete week, negative/favorable variances, bank evidence missing, multi-week roll-forward, unauthorized budget edits, funding pending approval, double counting cross-company.
