> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Bank and AR traceability

Phase B implementation record - 19 November 2026.

AR detail derives related IncomingPayment economic keys from actual source applications. It searches approved Bank snapshots within the same source and cut-off and only for a user with bank.match.view. Case integrity, approved status, frozen snapshot payload hash/namespace and authenticated recon.snapshot_completed proof are required before a reference is shown.

The Bank document-allocation drawer exposes an AR link only for Invoices/IncomingPayments and only when the enhanced AR flag and ar.view permission allow it. The link opens source-scoped Incoming Payments using the SAP key; it does not duplicate a bank statement or create an AR payment. Navigation retains the existing global source middleware.

The economic chain remains BankTransaction -> approved BankAllocation / journal proof -> SAP IncomingPayment -> PaymentInvoices -> invoice(s). A bank matched cash leg is not evidence that SAP invoice/Internal Reconciliation was changed. AR approval does not create Bank allocations. Original Bank automation/global unlimited policy and temporary reference waiver are preserved; the waiver does not award AR reference points.

Existing BankMultipleAllocation and source/permission tests are part of focused regression. Actual Bank data/policies and finance counts before/after the authorized local AR build are recorded in actual-build evidence. No new financial Bank case or allocation was created by the AR implementation helper.
