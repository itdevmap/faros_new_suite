> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank workbench and automatic financial approval

19 November 2026. Corrective Bank scope; no new tables or migrations. Existing 28 migrations / 64 tables retained. Latest explicit user decision supersedes the earlier proposal restricting automation to provisional matching: include financial approval, all companies/sources, no per-transaction amount ceiling, all original requirements mandatory.

```mermaid
flowchart LR
  A[Approved statement / SAP snapshot publication] --> J[Source-scoped publication job]
  P[Signed global directive in audit_events] --> J
  B[Authenticated workbench POST] --> R[Idempotent matching run]
  J --> R
  R --> C[Immutable results and candidates]
  C --> G{Unique exact and all hard gates}
  G -->|yes| W[Original FAROS workflow: submit / review / approve]
  G -->|no| T[Unmatched / review / hold]
  W --> S[Approved reconciliation snapshot]
  S --> L[Final bank allocations and current state]
  P --> W
  W --> E[Signed audit trail]
```

Global policy is not a namespace: every run/case still binds company_id, sap_data_source_id, environment, company_db, source_version, snapshot and cut-off. No SAP business-document write is introduced. No company/permission grants are performed. Current executor authority uses the existing explicit Testing single-actor workflow; Production independence remains enforced. UI GET reads state and emits ordinary view audit only; auto financial work starts through CSRF/source-revision guarded POST or server publication jobs.

| Existing relation / metadata | Contract added or reused |
|---|---|
| audit_events: matching.automation_configured | Immutable signed directive; entity_type=bank_automation, entity_id=all_sources. after_data.description contains JSON definition; checksum authenticates definition. |
| Definition schema | bank-automation-v1, scope=all_companies_and_sources, executor_id, enabled, maximum_per_transaction=null for unlimited, exact_unique_only=true, integer version. No company/source allowlist. |
| matching.automation_requested | Run content checksum, directive event ID/version, actual requester actor and company. |
| matching.automation_case | Original case checksum, matching run and directive event IDs, VERIFIED_UNIQUE_EXACT_ONLY reason. |
| matching.automation_progress / completed | Run checksum, directive ID, processed/total counts; bounded pages of 100 results. |
| matching.automation_blocked / publication_blocked | Sanitized reason only, no credentials/provider payload/PII. |
| bank_matching_runs → bank_match_results → bank_match_candidates | Original immutable matching evidence/hash membership; algorithm remains bank-v2.3. |
| bank_match_current → reconciliation_cases → reconciliation_snapshots → bank_allocations | Original provisional/reserved/final distinction, stage integrity and capacity enforcement. |

Idempotency includes directive event, source version, account, snapshot, cut-off, canonical row fingerprints, rule hash and matching-engine file hash. New explicit retries use a new request key; existing reservations/capacity and original acceptance still prevent duplicate final allocation. A single-account busy run is awaited, not relabeled as another context. Publication follow-up after matching covers evidence committed while that account was busy.

Finalization reauthenticates every result and selected candidate, requires UNIQUE_EXACT_PROVISIONAL, all hard constraints and strong_reference. It invokes original SmartBankMatching.accept and ReconciliationWorkflow.transition. Before every stage, policy/permissions/source/context/holds are checked again under original workflow locks. Returned/rejected human decisions are not resumed. Revocation or a policy revision stops outstanding older work. No new branch writes snapshots/allocations directly.

Presentation authenticates canonical bank rows, current state, result/candidate hashes, matching run and automatic-case proofs. A transaction read view keeps state and its latest audit proof consistent while the worker advances. Visible rows/candidates are paginated and batch verified; complete raw SAP payloads are not read for transaction selection. Original performance/latest-click implementation remains in place. Completed/finalized allocations remain separately identified from provisional matching.

Feature switches: v2.matching_workbench / FAROS_BANK_WORKBENCH and v2.automatic_approval / FAROS_BANK_AUTOMATIC_APPROVAL default on only for APP_ENV=local. Testing uses explicit configuration; source environment remains independently checked. Queues default bank_matching and reconciliation_batches, configurable for isolated QA. Long-lived reconciliation worker must be cooperatively reloaded after these source changes.

The focused approval regression exposed buffered PDO cursor exhaustion at128MiB when verifying a large audit history. AuditTrailService.verify now reads bounded pages of1,000 events using current locking reads while retaining the stream lock and every event/sequence/HMAC/head check. No event is skipped or trusted through a cache. Boundary forgery, existing immutable SQL triggers/head tampering, and two-connection old-read-view tests cover this directly related change.

Rollback: disable the signed directive first; retain immutable financial and audit history. UI flag restores prior presentation. Compare current hashes with task baseline before restoring only owned source deltas. Do not reset schema, silently reverse approvals or replace canonical business UAT evidence with technical fixture results.
