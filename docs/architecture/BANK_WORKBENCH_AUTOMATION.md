# Dokumentasi FAROS

Gunakan [indeks dokumentasi aktif](../README.md). Versi terdahulu tersedia di [arsip](../archive/architecture/bank-workbench-automation.md).

Path ini dipertahankan untuk tautan atau tooling lama.

## Explicit Production exact approval — 12 December 2026

Latest written user instruction authorizes completing Bank exact matches automatically, including the current Production source; this supersedes the earlier Testing-only automatic executor boundary below, without changing manual independence or TestingWorkflowAccess. Signed automation definition adds `production_exact_approval` (default false on legacy policies). Central Production enable, active source, all five Bank stage rights and company approval grants still apply. Existing published approval role/amount bindings remain mandatory.

An eligible completed candidate-only run can be adopted under the new directive when actor/account/source version/snapshot/cutoff/engine/rule/reference policy/row count remain identical. Original reservations are reused; candidates are not re-reserved. Manual drafts, human Hold/Return/Reject and other contexts are never adopted as automated decisions. Original result/candidate hashes, exact unique and every hard gate, amount limit, namespace, current state and task status are rechecked before each stage. Original bank publisher alone creates final snapshots and allocations.

`ReconciliationWorkflow.transitionAutomatic` is a separate service entry restricted to submit/review/approve; no route parameter enables it. The guarded machine decision may reuse the authorized executor across stages only for a signed Production Bank matching case. It cannot authorize AR/AP, transfers, statement approval, manual cases or general self approval. Original permission/required role/version/evidence/capacity/hold/source and audit verification still execute. Each stage has a signed `matching.automatic_stage` event, explicitly machine-origin rather than claiming three human reviewers.

Historical report validation accepts the original signed enabled Production directive and all three source-bound automatic-stage proofs; later disabling the directive stops new work without invalidating completed records. No migrations or table changes. Data dictionary: `production_exact_approval` boolean in signed audit definition; automation_case entity_ids now includes exact results list; automatic_stage binds case hash, executor/company, source environment, run/policy IDs, status and version. Existing manual flow and read-only SAP boundary unchanged. Delivery: `docs/reviews/BANK_PRODUCTION_AUTO_APPROVAL_20261212.md`.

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

## PMI source confidence selection — 13 December 2026

User-authorized additive matching policy: local source3/company3/Production/CompanyDB PMI has inclusive confidence threshold90. `BankConfidenceSelection` chooses the unique highest eligible score when several exact candidates meet every existing hard constraint. Equal highest scores remain ambiguous. Missing/false hard gates, incomplete search, rejected/held workflow and consumed/reserved capacities cannot qualify. Existing single unique exact selection is preserved, including historical lower scores. Other sources remain unchanged unless explicitly configured.

Existing JSON data dictionary additions, no new columns/tables/migrations:

| Field or value | Meaning |
|---|---|
| `v2.confidence_match_thresholds` | Environment-configured source-ID to integer90..100 map; default empty. No implicit company-name matching. |
| `bank_matching_runs.policy.confidence_threshold` | Optional signed integer minimum, included in source-specific refresh idempotency; absence retains legacy behavior. |
| `bank_matching_runs.policy.confidence_selection_version` | `bank-confidence-v1`; execution and acceptance reject changed configured policy for new ranked runs. |
| `bank_match_results.reason_code=CONFIDENCE_SCORE_PROVISIONAL` | Unique highest eligible candidate selected; signed selected economic key; one reservation; MATCHED / READY_FOR_REVIEW / AUTO. |
| `matching.confidence_threshold_configured` | Source-specific signed audit with threshold/version checksum; no SAP credentials or bank PII. |

```mermaid
flowchart LR
  R[Signed source-scoped run] --> G[Existing complete evidence and hard gates]
  G --> U{One eligible candidate?}
  U -->|yes| E[Existing unique exact matching]
  U -->|several| H{Configured unique highest score >=90?}
  H -->|yes| M[Matched with one capacity reservation]
  H -->|no| V[Explainable review / ambiguity]
  M --> D[Manual draft and existing review / approval]
  E --> A[Previously authorized exact-only automation]
```

The new ranked reason is accepted by canonical manual draft creation and task reopening. It is deliberately excluded from `BankMatchingAutomation` exact-only financial finalization; existing signed directive and unique-exact authorization remain unchanged. No SAP business write. Worker must be cooperatively reloaded after configuration/code changes; preserve active financial jobs. Guide: `docs/guides/PMI_SCORE_MATCHING.md`. Delivery scope/evidence: `docs/reviews/PMI_SCORE_90_MATCHING_20261213.md`.
