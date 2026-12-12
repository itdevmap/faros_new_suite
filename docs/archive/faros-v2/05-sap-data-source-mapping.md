> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Metadata reader tersedia; SMA live metadata timeout, bukan kontrak verified. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 05 — SAP data source mapping and evidence contracts

Audit of configured code and existing stored metadata only. **No new SAP request, login, sync, endpoint/property verification or HANA operation in PHASE A.** [Current object configuration](../../../faros-app/config/sap.php), [client](../../../faros-app/app/Services/Sap/SapClient.php), [policy](../../../faros-app/app/Services/Sap/SapPolicy.php). Future endpoint changes must first verify the selected source's actual `$metadata` and typed read contract; names here do not establish live compatibility.

| Family | Existing configured read/key/date | Role / limitations |
|---|---|---|
| Incoming Payments | `IncomingPayments`, DocEntry, DocDate | Customer receipt evidence via PaymentInvoices and bank/GL journal relationship; payment document is not a second cash leg |
| Outgoing Payments | `VendorPayments`, DocEntry, DocDate | AP payment evidence; display label OP need not match endpoint name |
| AR invoices/credits | `Invoices` / `CreditNotes`, DocEntry, DocDate | Settlement base/application evidence; credit not inherently bank movement |
| AP bills/credits | `PurchaseInvoices` / `PurchaseCreditNotes`, DocEntry, DocDate | Same; netting/downpayment draw unsupported combinations stay blocked |
| Journals | `JournalEntries`, JdtNum, ReferenceDate | Canonical cash economic key `(source_id,JdtNum,Line_ID)`; currency uses LC/FC and configured source LC |
| GL master | `ChartOfAccounts`, Code, no date | Active eligible bank mapping; actual AcctCurrency and compatible Currency accepted only without conflicts |
| Internal reconciliation | `InternalReconciliations(ReconNum)` keyed GET | Explicit known IDs required; unrestricted collection enumeration not supported. No complete coverage inference |
| AR/AP down payments | **Not configured** | Add only after actual metadata contract verifies document/payment/invoice draw/base relations and journal effects; do not guess endpoint/property support |
| Bank transfers | No separate configured endpoint | Existing two fully matched bank legs link through explicit transfer workflow; identify payment/journal relations before any extra endpoint |
| Intercompany | No universal configured SAP entity | Explicit two-company/source evidence, both-company permission and audit; never ordinary cross-company candidate matching |

## Namespace and coverage

Bind company_id + sap_data_source_id + environment + company_db + source version + completed snapshot id/content hash to every evidence reference. Production sync/session is currently denied in code. Testing self-signed TLS exception is per-source and authorized in existing design; retain default verified TLS, DNS pinning, no redirects/proxies and GET-only business methods. No new TLS setting changes.

Current limits: period ≤366 days, page size20, ≤500 pages /10.000 rows per object, bounded response/spool, source active/version checks, only one queued/running source sync. Period sync does not equal incremental sync: no reliable changed-document watermark, cancellation/reversal refresh policy or composite baseline exists yet. Do not request blind 2020–2026 sync or remove caps to satisfy history.

Candidate date window is ±7 calendar days inclusive, bounded by reconciliation cutoff. Ensure authorized snapshots explicitly cover the required lookback and relevant document links; an upload/sync request's explicit dates must not be silently expanded. PostingDate, value date, link/application date and update date have separate meanings. Cross-month windows require a verified composite manifest or additional explicitly scoped source evidence; current single-snapshot reader cannot imply complete history by merging arbitrary periods.

## Payment ↔ journal ↔ document contract

Each recommendation stores display document identity plus verified canonical JE/line identity and source snapshot/version/hash. Resolve exact payment-to-journal linkage only through confirmed fields and direction/account/currency/amount reconciliations. Incoming/Outgoing + JE must consume a **single economic capacity**. Linked invoice/credit/DP supplies context or settlement evidence; it does not create bank cash unless a supported payment/journal leg establishes that effect. Missing relation → recommendation/investigation with reason, no auto-match.

`FinancialEvidenceProjection` currently omits many raw fields (payment journal links and DP-specific fields are not a supported complete contract). Adding UI labels alone cannot fix this. Preserve full raw row integrity checks, then deliberately add minimum required projected fields with metadata/type/version tests. Cancelled/reversed/withholding/discount/net-credit cases require independent as-of proof.

## BLOCKED evidence, not guessed data

Latest historical SMA delivery reports snapshot history from September2026 versus earliest journal April2020, unknown AR/AP balances and one AP control blocked SETTLEMENT_OVERAPPLIED. PHASE A aggregate queries confirm stored snapshots/rows, not source document validity. Supporting DP/composite history is **BLOCKED pending verified source-specific contract**. Draft the schema/negative cases now; do not weaken capacity or treat missing amounts as zero. Source-specific verification later needs authorized Testing reads and evidence retention, never SAP writes.
