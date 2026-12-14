# Assigned-role editing — 12 December 2026

## Scope and ownership before implementation

User explicitly requests removing one mistakenly assigned role while retaining other roles on the same account. Existing SecurityAdministration::assignRole supports audited idempotent revocation, current permission authorization and last active system_admin protection; old UI defaults the role selector to the first global choice, making a removal easy to misdirect/no-op. Reuse existing service and POST route; no replacement RBAC or real-user role mutation inferred from the request.

Owned runtime: AdministrationController.php presentation query only, canonical pages/administration.blade.php and premium fallback equivalent, and a new shared user-role controls partial. Render assigned roles with explicit per-role Cabut buttons and a separate active-unassigned role addition selector/empty placeholder. Batch compute last-admin UI protection once; server remains authority. No new CSS/JS/framework/route/table/migration. Preserve independent dirty intake/SAP/CSV/source work; preimages/baseline under docs/evidence/user-role-edit/2026-12-12.

Acceptance: an admin can revoke exactly one of multiple assigned roles through real HTTP and keep other roles/company grants unchanged; role-specific permissions are revoked on subsequent queries/requests; role may be added back; no-op remains idempotent and audit records exact role/before/after. Assigned inactive roles remain removable; inactive/duplicate roles not offered for addition. Last active administrator cannot be removed via UI or forged POST; unauthorized user cannot change roles; self permission escalation stays denied. Existing search/pagination/company-access/admin-role views remain. Desktop/mobile accessible labels, no page overflow (table may scroll internally). Test security/administration/company-access directly, not unrelated finance modules. No SAP calls or financial approvals.

Relationship/data impact: existing User <-> user_roles <-> Role <-> role_permissions <-> Permission, user_company_access remains separate, signed AuditEvent records changes. No schema/ERD/data dictionary delta. Migration status inspected, no DDL executed. No business phase advance or repeat approval gate.

Rollback: owned controller/view hunks plus added partial/tests/helper/docs only, retain all existing role grants/audit history. Never restore whole files over independent work or delete populated signed events. No worker reload needed for web presentation changes. Canonical business UAT untouched.

Focused regression exposed an existing bootstrap fixture assumption: the shared guarded testing schema retains an inactive prior system_admin assignment. Initial-bootstrap test removes only its own temporary admin grant, so setup is not actually initial and correctly receives Initial administrator already exists. Extend ownership to SecurityPhase02Test.php for that test's precondition only: remove system_admin assignments inside its DatabaseTransactions rollback, then retain initial/idempotency/history/second-admin rejection assertions unchanged. No application bootstrap/RBAC rule or local/Production grant change. Preimage retained. Initial shared-partial inline endif syntax error was also caught and corrected before final verification; preserve failed evidence. Own first suite was interrupted when independent parsing tests used the same test DB, then rerun sequentially.

## Delivered changes and impact

Existing backend supports revocation correctly; this change makes that action explicit and unambiguous. Each assigned role now has its own POST form with exact role_id and enabled=0, CSRF and accessible Cabut label. A separate Tambah Role form starts empty, requires selection and offers only active unassigned roles. Assigned inactive roles remain removable. Single-role and no-role accounts remain supported. Canonical and legacy premium tables share one partial so behavior stays consistent. One batch query predicts last-admin protection on the page; existing service rechecks current permissions/locks/last-admin policy on every actual write.

Changed runtime files:

- `faros-app/app/Http/Controllers/AdministrationController.php`: active addition choices and one batch last-active-admin lookup, passed to view.
- `faros-app/resources/views/workspace/pages/administration.blade.php`: assigned-role/add-role column labels, shared partial and explanatory caption.
- `faros-app/resources/views/workspace/premium/administration.blade.php`: same fallback presentation.
- New `faros-app/resources/views/workspace/partials/user-role-controls.blade.php`: exact per-role revoke/add controls and last-admin explanation.

New `faros-app/tests/Feature/UserRoleEditingTest.php`; fixture-only correction in existing SecurityPhase02Test.php; new read-only normal-login helper `scripts/user-role-edit-browser.py`; this review, existing USER_MANUAL_ADMINISTRATION.md, decision/handover and evidence. No service/route/permission definition/schema/migration/SAP/financial approval changes. No actual user's roles were selected for removal or changed by this task. User chooses the mistaken role through the delivered control.

Impact scope: Otorisasi & Audit/Pengguna directly; Roles, Company Access, effective permission queries and global admin security immediately related. Existing audits, admin account controls, role activation, company scope and permission-denied routes exercised. AR permission checks in the new transactional fixture demonstrate revocation of role-specific approval while remaining role permissions/company grants persist; no AR/AP/Bank runtime or financial state changed. Existing eager loading and pagination/search retained; no per-user admin-count queries. All original migrations retained and not executed.

```text
Admin with admin.users -> existing POST /control/users/{user}/roles
  -> fresh authorization + role/target locks
  -> remove exact User/Role pivot (other pivots + company grants retained)
  -> atomic signed user.role_changed audit (role_id, before/after)
  -> next AccessControl query uses remaining active roles + company access
```

## Verification

**36 unique latest focused tests /349 assertions PASS**, no skips: UserRoleEditingTest, AdministrationPhase02Test, SecurityPhase02Test, MultiCompanyAccessTest. Provenance: focused-tests-final.txt contains35PASS/346assertions and the one failing initial-bootstrap setup (zero assertions); bootstrap-fixture-final.txt replaces that case with1PASS/3assertions after establishing its transactional precondition. This is not a claim that the original combined command passed unmodified. Initial interrupted run and bootstrap-recheck failure retained. No weakened security checks or pass-by-skip.

Five added cases verify: exact multi-role UI targets and empty/unassigned addition choices; real HTTP revoke/re-add with retained role/company grant and immediate permission changes; signed exact before/after audit and no-op idempotency; inactive assigned role removal; protected last-admin UI/direct POST denial; unauthorized UI/POST denial. Existing suites cover self escalation, disabled users/roles, audit immutability/verification, company isolation, production real-data presentation, search/pagination/admin forms and separate company approval flags. No unrelated full application sweep. The guarded testing schema had four inactive retained admin actors; fixture cleanup only inside DatabaseTransactions, no real schema grant cleanup or runtime bootstrap bypass.

**8 actual browser checks PASS**, desktop1672x941/mobile390x844 screenshots visually inspected, no page overflow or JS exceptions, own browser closed. Existing mobile table scroll retained. Actual multi-role account has distinct enabled revoke forms, assigned roles excluded from additions, no default role selected, last active system_admin protected. Browser did not submit any role/configuration/financial form. Screenshot identity cells redacted in the browser artifact only; actual role controls unchanged. Initial helper readiness assumptions for premium markers and selector quoting were corrected to the canonical rendered table; no application permissions bypass. PHP lint/controller/tests/shared compiled partial and git diff --check passed; line-ending notices only. Current canonical business UAT untouched.

Evidence: docs/evidence/user-role-edit/2026-12-12/{baseline.json,preimages,focused-tests-final.txt,bootstrap-fixture-final.txt,browser/results.json,browser/desktop.png,browser/mobile.png,owned.patch,verification.json}. Compiled partial lint artifact contains template PHP only, no user data. Existing web/workers retained, no restart or public deployment.

## User guide and rollback

Refresh **Otorisasi & Audit -> Pengguna**, locate the account, and click **Cabut beside the incorrect role** in Role Terpasang. Other roles remain. To add one, choose it under Tambah Role then click Tambah. Changing the label/permissions of a role globally is a different operation and not necessary to fix one account's assignments. Role-specific rights change on the next server check; shared rights remain when another retained role grants them. Company Access remains separate. Existing audits preserve who changed which role.

Rollback restores only owned controller/view hunks/new partial and optional fixture/test/helper/docs changes from scoped preimages/patch. Never delete role/audit history or overwrite independent SAP/intake/CSV edits. No selected real-role changes to reverse. Last-admin and self-escalation protections remain server-enforced. Initial100active addition-choice limit is unchanged; assigned-role removal is based on actual eager-loaded assignments, not that choice limit.
