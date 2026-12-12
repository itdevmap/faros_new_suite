> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_COMPLETENESS_DELIVERED_20261122 -->
Latest 22 November 2026 WIB:authorized AR source-completeness continuation delivered locally. Read `docs/reviews/AR_COMPLETENESS_DELIVERY_20261122.md`, design and `docs/guides/AR_SOURCE_COMPLETENESS.md` (paths from repository root). Actual SMA Testing/source1/version3:one immutable11364-row source refresh,1172 invoices including243 pre-September;631 verified matches. Native captured-invoice outstanding250/Rp1881500251.94,overdue120/Rp709779031.28 at extraction21Nov23:42WIB (document cutoff18Nov), not whole-company ledger.217account/6supplier receipts excluded from customer AR;1076customer payments,19unverified residuals (17canceled/2non-invoice).541historical balances still unproved on expanded population; same926old invoices530->531matched with no known-to-unknown regression.

31 migrations/68tables:only2additive sync metadata fields; preserve original30migrations/UAT/security. Signed mode/request/coverage, bounded open/native dependency GET, automatic AR analysis, receipt/installment correction, source-readiness UI, optional real-report comparison, separate SAP worker in START_FAROS_APP.ps1. Bank activity-window guards MUST remain while extended snapshots exist;1900dependency header is not exhaustive GL history. Existing Bank unlimited/global/reference-waiver policy retained; actual source refresh triggered2authorized Bank matches (cases/snapshots3->5,allocations221->223), all5cases authenticated; ARclaims/settlements/tasks/cash plans0.241latest unique technical cases pass with full provenance;8actualHTTPcounts/fiveviewport checks pass, not business UAT/13realcompanies/15kP95 certification. Historical IR/complex contracts,12company configs and official reports remain waiting; Gmail decision unchanged. Full audit/source/history preservation and owned preimages/manifest/patch under `docs/evidence/ar-completeness/2026-11-22/`. Explicit autonomous authorization persists; no repeated phase approval or Production deployment. Do not overwrite newer records with old generators.
<!-- /AR_COMPLETENESS_DELIVERED_20261122 -->

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

# SAP source mapping and evidence boundaries

Phase B implementation record - 19 November 2026.

Business documents remain strictly read-only. Login/logout session calls retain the existing transport exception. This enhancement reads existing authenticated snapshots; it does not post invoices, payments, journals, cancellations or Internal Reconciliation.

Identity is company_id + sap_data_source_id + environment + company_db + family/ObjectType + DocEntry. DocNum is display/search only. CardCode and native currency constrain every allocation; source locks prevent cross-company consumption.

Invoices retain DocEntry/DocNum, CardCode/CardName, dates/due date, native total, control/TransNum, current DocumentStatus/CancelStatus and PaidToDate fields. Current extracted status is labeled separately from historical as-of balance and SAP Internal Reconciliation. PaidToDate is not used to invent a historical settlement.

IncomingPayments retain PaymentInvoices relationships, dates/references, CashSum/TransferSum (or FC), and minimal PaymentChecks/PaymentCreditCards amount/currency/LineNum collections. `PaymentInstruments` accepts explicit complete headers or native collections; explicit empty collections prove zero, absence/malformed/duplicate/foreign instruments or conflicting header-vs-collection totals yield unknown. Sensitive card/check details are not copied to the projection.

All applications must have correct object, invoice/BP/currency relationship, valid dates, source evidence and capacity. Payment totals count each economic payment once across control accounts. Global application completeness and journal origin/BP/non-reversal proof are required before unapplied funds are known. Credit applications remain source applications, never incoming cash supply.

The actual SMA Testing source has 926 invoices, 1,287 incoming payments and 1,366 application lines in the audited snapshot. Its historical/IR baseline and several source contracts remain incomplete. The adapter repairs collection mapping; it cannot establish missing external evidence. DownPayment and unsupported multi-base/FX/tax credit cases stay blocked/unknown instead of bypassing DocumentExposure.

Metadata inspection field presence is recorded in evidence/phase-b/mapping-inspection.json without printing document values or credentials. No new live SAP synchronization was required for implementation verification.

Documents without a valid classifiable native currency are counted in signed run coverage and explicitly block the corresponding final totals; an empty selected-currency result must not hide such unknown records as a zero balance.
