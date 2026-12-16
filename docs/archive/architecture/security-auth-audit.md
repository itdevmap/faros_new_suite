> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

## Source-bound account identity confirmation - 12 December 2026

Explicit user-confirmed leading-zero identity uses StatementAccountConfirmation, authenticated existing audit_events and HMAC binding exact source checksum/full source and encrypted master identity/account/company/environment/bank/currency. Requires admin.companies and scoped bank.statement.upload, clean source integrity and absence of another active colliding bank account. No universal zero stripping, master edit, scan bypass or financial approval. StatementValidation strict equality remains default without this signed exact-source proof. No schema change. docs/reviews/STATEMENT_CONFIRMED_INPUTS_20261212.md.

<!-- SIX_DIGIT_ACCOUNT_DISPLAY -->
12December2026 user-authorized account display standard: last6characters from encrypted BankAccount.account_number, leading zeroes retained, full identity/account_hash hidden in model serialization; original stored last_four/hash and report evidence immutable. No role/source/permission relaxation or schema changes. Missing source never reconstructed from4digit metadata. Details: docs/reviews/BANK_ACCOUNT_LAST_SIX_20261212.md.
<!-- /SIX_DIGIT_ACCOUNT_DISPLAY -->

# Testing workflow exception — explicitly authorized 17 November 2026

`testing.workflow.single_actor` is an opt-in company-scoped permission for active custom roles, configurable by admin.roles via the dedicated role setting (including own testing role). Only local/testing runtime AND persisted Testing environment permit repeated maker/reviewer/approver identities. It grants no stage permission or company scope and does not change financial evidence/version/cutoff/capacity/scan checks. Cross-company workflows require exception scope on all participating companies. Default system-role grants unchanged. Production always retains independent actors.

Settings and exception uses are atomically signed/audited; report consumers authenticate exact actor/stage/version Testing proof so legitimate historical snapshots survive disabling the setting. Frozen policy integrity/publication/thresholds remain; opted-in actor can substitute required stage role only with actual action rights. Generic self escalation and independent policy publisher remain unchanged. No new schema or financial data reset. Existing relations User→Role→Permission and audit_events reused. Canonical delivery/manual: docs/reviews/TESTING_SINGLE_ACTOR_DELIVERY.md and docs/guides/TESTING_SINGLE_ACTOR_USER_GUIDE.md. Historical unconditional three-actor statements below exclude this explicit Testing exception.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [delivery](../reviews/phase-10-delivery.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/phase-09-architecture.md), [manual](../guides/user-manual-working-capital.md), [delivery/evidence](../reviews/phase-09-delivery.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

## Implemented through Phase08 — 2026-11-17

Canonical implementation detail: [Phase08 AP/Holding ERD, dictionary, locks and audit](../reviews/phase-08-architecture.md), [final cross-phase report](../reviews/phase-02-08-final-delivery.md). AP uses the shared AR document-evidence workflow with AP policy; immutable ap_settlements and holding_payment_links add four triggers. Holding requires both company AP grants plus Holding bank.match.view/bank.statement.view, three independent actors and fresh two-source evidence; attribution cannot alter AP/bank balances. Parser/download now authenticates signed scan events, not mutable clean flags. Production/live evidence unavailable. Historical blueprint sections below are not claims of completed later-phase features.


## Phase02 implemented extension

AccessControl enforces fresh active user/role/company, exact permission, independent company view/approve scope. No Gate admin bypass. Routes/services/queries are guarded; administration denies unprivileged users before existence validation. Mutation authorization locks actor/roles/company inside transaction. SecurityAdministration protects self finance escalation, self deactivation and last active Admin. Eight-role metadata installed locally without companies or financial data; authorized existing user1 is configuration Admin.

AuditTrailService signs an append-only canonical HMAC chain with serialized head, atomic transactions and fail-closed authentication. Model plus SQL triggers deny update/delete, actor FK restrict prevents history nulling. Runtime MySQL CRUD only; dedicated guarded migrator uses memory-only setup credentials. Direct runtime DDL denial and four-process concurrent append proven in Phase02 evidence. Only approved metadata keys, no credentials/PII/raw statements in audit. Previous APP keys required for historical verification after rotation.

ApprovalGuard is a shared readiness guard, not a completed finance workflow. Financial version/evidence/snapshots belong to Phases05–08. Auth implementation retained; signed events supplement existing auth history. UI preview is not permission to operate real company data. Production local financial fixtures remain unavailable.

# SECURITY, RBAC, APPROVAL AND AUDIT

## Implemented Phase 01 subset

- Laravel web-session authentication, CSRF/origin middleware, hashed passwords, session regeneration at login and invalidation/token regeneration at logout. No public registration, remembered login, reset email or production deployment.
- Hidden CLI password prompt for `php artisan faros:user:create`; password 12–72 characters, mixed case and numbers; email normalized and unique; provisioning plus audit insert in a database transaction. No default user/password or seeded company data. Factory/QA identities stay in the dedicated test database.
- Invalid credentials and inactive accounts receive the same generic error. Five failed attempts per normalized-email/IP keyed hash trigger a 60-second limit backed by cache. Inactive accounts are checked again on protected requests. No financial privilege is granted by provisioning an account.
- AuthEventRecorder logs `user.provisioned`, `login.succeeded`, `login.failed`, `login.throttled`, `logout`, `session.revoked` with UTC timestamp, generated UUID request ID, optional actor FK and keyed identity hash. It stores no email/password/token/cookie/IP/body. If success audit recording fails, authentication is invalidated before returning the error. Eloquent instance edits/deletes of auth events are rejected.
- Database sessions are encrypted at rest with the local APP_KEY; HttpOnly/SameSite=Lax cookies. Secure=false is confined to the provided loopback HTTP development/test setup; HTTPS plus Secure cookies and secret management are required before any deployment. Default debug=false and no-store/nosniff/frame-denial headers on successful web responses.
- Separate schema accounts for development and testing. Test guard also runs unconditionally from Tests\\TestCase before transactional traits, so a cached local configuration cannot silently redirect tests into development. No migrate:fresh is used. Rollback testing only targets the dedicated testing schema.
- Permission matrix, company/source query scope, approval SoD, financial snapshots, append-only hash-chain audit, denied business actions, retention/backups and production runtime/migrator privilege separation remain Phase 02+. Empty workspace navigation is available to authenticated active users but exposes no company/source/business data.
- The Phase 0 reference SAP policy is deliberately **not installed** into the new app; its permissive nested auth-suffix case remains an open Phase 03 finding. No SAP credential, endpoint or HTTP adapter exists in the foundation.

The sections below remain the complete-system contract, not claims of Phase 01 implementation.

## Permissions
Roles are policy-driven: finance_staff, accounting_staff, finance_supervisor, accounting_supervisor, finance_accounting_manager, business_control, management, system_admin. Roles ≠ permissions; explicit permission codes `bank.import`, `bank.review`, `bank.approve`, `ar.review`, `ar.approve`, `ap.review`, `ap.approve`, `working_capital.plan`, `working_capital.approve`, `sap.sync`, `admin.users`, `audit.view`.

Menu is only shown when permitted, but enforcement must also occur in server API policy AND company-scoped data layer.

## Separation of duties
Preparer cannot approve same match; reviewer cannot bypass separate approval when required. Approval must verify current record version, source evidence, allocation totals, stale SAP source snapshots, and all required bank documentation. Denial event persists.

## Detailed audit event
Fields: event_id, UTC timestamp with local display, request_id/correlation_id, actor_id, role at time, company_id, sap_source_id, module, action, entity name/id, before_json & after_json (sanitized), source evidence ID/checksum, approval chain, IP hash/user agent (as permitted by policy), prev_hash and event_hash. Append-only and independent backup/retention. No passwords, bearer tokens, bank statement raw PII in audit payload. Audit logging should be atomic with state updates (outbox pattern if needed). Sensitive views/downloads logged.

## SAP security
- Admin-entered HTTPS Service Layer URL with certificate validation; no mandatory host/IP allowlist after the user's17 November2026 instruction. Resolve on connection, validate every destination and pin DNS for each request; disable redirects/proxies. Local/metadata/multicast targets remain blocked; ordinary intranet/public unicast destinations work without server registration. Existing endpoint map is an optional DNS override, not an admission list. No skip verify in production.
- Per user's stated self-signed Testing setup, an authorized Admin may explicitly disable certificate verification for one Testing source. Default true; Production false and malformed stored values fail closed. This opts out of server certificate/hostname authentication, not HTTPS encryption or business-read-only enforcement. Optional typed verify_tls is encrypted with existing credentials; changing it is versioned/audited, invalidates previous test readiness and never returns username/password to the frontend. Rotation retains this policy; re-enable through the same form with a trusted CA. No global env-based opt-out.
- Credential references to secret store/encrypted-at-rest; encryption key separate from DB; rotation and access logging.
- SAP authorization account limited to read-only business objects; session login allowed, no business POST/PATCH/PUT/DELETE.
- Never send secrets to browser or Codex output. Sensitive endpoint URLs may require redaction in logs.
- Guard against SSRF in user-defined Service Layer URL through explicit setup permissions, strict URL/address validation, DNS pinning, original-host certificate validation and redirect/proxy denial. Do not reintroduce mandatory manual network allowlists into this authorized frontend setup flow.

## Email security
OAuth where possible; mailbox least privilege, filtered senders plus validation of account/bank identity. Avoid trusting From header alone. Scan attachments for malware and limits. Store raw file securely with checksum and retention policy. Do not auto-approve from email.

## Audit acceptance tests
Unauthorized accesses => 403; same-user approval => blocked; cross-company request => forbidden; stale approval => rejected; resync never mutates approved snapshot; failed jobs auditable; attempts to use HTTP business writes to SAP are blocked with tests.

## Phase04 controls

admin.email grants mailbox configuration only, no financial documents/upload. Real document view/download requires bank.statement.view + company view; upload/fetch bank.statement.upload + company grant. Environment selector scopes one namespace (Testing local default, Production deployment default). Configuration Admin sees bank account metadata masked, not all-company statement contents. Private disk root includes MySQL schema; no public/signed document route.

Uploads type/size/content/ZIP checked, quarantined until configured clamscan succeeds; unavailable/error never clean. Source fields and every-origin relation immutable SQL triggers. SHA dedupe under account lock, file+DB rollback cleanup, atomic signed audit. Download only clean matching scan checksum and current hash; sensitive list/download and cross-scope denials audited. Encrypted account number, filename, mailbox/senders/tokens. Stable separate account HMAC key recommended before real master creation; retain/reindex deliberately on rotation.

Gmail fixed HTTPS endpoints/TLS/no redirects and readonly scope. OAuth state/session/user/version/expiry/single-use, PKCE, expected primary mailbox profile check, offline refresh token encrypted. New consent never auto-enables schedule. Refresh missing scope is accepted only from stored verified readonly grant; explicit broader scopes rejected. No outgoing/modify/delete Gmail API operation. Sender allowlist plus first Google Authentication-Results DKIM/DMARC checks reduce spoofing; they do not independently establish bank document authenticity or approve it. Source files still need independent validation/review in Phase05.

Queue payloads only UUID. Provider responses/errors, raw account/customer data, token/code/password never copied to audit/browser. SensitiveParameter service metadata protects exception arguments; production logging must omit sensitive OAuth query strings. Laravel local server router logs parsed path without query. OAuth/cloud credentials and malware scanner unavailable; deterministic tests are not live email/scan evidence. No real Gmail/SAP call performed.

## Phase05 source-bound review

See ../reviews/PHASE_05_ARCHITECTURE.md for source hashes, signed correction replay, fresh three-actor permissions/version, private authenticated PNG, immutable approval/transactions and atomic audit. No live bank verification from synthetic OCR/scanner tests.

## Phase06 bank controls

Source/currency/window/canonical/signed allocation integrity; company/source/account locks, atomic fresh3actor/version/capacity approval. Transfer checks both company permissions. Read PHASE_06_ARCHITECTURE.md under reviews for exact audit actions and SQL guards. Real two-process negative race verified; no live SAP claim.


## Global source context security ? 2026-11-17

Source selection is not a permission grant. Enforce active allowed company, Testing SAP source/version, actor binding, per-request revalidation, server-side query scopes and old-form revision. Original module/report/approval access controls remain mandatory. Signed metadata-only events: workspace/source_context.changed, .rejected and .invalidated. No provider credentials/response bodies/cookies added to audit. Full source-specific report payload/export access checks context; unknown-source legacy archives require all-source context. Native authenticated session mutex uses existing cache_locks (120s lease, 15s wait; timeout423); browser two-process race verified. No SAP business writes, Production activation, new schema or financial grants.


## User-authorized AR matched automatic review - 14 December 2026

Explicit signed AR-only directive delegates machine save/submit/review/approve to an existing executor with current AR/company approval rights and published role/amount policy. Manual independence remains; Bank/AP/Holding cannot inherit AR authority. Complete source, signed result, strict settlement, holds/manual cases/current reviews/all claim states validated. No account/grant or SAP write. Historical proof binds directive/case and three stages; denied-job audit uses authenticated automation requester, not an unrelated analysis requester. Full contract: [AR automatic review](AR_MATCHED_AUTOMATIC_APPROVAL.md).


<!-- INITIAL_ACCESS_RECOVERY_20261215 -->
15 December2026: authorized initial-access500 recovery and startup/readiness repair delivered locally. Web8871 active but intended MySQL8 loopback3307 stopped; PDO2002 during DB session/cache initialization reproduced500 on root/login/dashboard. Existing MySQL8.4.3/config/data restored with upgrade disabled and loopback binding, ready08.22.55WIB; MySQL5.5 service3306 preserved. No proven corruption/reboot-specific cause or credential expiry. No data reset, schema/role/source/approval change, SAP business write, new migration or phase;38existing migrations retained.

Launcher now validates exact local/Testing DB config and readiness before views/workers/web, can start only the verified existing Laragon8.4.3 engine/data under exclusive .runtime mutex, preserves occupied port/engine, waits45s, and refuses invalid credentials/config/schema/unsafe directives without initialization or account changes. No new OS service/logon task. Direct URL access does not itself start the database; use START_FAROS_APP.ps1 for startup.

Connectivity-only PDO/nested QueryException response is stateless mint503/JSON with sanitized operational telemetry, no SQL/bind/session secret reporting, explicit HTTP denials retained. Manual GET reload; no automatic POST/form replay. Session encryption, CSRF,120/15serialization, auth and finance/source/approval checks retained. Existing authorized workers may resume original queued work after DB recovery.

26focused feature tests/412assertions,7mocked launcher contracts and28native Chrome checks PASS;6captures, actual login desktop and synthetic POST mobile inspected. Actual root/login200throughredirect and protected dashboard login redirect; Local/Testing DB READY/idempotent. Synthetic outage views use0DBqueries/0SAPHTTP and did not stop healthy DB. Initial two fixture failures corrected with checks retained; initial browser15s timeout retained then40s bounded run passed. No logged-in finance/live SAP/Production SLA/reboot UAT claim; canonical UAT unchanged. Some concurrent HTTP samples queued8-16s despite50-65msapplication login telemetry, outside this availability repair.

Impact only initial access/login/session/launcher and direct auth/security/error flows. Prior Dashboard1 performance and Dashboard2 analysis preserved; no new Dashboard2 stability claim. Review docs/reviews/INITIAL_ACCESS_RECOVERY_20261215.md; guide docs/guides/INITIAL_ACCESS_RECOVERY.md; preimages/manifest/reverse-checked owned.patch/evidence docs/evidence/initial-access-recovery/2026-12-15. Signed system engineering completion binds the manifest, not a human login/approval. Rollback owned hunks only; retain data/sessions/credentials/audit and healthy existing services/workers. Existing authorized maintenance, no repeated phase approval gate.
<!-- /INITIAL_ACCESS_RECOVERY_20261215 -->
