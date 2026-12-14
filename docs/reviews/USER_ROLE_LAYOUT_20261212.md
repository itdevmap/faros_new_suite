# User role layout correction — 12 December 2026

User reports new per-role controls look untidy. Scope before coding: existing user table only, not a security redesign. Ownership: control-v3.css scoped user-table rules, shared user-role-controls partial wrapper/classes, canonical/fallback administration table classes/column definitions. Preserve prior role functionality and all independent work. Preimages/evidence docs/evidence/user-role-layout/2026-12-12. No controller/service/route/permission/schema/migration/SAP/financial/role-grant changes; no worker restart. Existing phase continues under direct user instruction.

Acceptance: equal aligned revoke buttons on all assigned roles, consistent role label area and spacing, readable identity/status/add-role/account columns, last-admin note below its assignment rather than stretching a row, full-width addition selector within its cell, no page overflow at desktop/390px (internal table scroll retained). Existing accessible labels/forms/CSRF/disabled guards unchanged. Verify actual browser geometry and desktop/mobile screenshots plus the focused5case role HTTP test; no unrelated security/full-suite repetition for CSS/layout changes.

Rollback: restore only owned CSS/Blade deltas using preimages/patch. Existing user-role data/audit and other menus untouched. Same User/Role/pivot/audit relationships; no ERD/data dictionary/migration delta. No actual user role choice or removal inferred.

## Delivered

User table now uses explicit21/8/33/25/13% column widths, fixed layout and internal horizontal scrolling below960px. Assigned roles use a vertical grid with identical58px revoke buttons aligned at the right edge, uniform label areas and8px gaps. Last-admin explanation spans a separate line beneath the assignment. Addition selectors fill their own column, with uniformly sized add/account buttons. Scoped padding/typography improve readability without affecting Roles, Company Access or any other table. Canonical/fallback views share the same markup. No new framework, colors, backend behavior or actual grants changed.

Four owned runtime files: `faros-app/public/css/control-v3.css`; `faros-app/resources/views/workspace/partials/user-role-controls.blade.php`; `faros-app/resources/views/workspace/pages/administration.blade.php`; `faros-app/resources/views/workspace/premium/administration.blade.php`. New read-only `scripts/user-role-layout-browser.py`, this report/evidence and handover/decision entries. Existing role service, controller, tests and schema retained.

## Verification

- **5 focused role HTTP/security cases PASS /43 assertions**, `role-tests.txt`: per-role targeting, retained roles/grants, immediate permission updates, signed audit/idempotency, inactive roles, last-admin and unauthorized changes. No full-suite repeat for styling.
- **13 actual browser checks PASS**, `browser/results.json`: existing role controls/protection retained, empty addition choice, assigned choices excluded; page fits at1672x941,1366x900 and390x844; revoke buttons aligned within1px across all desktop rows, role/select and button rectangles do not overlap; no JS exceptions, isolated browser closed.
- Screenshots desktop/desktop1366/mobile visually inspected. Identity cells redacted in screenshots only. Mobile retains deliberate internal table scrolling; financial/user data never altered for screenshots.
- Initial browser helper expected user2 to retain multiple roles; user independently removed extra roles during this task (current one role). Adapted read-only check to current assignments and compared button alignment across rows. No role changes/reversions performed by this task. Multi-role behavior remains exercised by the focused fixture.
- Scoped git diff --check PASS (line-ending notices only). No schema/migration/audit policy delta, no SAP requests/write-back, no worker/service restart. Canonical business UAT unchanged.

Evidence/preimages/hash manifest and owned patch: `docs/evidence/user-role-layout/2026-12-12/`. The previous role functionality delivery/tests remain historical; this report covers the user's requested layout correction only.

User action: refresh **Otorisasi & Audit -> Pengguna** with Ctrl+F5 to load the updated CSS. Cabut/Tambah behavior is unchanged. Rollback only this report's owned layout deltas, preserving prior functional role editing and all independent work.
