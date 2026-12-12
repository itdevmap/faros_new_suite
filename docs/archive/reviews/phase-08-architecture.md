> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase08 AP and Holding evidence architecture

Reuses exact DocumentSettlement/signed reconciliation workflow; explicit AP policy PurchaseInvoices/PurchaseCreditNotes/VendorPayments, types18/19/46, it_PurchaseInvoice, OriginalJournal ttAPInvoice/ttAPCreditNote/ttVendorPayment, reverse control direction. Same dated source applications/group/partial/credit/IR dedupe/capacity/FC/LC/historical due/cancellation/unknown/GL safeguards as AR. Bank matched never changes AP settlement. Approval review preserves exceptions, not fabricated Paid/Verified.

```mermaid
erDiagram
 sap_snapshots ||--o{ reconciliation_cases : ap_source
 reconciliation_cases ||--o| reconciliation_snapshots : independent_approval
 reconciliation_snapshots ||--o{ ap_settlements : source_results
 reconciliation_snapshots ||--o{ holding_payment_links : attribution_snapshot
 reconciliation_snapshots ||--o{ holding_payment_links : subsidiary_ap_review
 bank_transactions ||--o{ holding_payment_links : holding_cash_evidence
 sap_data_sources ||--o{ holding_payment_links : two_source_namespaces
 companies ||--o{ holding_payment_links : two_company_rights
```

Migration000010: ap_settlements mirrors AR result schema: UUID/restrictive snapshot-company-sourceFKs, environment/companyDB, invoice key, encrypted BP/HMAC index, currency/cutoff/due nullable, DEC20,4 total/knownApplied/residual/open nullable, status/aging/reasons/hash, unique snapshot+invoice. holding_payment_links: UUID, restrictive attribution snapshotFK+AP review snapshotFK+banktransactionFK, subsidiary/holding companyFKs and SAP sourceFKs, environment/subsidiary companyDB, invoice/application economic keys, exact amount/currency; unique snapshot-bank-invoice-application, indexed bank and source/invoice/application. Four UPDATE/DELETE deny triggers. Case ap_hold fits existing8char module; no old finance migration changed.

Initial copied down missed Holding table; first rollback message wasn't complete proof, next up failed1050 with empty partial DDL. Corrected reverse drops and added post-down table absence verification to dedicated migrator. Empty guarded Testing recovery/down/up twice succeeded; no preceding source/audit removed. Local up follows final integration suite; populated history retained, runtime CRUD only. Evidence migration-recovery.json/final record, no migrate:fresh.

Holding links approved subsidiary AP manual-IR clearing to approved fully matched Holding bank outflow, same environment/currency/cutoff. Subsidiary manual JE debits vendor AP and credits mapped Due-to-Holding GL, balances exactly, no unrelated offset, correct origin/BP/date/reference. Bank reference agrees with JE Reference. Vendor/beneficiary relationship remains human independent review; equal BP codes across companies do not prove identity. Empty server source→HoldingCompany→clearingGL mapping denies. Current signed snapshots, original bank scan/parse/correction/approval and current source GL mapping rechecked. Bank alone/net AP GL zero without invoice IR never Paid.

ap_hold namespace is subsidiary source with encrypted bank/AP evidence and both companyIDs. Maker/reviewer/third approver need ap.* for both, approval grants both, plus bank.match.view+bank.statement.view on Holding company. Fresh actor/reviewer locks, consistent company/source/account locks, version/hash/source/capacity revalidation. Pending draft doesn't reserve. Sum attribution<=bank outflow and<=actual clearing application across review/resync IDs. Claims validated against signed parent snapshot, including forged INSERT negatives. Snapshot/claim/case/audit atomic. No new bank allocation/AP result update. Independent AP row remains identical before/after. Due-to-Holding account separate; no group-debt elimination/funding request/actual transfer.

Existing workspace/ap operational (production automatic, local accepted preview retained), POST documents/ap/cases/actions and holding/cases/actions under AP Alokasi. Five-tab mint layout, server filters/paging, BP URL hashes, scoped actual bank selector/suggestions, pending/disabled/single-flight/error/success, responsive tables. AP-only role without bank reads cannot see bank IDs/options or Holding detail. Remaining values belong to case snapshot; fresh capacity wins over stale browser.

Audit ap.workspace_viewed/operation_rejected, holding.operation_rejected and recon.*: IDs/hash/version/status/counts only; encrypted financial payload. Both source namespaces/environment/companyDB verified through immutable source snapshots. Positive SAP/scanner evidence isolated labeled Testing contracts only; no production seed or business SAP writes.

Integrated hardening: parser/private download requires latest authenticated import.scanned event matching UUID/company/actor/version/SHA/status. Raw clean flags insufficient. AuditTrailService.authenticate verifies event HMAC using current/previous key; full chain/head still checked at financial approval. Negative reproduced prior HTTP200 on forged flags; final409/parse rejection/forged-HMAC rejection. Audit append-failure tests retain actual authentication and fail publication append, preserving rollback target.

Bounds:10k objects,50k nested lines,100 selector candidates,15-row main pages,DEC20,4 excess precision rejected, same-currency attribution. Ambiguous cancellation/discount/WHT/multi-IR/FX/history stays unknown. SAP extraction not atomic DB snapshot; real identity/metadata/scanner/signatures/credentials/Gmail consent/UAT/deployment unavailable. No100k approval throughput or production certification. Phase09 budget/verified cutoff/forecast/Funding Holding outside authorization.
