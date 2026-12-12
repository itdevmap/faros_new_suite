> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Testing workflow exception — explicitly authorized 17 November 2026

`testing.workflow.single_actor` is an opt-in company-scoped permission for active custom roles, configurable by admin.roles via the dedicated role setting (including own testing role). Only local/testing runtime AND persisted Testing environment permit repeated maker/reviewer/approver identities. It grants no stage permission or company scope and does not change financial evidence/version/cutoff/capacity/scan checks. Cross-company workflows require exception scope on all participating companies. Default system-role grants unchanged. Production always retains independent actors.

Settings and exception uses are atomically signed/audited; report consumers authenticate exact actor/stage/version Testing proof so legitimate historical snapshots survive disabling the setting. Frozen policy integrity/publication/thresholds remain; opted-in actor can substitute required stage role only with actual action rights. Generic self escalation and independent policy publisher remain unchanged. No new schema or financial data reset. Existing relations User→Role→Permission and audit_events reused. Canonical delivery/manual: docs/reviews/TESTING_SINGLE_ACTOR_DELIVERY.md and docs/guides/TESTING_SINGLE_ACTOR_USER_GUIDE.md. Historical unconditional three-actor statements below exclude this explicit Testing exception.

## Phase10 reporting implementation — 2026-11-17

Existing Dashboard operational mode provides scoped Bank/AR/AP management reports, nullable multi-company totals, exceptions/SLA, selected-scope readiness and immutable encrypted captures/private CSV. Canonical [ERD/security/calculation](../reviews/phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [delivery](../reviews/phase-10-delivery.md). One additive management_reports table/two immutability guards; no existing finance schema/approval engine changes. Full selected and related-peer rights rechecked; reports.export separate. READY_IN_SELECTED_SCOPE is never global/statutory closing approval; missing evidence remains unknown. Earlier phase-only notes below are historical. Phase11+/Production remain gated.

## Phase09 Working Capital implementation — 2026-11-17

Canonical detail: [Phase09 ERD/dictionary/evidence/security](../reviews/phase-09-architecture.md), [manual](../guides/user-manual-working-capital.md), [delivery/evidence](../reviews/phase-09-delivery.md). Five normalized additive tables, three-actor immutable budget versions and source-plan capacity, independently classified cash actual, nullable cutoff/coverage, multiweek/reserve/shortfall, both-company funding proposals/cancellation/realization, immutable private reports. Original baseline distinct from latest approved reforecast; proposed funding is not available cash. Target source/env/CompanyDB bound explicitly, HTML IDs normalized, duplicate GL bank mapping invalid. Audit latest/head-chain current locking reads repair false failures under older outer REPEATABLE READ snapshots; no signature/head bypass. No SAP writes or Production/live verification. Earlier sections below retain historical phase boundaries.

## Implemented through Phase08 — 2026-11-17

Canonical implementation detail: [Phase08 AP/Holding ERD, dictionary, locks and audit](../reviews/phase-08-architecture.md), [final cross-phase report](../reviews/phase-02-08-final-delivery.md). AP uses the shared AR document-evidence workflow with AP policy; immutable ap_settlements and holding_payment_links add four triggers. Holding requires both company AP grants plus Holding bank.match.view/bank.statement.view, three independent actors and fresh two-source evidence; attribution cannot alter AP/bank balances. Parser/download now authenticates signed scan events, not mutable clean flags. Production/live evidence unavailable. Historical blueprint sections below are not claims of completed later-phase features.


## Implemented Phase02 catalog

Authoritative executable matrix: `faros-app/config/security.php` (8 roles, explicit action permissions). System Admin: configuration users/roles/company/access/audit/SAP source only. No global financial bypass. Every financial/view/sync permission additionally requires active company view grant; approvals require can_approve. Staff prepare, supervisors review, Finance & Accounting Manager approve; maker cannot approve own work. Business Control reads scoped audit. Management reads company data. System roles locked; custom roles editable by an authorized independent Admin. Role/company/user revocation is checked on every operation; deactivating user removes sessions. Custom role UI is not a finance approval bypass.

# ROLE / MENU ACCESS MATRIX (INITIAL PROPOSAL)

| Permission | Finance Staff | Accounting Staff | Finance SPV | Accounting SPV | Finance & Accounting Manager | Business Control | Management | Admin |
|---|---|---|---|---|---|---|---|---|
| bank.statement.upload | Yes | View | Yes | View | View | View | View | Config |
| bank.statement.review | Submit | Review | Yes | Yes | Yes | View | View | No default |
| bank.match.create | Yes | Yes | Yes | Yes | Yes | View | View | No default |
| bank.match.approve | No | No | By policy | By policy | Yes | View | View | No default |
| ar.reconcile | View | Yes | View | Yes | Yes | View | View | No default |
| ap.reconcile | View | Yes | View | Yes | Yes | View | View | No default |
| working_capital.plan | Yes | View | Yes | View | Yes | View | View | No default |
| working_capital.approve | No | No | By policy | By policy | Yes | View | View | No default |
| sap.connection.manage | No | No | No | No | No | View | View | Yes |
| sap.sync.execute | By policy | By policy | By policy | By policy | Yes | View | View | By policy |
| users.permissions.manage | No | No | No | No | No | No | No | Yes |
| audit.view | Own scope | Own scope | Team | Team | Company | Cross company | Summary | Security scope |

These are **proposals**, subject to RACI signoff. Company-level data scope applies everywhere. Admin does NOT automatically get financial approval permissions. Preparer cannot approve own work, regardless of role.

## Phase04 extension

System Admin catalog adds global admin.email only. Existing account1 received metadata update without finance rights. admin.companies registers account master, admin.email configures/consents/disconnects mailbox. Finance Staff existing bank.statement.upload + explicit company grant uploads, fetches, retries scan and activates schedule; view/download additionally needs bank.statement.view (already in its read catalog). No implicit approval. Scheduled job rechecks selected operator; revoked scope cannot import or finish successfully.

## Phase07 executable AR

Accounting Staff ar.reconcile/submit, supervisors ar.review, Manager ar.approve plus active company view/approval grant. Three distinct actors; Admin config cannot bypass. Reviewer roles/grants locked through final approval. BP URLs HMAC; source queries scoped. Approved exception review keeps incomplete financial status.
