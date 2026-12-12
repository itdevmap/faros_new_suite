> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

# Allocation and matching rules

Phase B implementation record - 19 November 2026.

SOURCE_ATTRIBUTION records FAROS attribution of actual dated SAP PaymentInvoices edges. A payment may fund several invoices and an invoice may have several payments. The many-to-many matrix retains each edge and amount. Its approval never adds those amounts to SAP settlement again.

UNAPPLIED_PROPOSAL reserves a proposed attribution of already received, verifiably available money to a known open invoice. This is an investigative FAROS proposal; only an authorized SAP user can correct SAP. Approval in FAROS does not manufacture a source application, reduce SAP outstanding or mark SAP reconciled.

Create, submit, review and approve revalidate full current authenticated source, original case policy and held tasks. Every line is positive, unique and bounded by source edge/payment/invoice capacity. One case uses one source, BP, currency and control. Fresh company and financial permissions are checked inside mutation locks. All claims, including released rows, must have authentic audit proofs and frozen case/line/mode/run identity.

Source, actor and claim locking serialize competing reservations. Return/reject releases only that case's claims with signed lifecycle events. Re-submit rechecks capacity; rejected cases cannot resume. Idempotency binds maker/request key and normalized request hash; differing content cannot reuse a key. No fuzzy cross-customer or cross-company allocation is supported.

Matching classes are mutually exclusive: MATCHED for fully established zero-open source settlement; PARTIAL_MATCH for known partial source application and positive open balance; UNMATCHED for known open balance with no established application; NEEDS_REVIEW for uncertain evidence; DISCREPANCY for established conflicts. Unknown is not equivalent to unpaid or zero. Canceled historical uncertainty remains in coverage.
