> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AR source automation - implementation design, 21 November 2026

The active scope follows the explicit user instruction to perform source search and reconciliation automatically. Existing financial permissions, native SAP evidence, source isolation, approval and immutable history remain mandatory. SAP business GET only. No schema change.

| Existing component | Reuse/change | Impact and control |
|---|---|---|
| SnapshotEvidence / signed SAP cache | REUSE | Authenticate original rows before graph/projection; no UI row requests |
| ArReconciliation / DocumentSettlement | EXTEND SAFELY | AR-only posting-date resolver and allocation capacity by target control; AP default strict LinkDate contract unchanged |
| PaymentInstruments | NO CHANGE | Exact native instruments and source cash cap, missing does not become zero |
| ArAnalysis / immutable read model | EXTEND SAFELY | Signed automatic graph, engine revision, source waiting state; no historical overwrite |
| ArAutomation | ADD NEW | Authorized, source-locked, idempotent queue after compatible sync or missing/stale page analysis |
| SapSync | EXTEND SAFELY | AR refresh includes DownPayments; completion schedules authorized AR read analysis, failure does not roll back a completed sync |
| AR canonical Blade / existing mint CSS / control module | EXTEND SAFELY | Source result panel, automatic-match indication, bounded pending refresh and system vs human work |
| AR claims / workflow / Bank / Working Capital / security | REUSE / NO CHANGE | No claim, approval or cash plan invented by source analysis; directly related regression checks |

## Rules

A standard original Incoming Payment application uses native ObjectType 13 + DocEntry + customer + currency and payment posting date when optional LinkDate is absent/null. An explicit valid LinkDate retains its cut-off; invalid date, payment before invoice, future application or canceled payment never supplies settlement. SAP documents LinkDate as Poland-specific; requiring it globally was incorrect. AP behavior is preserved through default hooks.

Global cash is capped by exact PaymentInstruments total across all normal native invoice lines. Journal capacity is compared with applications to invoice controls in the current control scope, rather than comparing all controls against one. Other target types are not silently coerced into AR cash. Capacity/duplicate/overapplication checks remain exact decimal. Any native total validation error attaches to affected invoices; it cannot mark unrelated invoices discrepant.

The automatic source graph resolves PaymentInvoices invoice identities, Credit Memo BaseType/BaseEntry, invoice DownPaymentsToDraw to ARDP, IP to ARDP to invoice, invoice TransNum to JE, same-customer manual JE investigations, and known IR rows. Manual JE display is limited to10 per invoice with an authenticated total-found/truncation count, avoiding an unbounded invoice-by-journal payload. Relationship discovery and monetary application are separate. Manual JE customer/reference/amount similarity cannot settle an invoice; validated native Internal Reconciliation is required. ARDP links are discovered automatically but gross/net/tax draw contracts stay unverified instead of manufacturing payment cash. Unsupported multi-base credit, FX IR and historical coverage remain explicit.

MATCHED is verified source settlement; no local case is needed to recognize an already settled SAP invoice. PARTIAL_MATCH and UNMATCHED require a proved open balance. WAITING_SOURCE is system-owned missing coverage, not a manual matching task. NEEDS_REVIEW is human business investigation; DISCREPANCY is a proved conflict. SAP document status, matching state and local workflow remain separate. A zero-value settled invoice is included in MATCHED document count but contributes zero monetary amount. Ranking score remains existing 25 customer +25 native relationship +20 reference +20 amount (10 partial) +10 date; it is not probability or authority to settle.

## Queue and security

ArAutomation uses the source row lock to serialize input-hash lookup and queue creation across users. Its input is snapshot/cut-off/currency/source version/engine hash. Same input reuses queued/running/completed/failed run. Failed execution is displayed and requires controlled explicit retry; no infinite retry loop. View-only permission never acquires ar.reconcile. Manual reanalysis stays available for authorized recovery. Engine fingerprint includes new financial/graph classes. Completed old runs remain immutable. Queue actor rights and fresh source are rechecked at execution and publication.

After SAP synchronization only a compatible required AR object set and configured local currency enqueue automatically. The AR page can request cached-source analysis, never full SAP sync. Pending UI refreshes every 10 seconds while visible, avoids focused inputs and stops after 120 seconds for the same run; failed runs do not poll. No per-row Service Layer call. Full signed index verification remains in every read; this change does not certify the previous unmet P95 target.

## Relationships and dictionary

```mermaid
flowchart LR
  Source[SAP source / company / environment / CompanyDB] --> Snapshot[Immutable signed SAP snapshot]
  Snapshot --> Invoice[AR Invoice identity]
  Snapshot --> IP[Incoming Payment]
  Snapshot --> CM[Credit Memo]
  Snapshot --> DP[AR Down Payment]
  Snapshot --> JE[Journal Entry]
  Snapshot --> IR[Known Internal Reconciliation]
  IP -->|PaymentInvoices / type 13| Invoice
  CM -->|BaseType 13 / BaseEntry| Invoice
  IP -->|type 203| DP
  Invoice -->|DownPaymentsToDraw| DP
  Invoice -->|TransNum| JE
  IR -->|native rows and JE capacity| Invoice
  Snapshot --> Analysis[Signed AR analysis run]
  Analysis --> Result[Encrypted document result + signed index]
  Result --> UI[Automatic result / system waiting / human exception]
```

Existing tables and relations remain (30 migrations, 68 tables at preflight). New payload fields: source_links[] (family, native source_key, display doc_num, date, basis, check outcomes, settlement_verified, applied_amount); invoice review_owner (SYSTEM for source waiting, USER for business-review classification; not an assigned-user task); matching_status adds WAITING_SOURCE within existing varchar column. The signed coverage includes graph basis and whether DownPayments was collected. No plaintext customer evidence is added to logs or audit. Audit contains existing analysis queue/start/completed/failed and workspace events plus ar.automation_deferred on post-sync dispatch failure.

Rollback only owned source files against preimages/current hashes; keep every new signed analysis and all actual finance/audit history. Old engine results require normal authorized reanalysis after restoring code. No DB reset, SAP correction or production deployment.
