> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Izin route/service/query, SoD dan per-item batch tetap berlaku. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 11 — Role / approval / audit matrix

Reuse executable `config/security.php`, `PermissionCatalog`, `AccessControl`, `SecurityAdministration`, `ApprovalPolicy` and `TestingWorkflowAccess`. Labels in the master prompt map to existing capabilities rather than replacing eight role definitions. Navigation visibility never substitutes for permission in route/controller/service/query and fresh locked mutation check.

| Responsibility | Existing capability to reuse | Proposed V2 addition / control |
|---|---|---|
| Finance: intake/completeness | bank.statement.view/upload + company view | Row inventory/coverage read under same scope; no source approval from upload |
| Finance: Bank proposals | bank.match.view/create/submit | Request/run/accept suggestion uses current actor's existing creation scope; worker rechecks rights |
| Accounting: source/document validation | bank.statement.review, ar.reconcile/ar.review, ap.reconcile/ap.review as granted | Payment/GL/DP/cancellation investigations; actual rights vary by existing role, no implied cross-company grant |
| Supervisor: review/escalation | bank.match.review and actual AR/AP review rights | Task assign/escalate permission proposed separately, both assignee and assigning actor allowed company required |
| Approver | bank.match.approve / ar.approve / ap.approve + can_approve company access | Same policy binding/threshold/evidence/version per item for individual/batch |
| Management | existing reports/module view rights | Monitoring only for permitted sources/companies; no allocation/approval privilege from Dashboard |
| Admin | admin.companies/admin.roles/admin.email/sap.connection.manage | Configure master/source/policy; no default financial authority or SAP sync authority |
| SAP operator | sap.sync.execute + active company grant | Explicit sync window/object request; no business document write |

Potential new permission codes (`bank.match.run`, `bank.exception.assign`, `bank.match.bulk`, `bank.rule.manage`) are **proposals**, not installed/granted. Reuse an existing permission if semantics are identical; otherwise independently review least-privilege catalog changes and prevent own net-new rights escalation. A bulk permission is additional to, never replaces, per-item action rights. Policies must not accidentally enable all companies when company_id is absent.

## Approval contract

Existing statement/bank/AR/AP/cash workflow binds frozen typed ApprovalPolicy by company/environment/currency/amount and checks current required roles at stage time. Independent publication/threshold continuity rules remain. Financial-owner hard guards (scan/source/cutoff/capacity/SoD/integrity) run regardless of policy or score. Auto-match creates/proposes a FAROS match; no auto-review/auto-approve/finalize entitlement.

Production retains distinct maker/reviewer/approver. Local/Testing has an explicit existing per-role/company `testing.workflow.single_actor` opt-in; preserve it exactly, including action rights and persisted Testing evidence. Do not claim universal three-actor rejection in enabled Testing or extend exception to Production. Scheduled/automatic actor never inherits approver identity. Active role/user/company/source revocation before a queued job or approval must fail closed and be auditable.

## Audit coverage proposal

Existing `AuditTrailService` uses sanitized allowlisted fields, HMAC chain/head and append-only storage. New business events proposed: inventory.completed/refused, matching.queued/started/completed/failed/stale, matching.result_selected, reservation.created/released/converted/expired_refused, exception.assigned/escalated/held/reopened, batch.started/item_completed/item_refused/completed, matching_policy.published and expectation_rule.versioned. These are not emitted by PHASE A.

Reuse allowed checksum/version/status/source_id/counts/reason_code/entity_ids/environment metadata. Sensitive raw bank/customer text stays encrypted in authorized evidence tables; do not add raw descriptions, credentials, tokens, filenames or arbitrary JSON to audit. If extra metadata is truly required, review allowlist changes and redaction tests first. Every mutation and audit commit atomically; audit failure denies state change. Sensitive evidence views/downloads keep existing access audit.

This documentation task's trail is source/evidence manifests and appended decision/handover entries. Read-only audit-chain verification authenticated1.149 local /7.275 Testing events without new DB event. Runtime trigger visibility is limited; no new privileged credentials or grants requested/used.
