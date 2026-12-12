> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Authorized execution — UI07–08 and Phase02–08

Latest user explicitly accepts UI06 and authorizes UI07 through UI08 and backend Phase02 through Phase08 to completion, including sequential phase transitions. This supersedes the prior unauthorized gate. Run one phase at a time, record tests/audit/manual/screenshots/schema/rollback before transition. No further routine permission request. User approval is authorization, not evidence of live integration. Phase09–12 remain excluded. SAP business writes remain forbidden.

## Sequence / acceptance

1. Phase02: backend roles/permissions/company policies, SoD foundation, append-only verifiable audit, administration routes/forms/CLI, UI08 at phase close.
2. Phase03: scoped SAP registry/secret handling/read-only client, sync jobs/checkpoints/source snapshots; UI07. No fake connection. Authentication-only Login/Logout POST, strict entity GET allowlist, TLS/SSRF protections, source/version/period isolation. Live validation requires real Testing configuration.
3. Phase04: private validated manual intake and selected email adapter, provenance/dedupe/job state/retry, authenticated downloads.
4. Phase05: CSV/XLSX/PDF parsing/OCR integration, correction/version/balance/dedupe checks, independent intake approval. No claim OCR ran without binary/provider.
5. Phase06: bank matching/unique atomic allocations/GL-payment evidence/difference/transfers, independent approval and immutable snapshot; real FAROS state only.
6. Phase07: AR as-of settlement/payment/credit/internal reconciliation and AR-to-GL with source/cutoff/currency guards and approval snapshots.
7. Phase08: AP analogous, Holding payment requires independent clearing evidence; no auto Paid from bank match. Final integrated negative/UAT checks within authorized scope, docs/handover.

Preserve accepted UI01–06 appearance and original fixture/evidence files. Operational data cannot be derived from mockups. Local/testing simulations remain labeled; production fixtures remain disabled. Test doubles are deterministic tests, not integration evidence. Existing auth preserved. No new framework, no production deployment.

## Questions sent early / safe continuation

Asked whether Testing SAP configuration is available (no secrets in chat), email provider, and initial Admin activation. Continue independent code/test work while awaiting replies. No configuration or external access is inferred from elapsed time. Without optional email preference use manual upload + inactive IMAP adapter. Without confirmed admin identity leave bootstrap to explicit CLI. No SAP/email live test without configuration.

## Initial audit / ownership / rollback

Existing Laravel13/PHP8.5/MySQL8.4, Blade/local CSS/JS, five applied foundation migrations, no RBAC/finance/SAP/email services. No .git/tool; scoped source backup/hash inventory at docs/evidence/phase-02/2026-11-16/session.json. All user services/accounts retained. No recursive DB reset or migration removal. New migrations additive, testing schema guarded; local migrations only after schema/tests pass. Rollback additive phase migration only after verifying no dependent business records; never automatic drop of populated data.

Phase02 owned existing: app Models/User, Providers/AppServiceProvider, Controllers/WorkspaceController, routes/web/console, dashboard-v3 layout and premium.js mount for admin branch, tests with newly authorized schema/route/asset expectations, architecture ERD/security/permission/flow docs, current/decision/handover/index/matrix. New owned security migration, permission config, access/audit/admin services/controllers/models/contracts/tests, UI08 view/CSS/JS, scoped QA/manual/screens/evidence. Reuse accepted shared components. Do not alter accepted page views/assets/fixtures. Ownership for each later phase must be written before its coding.

## Phase02 schema / routes / policies before coding

Add roles(code unique,label,active), permissions(code unique,label,is_global), role_permissions compositeFK/PK, user_roles compositeFK/PK, user_company_access user/company PK with can_view/can_approve. Roles grant actions; company access independently gates all company operations. Admin configuration is not financial approval. No wildcard allow/admin bypass of financial actions. Active user/company/role required, deny by default. No auto financial permission on login/provisioning.

Add audit_streams singleton head/sequence mutex and audit_events UUID/request/actor/company/module/action/entity/sanitized before-after/UTC/prev_hash/event_hash, unique sequence and indexed company/action/time. Serialize stream append with row lock in same transaction as mutation, HMAC canonical payload; no sensitive raw body/secrets. Audit event actor cannot be silently nulled by delete. Models disallow update/delete; DB triggers disallow row UPDATE/DELETE; verification checks chain/head. Privileged DB/backup threats still require external retention/least-privilege deployment controls, not claimed solved by HMAC alone.

Routes remain auth+active. Existing administration workspace requires control/audit ability and renders actual scoped records. /control/... writes enforce specific permission, validated input, DB transaction+audit; paged user/role/company/access/audit reads filter server-side. Financial services in later phases call same access layer with explicit company, never trust browser selectors. CLI initialization installs only metadata/catalog and configuration Admin, never seeds companies/business data or grants finance approval.

Approval SoD foundation must prevent maker/self approval, stale version, absent verified evidence and wrong company; finance entities/snapshots are implemented with each owning phase, never accept arbitrary client JSON as verified evidence. Tests must cover deny/no-company/cross-company/inactive/role changes, concurrent audit consistency/tamper, atomic rollback on audit failure, restricted audit reads, bootstrap idempotence, CSRF/server validation, original auth/preview boundaries. Deliver actual counts, no fabricated pass.

Official workflow references: project docs/UI_REFERENCE_URLS.md; Laravel13 authorization https://laravel.com/framework/docs/13.x/authorization reviewed. Odoo19 reconciliation/access docs fetch timed out in initial audit, not claimed read; retry before workflow validation.

User answered: SAP Testing unavailable; implement integration and test locally first. Gmail OAuth chosen (supersedes IMAP fallback). Existing active local account authorized as initial configuration Admin; read-only inventory found exactly one active user id1, no companies. Do not grant finance approval. Live SAP/Gmail validation remains unavailable pending actual secure configuration, explicitly accepted local-first scope. Local/testing schema accounts currently lack TRIGGER; add only schema-scoped TRIGGER privilege through the existing dedicated MySQL8 loopback setup before additive audit-trigger migration, no SAP/legacy/global grants.

Phase02 ownership refinement before edits: AuthEventRecorder will atomically add signed auth audit alongside existing auth_events; original auth flow remains. QA identities must be deactivated/retained after signed audit (actor FK restrict), not hard-deleted; historical QA scripts remain historical. config/faros.php adds Approval Workflow tab while retaining all four administration keys. Shared V3 layout gains real MySQL admin context (never fixture labels). These files are included in the initial source backup. No earlier fixture/source JSON changes.

Migration finding/recovery: runtime trigger DDL hit MySQL binary-log privilege1419 after seven additive testing tables were created, before any business record. Did not grant SUPER or change global trust. Dedicated guarded memory-only migrator now runs exact phase migration against FAROS local/testing only; migration validates exact complete partial schema before recovering missing trigger DDL. Empty testing down/up verified, local migration applied after legacy79/1406 suite passed. Runtime CREATE/ALTER/DROP/INDEX/REFERENCES/TRIGGER revoked; normal application accounts remain CRUD only. Migration admin credentials never persisted/output. Future migrations use this dedicated tool with explicit authorized phase allowlist, not runtime artisan DDL.

Negative-test finding: rejected MySQL DDL implicitly committed a transactional test setup, leaving synthetic testing user616/catalog event. Retired that exact QA user and removed its test role only; audit event retained. Runtime DDL denial probes moved to a separate no-transaction QA process; transactional tests inspect grants instead. Two resulting last-admin/bootstrap failures retained in initial-security-regression.xml, not bypassed. Local account/user1 untouched.

UI08 before config edit: retain administration keys Pengguna/Roles & Permissions/Company Access/Audit Trail, order role overview first and add Approval Workflow. Overview uses real catalog/users/grants/signed audit, not mockup pending counts. Route and action policies apply before request existence queries. Shared layout real control context differs from synthetic financial previews; hide unauthorized administration link.

Phase02 navigation ownership before edit: layouts/app.blade.php gains only permission-based administration link visibility, matching V3. Existing financial preview pages remain visually preserved for authorized Admin QA; no financial permission is granted by preview access.

Before regression-expectation edits: unprivileged factory users must now get403 on administration (previous empty-shell200 expectations in Foundation/PremiumUi/DashboardV3 tests). Add explicit403/no-control-data assertions while retaining other preview/fallback negatives. Own ProvisionAccountTest to use baseline+1 row count because immutable audit actor retention leaves inactive QA identities in testing; retain exact no-overwrite checks. No fixture deletion or negative bypass.

Browser QA finding: missing-token same-origin fetch is accepted by Laravel13 PreventRequestForgery by design via Sec-Fetch-Site=same-origin (vendor source reviewed). Initial incorrect expectation preserved. Replaced probe with real HTTP cross-origin request carrying QA session only, no token; must return419. No CSRF middleware changes. Initial synthetic csrf_rejected unassigned role retained inactive/audited, never deleted. Initial Blade literal include fixed; compact cards recaptured.
