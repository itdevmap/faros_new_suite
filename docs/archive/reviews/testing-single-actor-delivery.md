> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Testing single-actor workflow — delivery, 17 November 2026

Status: **TESTING_SINGLE_ACTOR_IMPLEMENTED_ENABLED_READY_FOR_USER_TEST**. Explicit user authority: configurable full-access testing without repeatedly switching accounts. Existing local super_user opted in, not a new phase or Production authorization.

## Before / after
Previously financial maker/reviewer/approver identity separation was hard-coded independently of role permissions. Full action permissions still could not review/approve own work. Now a dedicated role setting, **Pengujian dengan Satu Akun**, controls the exception on existing financial workflows. It requires active actor/role/company and `testing.workflow.single_actor`, local/testing runtime AND a persisted Testing document. The original CSV remains submitted with zero approved snapshots; no review/approval was executed on the user's file.

Admin with admin.roles may toggle this one permission on their own active custom role, as explicitly requested. Generic self escalation/role-system protections remain. This is configurable, not an implicit bypass based on a hard-coded role name. No financial action permissions or company grants were added to super_user; existing review/approve rights were confirmed. Dedicated configure uses syncWithoutDetaching, increments role revision and signs its audit event atomically. Configuring a role opt-in is a narrow self-configuration exception, not general permission management.

## Scope and implementation
- Administration → Roles: own custom role Testing toggle, CSRF/backend permission checks, safe denial audit and success feedback; existing pending-form double-submission protection retained.
- Rekening Koran → Review & Approval: button eligibility and clear Testing banner use the same server guard. Submit/review/approve stages remain sequential, manually triggered for financial review/approval.
- Shared Recon Bank/AR/AP and Working Capital: only actor-independence checks change; cross-company exception requires Testing permission at every involved company. Existing engine/evidence/amount/namespace/capacity/version/RBAC remain mandatory.
- Approval Matrix: frozen policy integrity/publication/threshold/binding still verified; Testing opt-in may substitute stage role membership only when actual stage permission and company scope are held. Such substitutions have a separate signed audit event. Publishing policy itself still requires its existing independent publisher.
- Direct report consumer found through impact search: historical Testing snapshots with repeated actors are accepted only with authenticated per-actor/per-stage/per-version exception events. Wrong version or Production fails. Disabling the role setting does not erase legitimate historical signed Testing proof. No new permission is granted by historical proof.

No parser/OCR/matching/business arithmetic/financial table/SAP/auth change. Empty canonical CSV fixture in WorkingCapitalFixture uses explicit manual mapping, matching existing supported behavior; auto CSV currently rejects zero transaction rows. This is a fixture compatibility change, not a product fix or weakened evidence check.

## Relationship / migration impact
```mermaid
flowchart LR
 User --> ActiveRole
 ActiveRole --> RolePermissions
 RolePermissions --> TestingPermission[testing.workflow.single_actor]
 TestingPermission --> Guard[local/testing runtime + Testing document + all company scopes]
 Guard --> Stages[Existing submit / review / approve stages]
 Stages --> Evidence[Existing signed source / version / capacity checks]
 Evidence --> Snapshot[Existing immutable FAROS snapshot]
 Stages --> Audit[Signed setting and exception audit]
 Snapshot --> Reports[Report consumer authenticates historical exception proof]
```
No new tables/columns/migrations. Eighteen migrations remain applied per database and all historical migration source hashes unchanged. Existing permission/role_permissions/audit_events relations reused. Permission metadata is company-scoped, default assigned to no system role; current custom super_user intentionally opted in. Fields: existing permission code, label, is_global=false; role revision advances; audit after_data records environment Testing, permission code, action stage and version. No credentials/PII.

## Verification
**82 tests / 491 assertions PASS**, zero failure/error/skip, final-scoped-tests.xml. Focus: new single-account HTTP/service tests, existing statement workflow, policy, security, bank reconciliation, Working Capital integrity and management report consumers. Successful same-account statement/bank/AR/AP/budget flow, idempotent approval, capacity denial, disabled/revoked flag, missing action permission, inactive user, wrong company/Production/runtime-production, stale/skipped stage, tampered source, restrictive frozen policy role handling, signed historical report proof and wrong-version rejection. Ordinary three-actor negatives remain present and passing.

**Browser: 13 PASS / 0 FAIL**, five synthetic screenshots, actual ClamAV clean scan and genuine parser/workflow service followed by HTTP own-role setting/review/approve. Same maker/reviewer/approver, exactly one approved snapshot, signed audit valid; desktop/mobile overflow checks pass. QA users/role/company/grants retired; private signed history retained; own web8889/Chrome stopped. No user's data appears in screenshots. Screenshot03 visually inspected: enabled Approve after Review and explicit Testing banner. Earlier harness attempts (validation case, missing capture globals/selector quoting) were fixed; previous harness failure evidence retained, not counted as passes.

Initial related suite62/335 had one existing empty-CSV fixture failure; isolated reproduction confirmed; explicit known-schema mapping fixes fixture compatibility. Final82/491 supersedes that run; do not sum runs. Initial8-test run used an incorrect fixture storage property, corrected to private_path; no product evidence guard changed. Runtime local and Testing audits valid. Testing18 original queued jobs retained, zero active QA roles. Web8871 HTTP200 preserved; local super_user mode=true, Production exception=false, review/approve rights=true, original CSV submitted and approved snapshots0 before/after. PHP syntax checks pass. No Git available; baseline archive/SHA256 plus preservation record, no commit claim.

## Operational use and limitations
Ctrl+F5 → Rekening Koran → Riwayat → Lihat Hasil / Preview → Review & Approval → Review Bukti → Approve for Reconciliation using existing super_user. Review must complete before Approve becomes available. Manage through Otorisasi & Audit → Roles → super_user → Pengujian dengan Satu Akun. Mode does not auto-approve and does not change SAP, financial evidence requirements or company grants. No source-service worker restart required for HTTP workflow changes; existing worker/web preserved.

This covers financial workflow testing, not every independent configuration publication/self-grant restriction. No actual SAP/Production/UAT certification, and no repeated broad app sweep. Existing CSV quarantine/parsing controls unchanged; external live setup limitations remain.

Rollback: turn mode off on role. Do not directly revert approved status or delete audit/snapshots. For code rollback restore only owned source deltas after comparing current hashes; support fixture was outside initial source archive and its narrow mapping patch is documented. Keep original18 migrations/uploads/evidence. Review user result before any new scope/phase.

Files: [changed-file index](testing-single-actor-changed-files.md). [User guide](../guides/testing-single-actor-user-guide.md). [Evidence gallery](../../evidence/testing-single-actor/2026-11-17/index.html).
