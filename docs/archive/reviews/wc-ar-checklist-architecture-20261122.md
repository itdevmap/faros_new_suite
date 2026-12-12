> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Rencana AR checklist — storage and evidence

This enhancement reuses existing Laravel/Blade/ES modules, MySQL8 and mint tokens. No schema migration, table, column or permission is added. All 33 existing migrations remain. Existing approved-budget `cash_plan_lines` requires a genuine reconciliation snapshot; native outstanding is not inserted there as counterfeit approval evidence.

```mermaid
flowchart LR
 A[Authorized company and receiving bank] --> R[Latest published SAP snapshot]
 R --> N[Latest authenticated current AR analysis]
 N --> I[Positive native outstanding invoices]
 I --> UI[Server-paged checklist]
 UI --> S[Fresh server validation and source lock]
 S --> W[Encrypted cash_workflows ar_selection]
 W --> H[Authenticated submission history]
 W --> E[Signed created and transitioned audit events]
 B[Existing approved budget snapshots] --> F[Existing Forecast / Budget vs Actual]
```

Existing relations: company → bank_account → sap_data_source; snapshot → AR analysis → document result; company/source/account/user → cash_workflows; cash_workflows.revision_of_id → previous proposal. The logical native result/run references are signed encrypted payload fields; there is no new database FK or shared AR index mutation.

`cash_workflows.kind = ar_selection` denotes a submitted collection proposal, excluded from generic finance case navigation and all generic transition actions. It does not bind a financial approval policy or create a cash snapshot. Existing finance consumers explicitly select budget/funding/classification kinds; no proposal is added to available cash or approved forecasts.

| Existing field / payload key | Meaning |
|---|---|
| Namespace company_id, bank_account_id, sap_data_source_id, environment, company_db, currency_code | Exact receiving bank/source isolation |
| week_start | Next ISO Monday in Asia/Jakarta; end is +6 days |
| cutoff | Selected native AR run cutoff, distinct from weekly bank cutoff |
| revision, revision_of_id | Immutable complete-selection revision for one receiving account/week |
| maker_id, request_key | Actual submitter, SHA256 idempotency key; maker/request unique constraint reused |
| payload.namespace | Full typed existing cash namespace, compared by CashEvidence.workflow |
| payload.request_hash | Hash of normalized validated request excluding request_key; different content under same key rejected |
| payload.data.selections[] | result_id, invoice_key/DocEntry, doc_num, customer/name/code, due_date, exact amount, source as_of, run_id; PII encrypted at rest |
| payload.data.amount | Server DECIMAL-compatible exact sum of selected native outstanding; client total ignored |
| payload.data.run_id / sap_snapshot_id | Original authenticated source provenance |
| payload.data.account_version / source_version | Master versions captured at submission |
| payload.data.note / planning_only | Optional escaped user note, explicit proposal-only semantics |
| status / version | Created draft/1 then submitted/2 in one atomic transaction; no intermediate user-visible draft |

Read uses latest source by ending date/publication sequence and latest analysis request by signed audit sequence; pending/failed or invalid newer analysis blocks fallback. ArAnalysis.verify authenticates source freshness, run namespace/hash/code, signed completion and document indexes; ArAnalysis.document authenticates visible and selected payloads. Native portfolio and document payload must agree. No fresh analysis, synchronization or SAP request is triggered by the checklist.

Submission authorizes WC view/plan/submit and AR view, then locks actor/company/role permissions, source and receiving bank. Exact namespace is checked again after locks. Amounts must be positive/noncancelled/current-run invoices of the same currency. IDs are distinct with max100. Source lock serializes same-source account submissions. Latest account/week revision must equal posted base_id. Other latest active current/future account/week proposals cannot reuse an invoice; older superseded versions are not counted. These proposal allocations are separate from approved budget capacity and are never summed into that capacity or forecast. Actual concurrency/load certification is not claimed from sequential stale-version negatives.

Audit: `cash.ar_checklist_viewed` records scoped counts/environment without customer PII; `cash.created` signs immutable payload hash/actor/company; `cash.transitioned` signs submitted version/state in the same transaction. Existing denial/view and `cash.operation_rejected` logs apply. History authenticates both immutable input and final state using CashEvidence.workflow. Original cash SQL triggers retain input/history and reject deletion. Rollback retains all populated evidence.

See [plan](wc-ar-checklist-plan-20261122.md), [manual](../guides/rencana-ar-checklist.md) and [delivery](wc-ar-checklist-delivery-20261122.md) for scope, verification and limitations.
