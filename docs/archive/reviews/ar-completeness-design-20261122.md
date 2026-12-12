> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR source completeness, financial boundaries and runtime

Continuation authorized by the user; implemented21November UTC/22November2026 WIB. See [scope written before implementation](ar-completeness-scope-20261122.md). One active AR continuation, local/Testing only.

| Component | Change | Impact/control |
|---|---|---|
| SapSync / SapClient | EXTEND SAFELY: explicit ar_open_items mode, bounded open/identity GETs, signed request, persisted coverage signature | Existing period mode retained; actor/source version rechecked; no partial publication |
| SapArCollector | ADD NEW: normal period objects plus all open AR invoice/CM/DP documents dated through cut-off, native IP/CM invoice identities and invoice/credit/DP journal dependencies | Encrypted per-object spool; exact duplicate accepted once, changed duplicate rejected; fixed9 object set,10k/object,500pages/query,1500pages/collection,existing256MB output limit |
| SapActivityWindow / Bank consumers | ADD / EXTEND: separate complete activity period from older AR dependency dates | Bank lines, candidate range, bank transaction mutation and movement comparison use requested_period lower bound; a1900 header is never exhaustive journal/GL proof |
| ArAnalysis / ArReconciliation / projection | EXTEND SAFELY: preserve native DocType, exclude account/supplier receipts from customer-AR KPIs, guard incompatible AR document type; sum installment lines per target before residual comparison | Native invoice/journal/cash/currency/customer/discount/cancellation/cut-off guards retained; AP settlement defaults unchanged |
| ArAutomation / ArWorkspace | EXTEND SAFELY: existing-run lookup without mutation locks; actor-before-source order for missing-run creation; bounded read-transaction retry | Full read freshness/integrity verification remains; no grant/approval bypass or endless failed-run retry |
| ArReadiness / canonical AR panel | ADD NEW: signed aggregate source diagnostics and authorized queued source refresh | View-only cannot synchronize. Refresh requires ar.reconcile AND sap.sync.execute. Source/cut-off retained. Page GET never launches a full SAP sync |
| ArReportComparison / local helper | ADD NEW: exact native invoice-row comparison with supplied SAP report | Company/source/environment/CompanyDB/currency/date/object identity strict; equal totals cannot hide different invoices; private encrypted discrepancy artifact plus signed audit; no company GL/UAT certification |
| SapRuntime / startup | ADD / EXTEND: separate sap queue worker with environment/database lock, health and graceful stop | SAP job does not occupy Bank/AR queue; existing web/intake workers retained; second managed SAP worker exits without consuming jobs |
| AR mint CSS | EXTEND: real currency values/notes fit; KPI grid height grows at responsive breakpoints | Same font family/assets/sidebar; fixed85px row at wide desktop; no overlapping second KPI row at1280px |

## Source semantics

`coverage_mode=period` is unchanged date-range synchronization. `ar_open_items` preserves the user-requested activity start in `requested_start`, and uses a source identity lower bound1900-01-01 so older captured documents are not represented as occurring inside the requested activity period. Coverage explicitly records requested_period, complete open collections, exact older-document counts and unresolved dependency counts. Open collection completeness means bounded pagination completed for current documents dated through cut-off; SAP multi-request reads are not an atomic SAP database snapshot.

The physical header lower bound is not journal collection completeness. `journal_collection_checked=false`, `company_ledger_complete=false`, and `internal_reconciliation_exhaustive=false` are explicit. `period_journals_complete=true` applies ONLY to requested_period. SapActivityWindow validates that range and Bank uses it for candidate capacity, eligible transactions and Bank-to-GL movement. Historical GL closing remains unknown. The current actual bank statements and the2 automatically matched transactions are within this activity period.

All9 families remain available to directly related Bank/AP flows:ChartOfAccounts,CreditNotes,DownPayments,IncomingPayments,Invoices,JournalEntries,PurchaseCreditNotes,PurchaseInvoices,VendorPayments. Open AR Invoices/CreditNotes/DownPayments are searched beyond the activity start. Missing normal invoice IDs referenced by PaymentInvoices or Credit Memo bases and missing journal IDs from document TransNum are fetched in20-ID batches. Wrong/duplicate identity, future/invalid date, pagination origin/filter changes, changed overlapping source row or resource limit fails the run without publishing a partial snapshot. Zero open/period DownPayments does not mean no historical closed DP exists; unsupported gross/net/tax contracts remain guarded.

Current SAP native invoice open balance is still separate from historical FAROS source settlement. Native paid-to-date is not copied into historical proof, cash is not counted twice, and native closed does not automatically become FAROS verified matched. Account/rSupplier receipts remain in the immutable SAP source; they are excluded from customer-AR lists. A noncustomer receipt carrying AR invoice applications is a conflict rather than a silently excluded match. Multiple installment lines on one invoice compare the SUM of native applications to that invoice's verified sum; duplicate installment identities remain rejected.

## Schema, dictionary and relationship diagram

One additive migration:`2026_11_22_000001_add_ar_source_coverage_mode.php`.31 migrations/68 tables after implementation; original30 migration files unchanged. No new finance table.

| Table/field | Type/default | Meaning |
|---|---|---|
| sap_sync_runs.coverage_mode | varchar24 / period | Typed retrieval contract:period or ar_open_items; unsupported values denied |
| sap_sync_runs.requested_start | date nullable | Original complete period start for extended AR collection; null for period mode |
| sap_snapshots.coverage | existing signed JSON | mode/requested_period/open_collections_complete/older_document_counts/missing_dependencies/object_counts; journal and ledger completeness flags |
| ar_analysis_runs.payload.coverage | existing encrypted signed JSON | readiness diagnostics, excluded_account_payments, excluded_supplier_payments; native source coverage |
| ar_document_results.payload | existing encrypted signed JSON | Existing portfolio/source links; invoice/payment financial definitions retained |

```mermaid
flowchart LR
  User[Authorized AR refresh] --> Run[SAP sync run: mode / requested period]
  Run --> Period[Complete period collections]
  Run --> Open[Older open AR invoices / CM / DP]
  Period --> IDs[Native invoice and journal identities]
  Open --> IDs
  IDs --> Spool[Encrypted deduplicated source buffer]
  Spool --> Snapshot[Immutable signed SAP snapshot]
  Snapshot --> AR[Signed automatic AR analysis]
  Snapshot --> Window[Authenticated activity-window boundary]
  Window --> Bank[Bank candidates / transaction guard / GL movement]
  AR --> UI[Portfolio / aging / source readiness]
  AR --> Compare[Optional supplied SAP invoice-row comparison]
  AR --> Approval[Existing guarded FAROS workflow]
```

## Audit and permissions

sync.queued includes a hash of the immutable request namespace, actor, source version, dates, objects and coverage mode; execution/publication authenticate the request for extended mode. sync.completed authenticates content, sync.coverage authenticates the persisted JSON representation (MySQL key ordering), and AR queue/start/completed/failed events retain signed run/result indexes. Workspace views are audited. Comparison stores only sanitized counts/status/checksum in audit, with discrepancy rows encrypted privately. SAP POST is still limited to exact Login/Logout; source configuration, credentials, roles and grants are unchanged.

## Rollback

Disable/remove only the new refresh entry point when rolling back functionality and wait for owned queues to finish. Restore owned deltas only after comparing current SHA with the delivery manifest, preserving all later work. Keep all published snapshots, signed analyses, audit, claims and finance. **Retain SapActivityWindow and Bank enforcement while ar_open_items snapshots exist**; reverting those guards alone would let older dependency dates masquerade as a complete Bank period. Do not run an older SapSync implementation against queued extended-mode runs. The additive fields may remain. Migration down refuses if any extended run exists; no populated historical evidence is deleted. No Production deployment or SAP correction performed.

Primary SAP semantics consulted:[payment recipient DocType](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKHelp/SAPbobsCOM~Payments_members.html), [native receipt invoice types](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-US/SDKhelp/SAPbobsCOM~Enumerations~BoRcptInvTypes_EN.html), [Payments_Invoices identities](https://help.sap.com/doc/089315d8d0f8475a9fc84fb919b501a3/10.0/en-us/sdkhelp/SAPbobsCOM~Payments_Invoices~DocEntry.html). Unsupported non-invoice relationships are not inferred from similar keys or amounts.
