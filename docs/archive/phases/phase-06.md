> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# PHASE 06 — Bank Reconciliation

## Objective
Bank matching workspace, GL/payment counterpart, partial/group, interbank/intercompany, difference, bank-to-GL, approval snapshot.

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
