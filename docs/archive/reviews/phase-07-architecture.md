> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase07 AR data/evidence contract

Uses Phase06 reconciliation_cases/snapshots for independent immutable review; new migration000009 adds ar_settlements and two UPDATE/DELETE deny triggers. No prior migration removed. Exact source scope/rollback PHASE_07_PLAN.md; manual USER_MANUAL_AR.md. Snapshot approval is review evidence, not SAP settlement mutation.

```mermaid
erDiagram
 sap_snapshots ||--o{ reconciliation_cases : ar_source
 reconciliation_cases ||--o| reconciliation_snapshots : freezes_review
 reconciliation_snapshots ||--o{ ar_settlements : immutable_results
 companies ||--o{ ar_settlements : scopes
 sap_data_sources ||--o{ ar_settlements : isolates
```

ar_settlements UUID PK; restrictive recon snapshotFK/company/sourceFK; environment/companyDB; invoice key; encrypted BP + HMAC index; currency/cutoff/due nullable; exact DEC20,4 document_total nullable/known_applied/residual_upper_bound nullable/open_amount nullable; status/aging bucket/reasons JSON/result hash. Unique snapshot+invoice. Payload full source applications/hash/capacity proof encrypted inside signed snapshot. A result may be inserted only through publication; consumers must validate row against snapshot payload/hash, not trust arbitrary INSERTs. Never sum repeated snapshots as independent invoices. SQL immutability retains actors and original evidence.

DocumentSettlement shared exact helper + ArReconciliation explicit AR policy: Invoices/IncomingPayments/CreditNotes, types13/24/14, payment enum it_Invoice and OriginalJournal ttARInvoice/ttReceipt/ttARCredItnote. These TransTypesEnum strings differ from numeric object IDs. Base invoice/credit TransNum binds JdtNum+Original DocEntry+posting/control/BP/currency totals. Payment economic index avoids quadratic JE scanning; capacity checked across all source invoice lines, then scoped allocation. Same installment duplicate blocked even if LineNum changes. Source LinkDate/active/currency/discount/WHT required. Raw current PaidToDate/DocStatus never as-of truth.

IR keyed coverage not exhaustive. Two-row invoice+payment/credit IR ignored as duplicate only with proven source application, JE identity/date/direction/BP/amount and cumulative capacity. Invoice+manualJE requires SrcObjTyp30 plus OriginalJournal ttJournalEntry, exact row/BP/control/amount/cancel/storno guards; payment JE cannot masquerade as manual. Multi relation/FX/unclear canceled IR remain unknown. Overapplied/duplicate/capacity errors block draft/transition. Unapplied null when incomplete/out-of-scope application; no false spare cash.

Full-history capacity proof can establish exact positive open/partial: invoice debit capacity equals bound invoice totals, all BP credit capacity already consumed by source-proven applications, no document errors and earliest-JE coverage. Unseen IR has no additional available credit to apply. GL net equality alone is insufficient; additional debit+unused credit offset negative tested. Otherwise open_amount=null, residual upper bound explicit. Fully evidenced zero distinguished from global/exhaustive live verification. Historical due date needs source UpdateDate<=cutoff; future/missing update =>aging unknown without guessing old due date. Final AR-to-GL needs historical baseline and complete corresponding subledger, else difference null.

Existing GET workspace/ar?mode=operational; production real by default, local preview retained. POST documents/ar/cases, documents/ar/cases/{UUID}/submit|review|return|approve. All auth/active/CSRF, source/company/environment scoped, ar.reconcile/submit/review/approve + company approve grant. Three actors, signed namespace/payload/version/review, fresh source/audit on each transition. Unknown stays unknown after review approval; immutable report supports exceptions without falsely completing settlement. No AR mutation from bank matched. Server-side filters and15-row pagination, HMAC BP query values (no customer code in URLs/access logs), exact strings in templates, existing partial navigation/native pending/success/error/single-flight.

Audit ar.workspace_viewed/operation_rejected plus shared recon.created/submitted/reviewed/returned/approved/snapshot_completed/action_denied. IDs/hash/version/status/count/environment only; payload/BP encrypted. Admin no global finance bypass. Phase08 AP still separate until prior delivery complete.

Primary contracts: [Documents properties](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~Documents_members.html), [Payments invoice applications](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Payments_Invoices_members.html), [OriginalJournal enum](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~Enumerations~TransTypesEnum_EN.html), [IR rows](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~InternalReconciliationOpenTransRow_members.html). Live metadata/cancellation/history consistency unavailable; unsupported variants fail closed.
