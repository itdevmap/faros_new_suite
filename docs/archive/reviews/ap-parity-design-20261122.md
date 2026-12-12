> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AP analysis and premium workspace design

The AP-specific orchestration mirrors the current AR contract while reusing DocumentSettlement, Decimal, PaymentInstruments, FinancialEvidenceProjection, ArPortfolio, ArApplicationDates, ArRecommendations, ArPortfolioView, existing premium CSS/JS/assets, approval policy, immutable snapshots and Bank evidence. These shared algorithms do not infer settlement from PaidToDate. AP source discovery, identity types, permissions, HMAC namespace, table sidecars and operational vocabulary remain AP-specific.

| SAP source | Identity / direction | Treatment |
|---|---|---|
| PurchaseInvoices | ObjectType18 + DocEntry, supplier CardCode | AP invoice; control-account credit establishes liability |
| VendorPayments | ObjectType46 + DocEntry | Outgoing supplier payment; control-account debit reduces liability |
| PurchaseCreditNotes | ObjectType19 + DocEntry | Verified native base relationships reduce liability once |
| PurchaseDownPayments | ObjectType204 + DocEntry | Discover exact links; unsupported drawn net/gross/tax contract remains unproved |
| JournalEntries | JdtNum plus native OriginalJournal/Original | AP invoice/payment/credit validation; same supplier JE is candidate evidence, not inferred invoice settlement |
| InternalReconciliations | ReconNum plus exact SrcObjTyp/SrcObjAbs/TransId/TransRowId | Only captured verified applications; never claim exhaustive IR |

## Calculation contracts

Current invoice portfolio = DocTotal minus PaidToDate in the same currency and extraction basis, after active/canceled/reversed, balance, installment and down-payment guards. Never subtract OP/CM again. Historical open amount = documented total minus independently proven actual applications as of cutoff; current PaidToDate is not proof of historical cutoff. Unknown stays null. The two bases remain visible and separately filterable.

Due classification uses due date and extraction date for current portfolio, or cut-off for strict history. Due today is not overdue. Due soon is the next7days; not-yet-due includes due soon. Five buckets: not due,0–30 (including day0),31–60,61–90,>90. Missing installment due/amount/paid reconciliation makes aging unknown independently of known invoice balance. Native currencies never summed together; no implicit FX consolidation. Four7day contractual due groups are informational, not approved payment budget or SAP actual cash.

Supplier OP unapplied residual requires active document, verified cash instruments, native AP applications, one matching supplier-debit journal, no reversal and full application coverage. Account payments and customer refunds are classified separately. Canceled/unsupported/missing links remain review or system wait. Multiple installments to one invoice are grouped for capacity; one-to-many/many-to-many require exact source links, same supplier/source/currency and aggregate capacity. WHT, discount, complex DP and multi-base/FX unsupported contracts remain guarded.

Recommendation rule points reuse AR: partner25, verified source relationship25, reference20, exact amount20 (valid partial10), date up to10. Not probability. Reference waiver from Bank does not apply here. Ambiguous investigative candidates are review-only; native verified matching occurs automatically without manual allocation action. FAROS proposals/approval do not change SAP balances.

## Physical relationships / dictionary

```mermaid
erDiagram
    SAP_SNAPSHOTS ||--o{ AP_ANALYSIS_RUNS : authenticates
    AP_ANALYSIS_RUNS ||--o{ AP_DOCUMENT_RESULTS : signs
    AP_DOCUMENT_RESULTS ||--o{ AP_EXCEPTION_TASKS : investigates
    AP_ANALYSIS_RUNS ||--o{ AP_ALLOCATION_CLAIMS : supplies
    RECONCILIATION_CASES ||--o{ AP_ALLOCATION_CLAIMS : reserves
    RECONCILIATION_CASES ||--o{ RECONCILIATION_SNAPSHOTS : approves
    RECONCILIATION_SNAPSHOTS ||--o{ AP_SETTLEMENTS : records
```

One additive migration creates4AP sidecars. Every source namespace includes company/source/environment/CompanyDB; runs also bind snapshot/version/cutoff/currency/actor/engine hash. Payloads encrypted, search uses keyed hashes, immutable result rows authenticated against signed run manifest. Native document IDs cannot collide across sources. See migration for field-level definitions; structure matches existing AR sidecars, with AP names and AP scan index. Existing68tables and31migrations are retained, resulting in72tables/32migrations after application.

| Table | Key fields / purpose |
|---|---|
| ap_analysis_runs | UUID; namespace, actor, cutoff, currency, status, request/input/content hashes, encrypted payload; unique actor/request; completed run update/delete blocked |
| ap_document_results | UUID; run FK, native family/source_key, keyed supplier/search hashes, dates,3status axes, decimal amounts, score, payload/index hashes, encrypted payload; unique run/family/source_key; update/delete blocked |
| ap_allocation_claims | UUID; case/run FKs, source namespace, payment/invoice edge, mode, keyed supplier, decimal amount, state/version/hash; unique case/edge; history delete blocked |
| ap_exception_tasks | UUID; result FK/source namespace, family/key/category/priority/state/assignee/version, encrypted notes/attachments/resolution/evidence payload, signed hash; source/family/key/category unique; history delete blocked |

## Integration / audit / UI

AP page uses current AR layout and CSS/JS hooks, with AP labels and permissions. Existing AP holding remains an additional tab with original protected action routes and publisher. ApHoldingWorkspace reads bounded signed AP evidence instead of repeating a raw snapshot scan; this fixes the actual30second timeout on the old display path. Server-side filters, sorting, paging, protected search body/session token, source revision and CSRF are retained. SAP statuses, FAROS matching and workflow are distinct. Loading polls cached analysis only. No full sync or per-row SAP calls on page opening.

GlobalSourceContext registers AP runs/claims/tasks with the existing company/source/environment query scope, matching AR. Result rows are accessed through authenticated source-scoped run IDs. Explicit two-CompanyDB tests use the same native invoice/payment keys and reject foreign run/task/selected-row actions despite permission to both sources. No grants or roles are changed.

AP source refresh uses ap_open_items with a90day requested activity window, old open AR/AP documents and exact dependencies. Shared global source publication retains AR open-item population. Extended lower-bound1900 is not historical GL coverage; Bank activity guard recognizes both AR/AP modes and keeps true requested activity start. Signed source request and coverage, bounded typed selection, exact dedup and atomic publish remain mandatory. No production write activation.

AP claims invoke original approval policy/SoD/capacity locks and immutable snapshot publisher. Return/reject releases only own claims; approved attribution is not a SAP application. Existing Working Capital future-line validation rejects unpaid-proposal reuse where cash has already gone out. Bank links require original Bank and AP view permissions; no bank movement or SAP invoice is duplicated.

Audit events cover ap.analysis_queued/started/completed/failed, workspace reads, exception/version transitions, claims, protected attachment/activity reads and generic original approval/snapshot events. New refresh uses original signed sap sync events and source coverage. No credential/provider payload/partner search is added to audit metadata. Original AR source/views/migrations, security grants, Bank policy and canonical UAT are protected by before/after hashes.

Rollback follows the scope runbook: disable AP entry/automation, drain jobs, restore only owned hash-checked code while retaining all evidence and finance. AP table rollback refuses populated history. Retain Bank activity-window guards while any extended source is published. Historical GL/IR/official report/13-company business certification remains outside fixture PASS claims.
