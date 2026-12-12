> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# PHASE 00 — Review desain, arsitektur, naming & workflow Odoo

## Objective
Review 9 images, module/tab maps, ERD, docs and approval matrix; no application code mutation. Images 08/09 govern mint-green visuals; 01–07 are layout references. Financial dates, actual availability and evidence follow the written design and fixture, not illustrative image values.

## Entry Gate
No prior phase is required. Read `AGENTS.md` and current docs; document source inventory, ownership, acceptance criteria and rollback before changes. Phase 00 approval belongs to the user and is not inferred from a request to continue the active phase.

## Mandatory steps
1. Audit existing work in current new-project repository, even if empty.
2. Identify relevant screen(s) in `assets/ui`, refer to official Odoo workflow docs, and draw detailed user journey.
3. Review proposed Laravel routes, controllers, services, jobs, data access and policies; label unimplemented contracts and unresolved choices explicitly.
4. Review table relationships, naming, FKs, indexes, uniqueness and future migration up/down. Record normalization gaps; do not create or execute migrations.
5. Run the existing local demo and inspect deterministic synthetic fixtures. Do not implement a vertical slice, backend or new module in Phase 00.
6. Run package, fixture, browser and offline reference checks where possible. Separate scenario catalog coverage from engine tests. Record double-counting, source/period isolation, approval, permission and retry tests as NOT IMPLEMENTED when no engine exists; never fabricate a pass.
7. Inspect existing loaders, empty/errors, accessibility and responsiveness; document findings and proposed corrections without mutating application code.
8. Update review report, manual, `DECISION_LOG.md`, `HANDOVER_LOG.md`, `CURRENT_PHASE.md`, and real browser screenshots.
9. Report failures and limitations as well as passes; request written review/approval at the gate. Do not auto-advance or mark an incomplete review accepted.

## Exit Gate
User-reviewed UI and guide/flow, reviewed ERD/table relationships with unresolved design decisions identified, security/authorization matrix, audit event specification, genuine test results, limitations and future migration rollback. Prototype timings are not backend/load-test evidence. Exit requires written user acceptance; unresolved findings must be fixed within authorized scope or explicitly accepted/deferred. Implementation tests belong to their corresponding phases.

## Scope limits
Do not write SAP business data; do not seed production; do not implement future phase prematurely. Demo is not proof of live SAP, Laravel, MySQL, or email/OCR integration.

## Phase 0 revision acceptance: mint green + budget mingguan
- Compare all module mockups against `docs/UI_DESIGN_TOKENS.md`; canonical light-green example screens 08 and 09.
- Verify Working Capital has independent weekly AR/AP **budget**, SAP-derived **planning**, and validated bank-derived **actual**; include budget-vs-actual columns, favorable variance definition, forecast and Holding funding controls.
- Ensure null/missing/provisional cutoff and future actual are never rendered as verified zero.
- Confirm no new Laravel/MySQL/SAP implementation is falsely reported as done in Phase 0.
