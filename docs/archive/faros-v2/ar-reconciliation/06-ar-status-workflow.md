> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

# Three independent statuses and audit

Phase B implementation record - 19 November 2026.

SAP status is the actual extracted OPEN/CLOSED/CANCELED/ACTIVE/UNKNOWN status with provenance. It does not assert historical Internal Reconciliation. FAROS matching status reflects authenticated as-of source analysis. FAROS workflow status reflects the separate local case lifecycle. These fields are displayed separately in the table/detail panel.

Existing case stages map draft -> DRAFT, submitted -> IN_REVIEW, reviewed -> PENDING_APPROVAL, approved -> FINALIZED, changes_requested -> RETURNED, rejected -> REJECTED. NO_REVIEW explicitly means no local case. Source MATCHED can exist without a financial case or approval. Existing maker/reviewer/approver independence, Testing opt-in and frozen policy remain in force.

Analysis lifecycle is queued -> running -> completed or failed; no fabricated progress percentage. Request/source/code fingerprint and authenticated queue event are bound. Completed results and runs cannot be overwritten; source/code changes require a new run. Display verifies signed manifest, indexed metadata and visible encrypted payloads. Actions re-read the original full source evidence.

Audit coverage includes analysis queued/started/completed/failed, workspace/activity/attachment views, rejected operations, signed exception changes, signed allocation claim reserve/release/approval, and existing reconciliation created/submitted/reviewed/approved/snapshot_completed actions. Audit payloads contain hashes, status/counts and reason codes instead of customer/payment text. Every history mutation is permission scoped, versioned and signed. Full-chain completion verification is recorded in final audit evidence.
