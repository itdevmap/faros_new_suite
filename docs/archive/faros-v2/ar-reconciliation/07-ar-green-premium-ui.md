> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

# Green Premium UI and user guide

Phase B implementation record - 19 November 2026.

The new UI reuses the actual shared mint dashboard shell, dark green sidebar, FAROS logo, lighthouse/skyline, typography, icons, source selector and pending states. Reference files are the existing master premium dashboard and faros_ar_reconciliation_dashboard.png. No new UI framework or fabricated financial numbers were introduced.

Composition follows the reference: six KPIs, progress plus aging summary, filter left / invoice list center / recommendation panel right, then AR Aging, Exception, Recent Activity and Top Customers. CSS is isolated under .ar-v2-workspace; legacy AR CSS is excluded only on the enhanced operational page. This fixes the old selector collision. Five viewport screenshots and geometry checks are technical visual evidence, not a pixel-identical or business-UAT claim. Narrow screens stack panels and retain usable table scrolling.

1. Select the authorized global company/source/environment. Open Rekonsiliasi AR. Expand Periode, sumber & analisis to select cut-off/currency. Analyze reads an existing cached snapshot through the queue; it does not start SAP synchronization.
2. Read coverage before using a total. Belum terbukti means evidence is incomplete. Known subsets are labeled separately. KPI values follow the selected authorized scope, not reference-image numbers.
3. Use Daftar Invoice / Incoming Payments and server filters. Search is a private POST with an opaque URL token. Sort headers and page links query indexed FAROS rows. Customer, dates, status, currency, amount and aging filters stay in context.
4. Select a row to inspect three statuses, dates, source amounts, applications, component scores and gates. Open Matching Workspace for all candidates and the same-customer many-to-many matrix. Cocokkan di FAROS saves a guarded local attribution; it does not post SAP.
5. Simpan Draft Review uses the existing source review. Open Approval for maker submit, separate reviewer review, and authorized approver finalization. A rejected/stale/unknown case cannot bypass the engine.
6. Open an Exception to claim/assign/escalate/hold, add notes or scanned private evidence, request SAP correction and resolve against fresh verified results. See document 09.
7. Aging buckets and top-customer links filter actual invoices. Recent Activity opens authenticated audit detail. Bank links trace approved source evidence; Working Capital links open weekly planning, subject to its independent eligibility and cut-off checks.

Local rollback: disable FAROS_AR_WORKSPACE and retain sidecar/audit/approved data. Existing preview/AR source workflow remains available. Exact activated state and screenshots are in the delivery evidence.

Incoming funds with known capacity may be saved as a review proposal; full and excess payments preserve their source residual. Multiple possible proposals are marked Perlu Review. Pagination size is selectable (15/25/50). Invoice detail distinguishes Overdue, Due Soon within seven days, Not Yet Due and an unverified balance. Resolving an exception selects the latest matched result automatically; users do not enter a technical UUID.

Wide desktop uses bounded scroll panels for filters/invoices/detail so the four lower sections stay near the workspace. SAP/workflow source detail per row and candidate score/gate breakdown are expandable; information remains available while the initial composition stays compact.
