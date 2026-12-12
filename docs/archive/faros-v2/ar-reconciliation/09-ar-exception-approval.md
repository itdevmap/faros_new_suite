> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# Exception handling, roles and approval

Phase B implementation record - 19 November 2026.

ArExceptionTask supports PAYMENT_NOT_ALLOCATED, PARTIAL_PAYMENT, NO_PAYMENT_FOUND, WRONG_CUSTOMER, WRONG_INVOICE, AMOUNT_DIFFERENCE, CREDIT_MEMO_VERIFICATION, DOWN_PAYMENT_VERIFICATION, DUPLICATE_PAYMENT, MISSING_SAP_DOCUMENT, SAP_DATA_CONFLICT and CURRENCY_DIFFERENCE. Stable identity is source/family/DocEntry/category, not DocNum. Rows retain source, result, priority, assignment, state, version and encrypted signed notes/attachments/resolution.

Existing ar.view/ar.reconcile/ar.review/ar.submit/ar.approve permissions are reused. No new role grants were created. Assignment requires an active assignee with source-company view and reconcile rights. Claiming an ON_HOLD task preserves the hold. ON_HOLD and WAITING_SAP block related proposals.

Workflow: open -> claim/assign -> investigate/note/evidence -> hold/escalate/request correction as appropriate. SAP correction is a recommendation only; SAP users act outside FAROS. Correction records the original snapshot. Resolving requires a nonempty explanation, a fresh same-source/economic-document matched result with no unresolved reasons, and, after a correction request, a new snapshot and a later analysis. Reopening cannot erase that requirement. Optimistic task versions prevent stale notes/assignment overwrites; notes are bounded to 100.

Evidence attachments use existing FileValidator and MalwareScanner. Only clean accepted files are encrypted on the private statements disk with SHA-256 and signed task metadata. Downloads recheck permission, source scope, task signature and bytes, use no-store and generic names. Failed changes clean up only the newly uploaded private file.

Approval reuses original source-review and independent policy. Case approval does not change SAP status, cure missing evidence, create Internal Reconciliation or auto-close exceptions. Snapshot and source freshness are rechecked at each stage. Document 15 distinguishes backend fixtures, native browser workflow and remaining live business acceptance.

Task creation freezes exposure/currency/cut-off, matching state and source reason codes with a recommended action in its signed encrypted payload. These are explicitly labeled as evidence at task opening. The resolution form automatically supplies the latest same-document Matched result available in the verified current analysis and stays disabled when none exists; service freshness/independence checks remain authoritative.
