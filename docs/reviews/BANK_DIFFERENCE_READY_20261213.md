# Bank Difference pending diagnosis and repair - 13 December 2026

User scope: financial Dashboard, SMA source2 Production, requested cut-off2026-12-12, latest approved bank date2026-12-10. Investigate existing GL preparation jobs, canonical paired BankDifference, financial display cache and browser recovery. Directly related Bank-to-GL and shared dashboard projection only. Preserve unrelated ReportCenter/Dashboard2 work and existing source/approval/finance records.

Planned narrow ownership if confirmed: DashboardDisplayProjection, dashboard-display.js and dashboard-display-status Blade, related controller only if needed, focused display tests. Preimages in this task evidence folder. Acceptance: show actual current paired bank/GL amount when verified preparation completes, expose waiting separately, refresh without freezing transient pending state, preserve permissions/source/date/unknown/partial math and read-only SAP. No automatic financial approval or source sync. Existing worker remains managed; no force-kill/queue deletion.

Before changes git/migration status checked;35 existing migrations Ran. No schema/relationship change planned. Rollback only owned contextual deltas against preimages, retain all concurrent work, audit and source history. Maintenance is user authorized, not a new business phase.

## Confirmed cause and delivered behavior

At 14:49:06 UTC the canonical current reader already had 3/4 paired accounts while the financial display prepared at14:45:51 still contained0/4 and pending=true. The existing controller refreshed this pending component only on full page loads. Its early `display_status=1` response reported the parent READY without reading the current bank result. The status Blade only mounted automatic polling for a PREPARING parent. A READY parent with deferred bank evidence therefore stopped automatic recovery.

Three runtime files changed: `ManagementReportController.php`, `dashboard-display-status.blade.php`, and `dashboard-display.js`. The existing authorized bank refresh now executes before the status response as well as before rendering. The status response stays private/no-store, returning only parent status, preparation time, bank pending and a SHA-256 display revision. It contains no amount or account identifier. A ready report with pending bank evidence shows the paired/total count and mounts the existing bounded visible GET poller. Equal pending revision keeps watching; a changed result or completed bank component triggers one authoritative reload. AR/AP and the complete cached report calculation are retained. No financial cache, formula, source/approval policy or evidence checker was changed.

A missing bank component is also read independently while the broader report is cold. This prevents complete bank evidence being hidden behind a legitimate financial report re-preparation. The bank reader still enforces all current granular rights and returns nullable current proof. AR/AP and other report amounts stay unknown until their own read model is ready; the preparation banner and polling remain. A changed bank revision can refresh a PREPARING report once; an equal revision does not cause a reload loop.

The initial local bank workspace jobs also failed repeatedly for account3. A read-only reproduction found `LockTimeoutException` after30seconds; no cache lock was force-released and no failed/queued job was deleted. A separate existing BankWorkspaceProjection daily-only optimization arrived during diagnosis at21:53:56 WIB and was preserved without edits or ownership claims. Its legitimate code fingerprint change required re-preparation. The existing managed worker was stopped cooperatively after active work and relaunched, PID6024→7968, loading the current files while retaining queued work. Historical failures20–24 remain evidence, not successful work.

The canonical current result at14:59:44 UTC is **4/4 complete, −Rp5.000**, status HISTORICAL_COMPLETE. Approved bank balance date is **10 December2026**; requested SAP snapshot cut-off is **12 December2026**. No last-known balance was promoted to verified12December, and no reconciliation/closing approval changed. Earlier3/4 subtotal was incomplete and must not be used as the full company difference.

## Validation and boundaries

New focused tests cover an already READY financial display with a still-pending bank component, preserving the original report and showing current partial pairs; status-only current revision transitions with no financial payload; and revoked source/company rights blocking the GET before any bank read. The first harness run retained fixture SAP calls, asserted cache directive order literally, and expected403 where the existing source middleware intentionally redirects stale grants to source selection. These harness expectations were corrected: reset HTTP recording after fixture setup, inspect directive semantics, and assert the protected redirect/no payload. No application authorization or financial negative was removed.

One additional focused case verifies complete bank evidence while the broader report is PREPARING, with AR and analysis still unknown. Two local test attempts overlapped an independent test process on the dedicated Testing database's singleton audit stream; waiting queries and errors were observed. Only this task's two PHPUnit processes were interrupted by exact evidence-output command filters, allowing transaction rollback and preserving the other process. Those incomplete attempts are not counted as passes. After waiting for the existing process, a broad shared display suite was started, then narrowed to the actual impact: all11 canonical BankDifference cases and the four new controller/display cases. Untouched AR/AP cache cases were not needed for the controller-only repair. The interrupted broader attempt is not counted. No audit lock, database safety guard, finance permission check or required bank negative was changed.

Native ESM regression uses accelerated five-second timers and controlled JSON/network responses. It verifies same-revision pending beyond30reads, changed partial progress, completion, cold→ready with partial bank, bounded120reads and retry, network recovery, source/navigation abort, hidden pause/resume and no JS exceptions. Static actual authorized Blade captures, when recorded, are separate from these controlled lifecycle checks. Neither is business UAT, external Production deployment or multi-user live SAP certification. Final counts and actual full-page result are sealed in the evidence manifest after the related suite finishes.

```mermaid
flowchart LR
  Scope[Current company / source / environment / permission] --> Parent[Existing version-bound financial display]
  Scope --> Bank[Existing current DashboardBankDifference]
  Parent --> Page[Dashboard with current partial or complete Bank KPI]
  Bank --> Page
  Bank --> Revision[Private bank pending + revision metadata]
  Revision --> Poll[Bounded visible GET monitoring]
  Poll --> Page
```

No tables, migrations, schema relationships, ERD or data dictionary changed. Guide: [Bank Difference](../guides/BANK_DIFFERENCE_DASHBOARD.md). The dashboard still requires current source evidence and an available worker; missing bank/GL evidence remains unknown. The historical label and exact statement drill remain essential when a newer cut-off is selected. Canonical UAT records are untouched. Rollback only this task's contextual hunks and retain all independent work, financial/source/audit history and queue records.

## Final verified delivery

**15 focused tests / 142 assertions PASS**, covering all11 canonical BankDifference cases and four new controller/display cases. **20 native Chrome checks PASS**, including actual desktop/mobile bank card and explicit historical date, no horizontal page overflow, cold-parent bank completion, revision-based refresh, network/retry, navigation/source abort and visibility behavior. No failed/skipped financial negative is counted as pass. PHP syntax checks and actual Blade renders pass.

The actual authorized SMA source2 Production page and private status response are now READY. Bank Difference **−Rp5.000**, **4/4**, bank date2026-12-10, SAP boundary2026-12-12. Actual controller+Blade4.670seconds; private status GET4.373seconds. No non-audit/non-queue SQL write was issued by the actual page inspection and no SAP HTTP request was made. The worker and managed supervisor remain enabled; subsequent unrelated bank display work may continue in the shared queue and is not claimed completed by this repair.

Evidence: [manifest](../evidence/bank-difference-ready/2026-12-13/delivery-manifest.json), `tests-bank-final.xml`, `browser-checks.json`, `before.json`, final `controller.json` and actual HTML, [desktop](../evidence/bank-difference-ready/2026-12-13/actual-1440.png), [mobile](../evidence/bank-difference-ready/2026-12-13/actual-390.png), sanitized failure/reload evidence, four owned code preimages and checked reverse `owned.patch`. Shared DashboardDisplayProjection was explicitly checked unchanged by this task. The interrupted broader/overlapping runs are retained in tool provenance and are not the final acceptance run.

Signed engineering completion audit **202fff50-38f1-4ffa-aa99-e6813a51a9a3**, authenticated, binds manifest SHA-256 **ae36739053bc0be5cc06877aa8f32b11a7bb65f3fb453d5228fd0ffd72907f72**. User maintenance authorization covers this concrete delivered fix; no new phase or additional implementation approval is pending. Use Ctrl+F5 once and reopen Dashboard Keuangan. Full same-date12December bank proof, financial reconciliation approval and closing remain separate business requirements.
