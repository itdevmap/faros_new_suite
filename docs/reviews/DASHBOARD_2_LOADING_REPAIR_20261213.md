# Dashboard 2 loading repair ? 13 December 2026

User reports empty global Production bank consolidation at 12 December cut-off. Scope: Dashboard 2 preparation, existing reconciliation worker, current source/permission/evidence cache and visible refresh; directly related original dashboard and bank overview. Preserve Report Center and other concurrent changes.

Ownership: narrow deltas in DashboardDisplayProjection, WarmDashboardDisplay, BankConsolidationController, BankBalanceConsolidation, bank-consolidation.js/view only when diagnosis requires; focused tests and this task documentation/helpers. Preimages retained in docs/evidence/dashboard-2-loading/2026-12-13/preimages.

Acceptance: actual authorized global 3-company Production scope becomes readable with company/account rows; exact cut-off missing bank proof remains provisional/unknown; bank and GL preparation failures are visible, no fake zero or automatic approval; refresh remains active across permitted preparation and safe on navigation/source changes. Focused security/source/cut-off/cache/worker tests and native browser refresh checks; retained local actual evidence separately from Testing fixtures.

Rollback: restore only this task contextual hunks against preimages, retaining financial/source/audit/queue history and other changes. No schema or relationship change planned. Migration status read before changes; all existing migrations Ran. Maintenance authorization does not open a new business phase.

## Delivered result and cause

Dashboard 2 originally stopped automatic reads after 30 five-second intervals, while the existing worker permits up to 480 seconds per preparation job, in addition to queue wait. This leaves a cold page unchanged after monitoring has stopped. The actual requested global Production cut-off 2026-12-12 was already READY during diagnosis: the worker had published at 13:23:34 UTC. No failed bank_consolidation job was found; historical financial/portfolio failures were retained and not retried or deleted. The screenshot's empty financial display must not be interpreted as zero bank accounts or zero balances.

The owned runtime changes are only `BankConsolidationController.php`, `bank-consolidation.js`, and `bank-consolidation.blade.php`. The controller reuses the already authorized account boundary for a small SQL count grouped by company and currency. Cold pages show scoped companies and active accounts while leaving financial values unknown, disabling unavailable account detail and export. Browser monitoring now allows 120 visible GET attempts, provides a retry button for request/limit failures, reloads the authoritative READY/FAILED/WORKER_REQUIRED state, and stops stale reads on source changes/navigation. Worker, cache, evidence validation, approval and monetary calculations remain as before. No schema, ERD or data dictionary change.

## Evidence

- 29 unique focused PHP tests / 219 assertions PASS. Latest cold-page test supersedes its earlier run: 17 assertions, including actual rendered account count, unknown balances, unavailable export and no heavy financial build. The suite also covers exact-date GL/bank pairing, provisional history, shared COA, currency/environment/source isolation, denied service/routes, async worker behavior and refreshed status without financial payload.
- 23 native Chrome checks PASS. Actual authorized controller/Blade output shows 3 company rows, 9 accounts, correct provisional value, unknown verified value and desktop/mobile layout. Native ESM tests use accelerated five-second timers and controlled JSON/network responses to prove polling past 30 reads, READY after 40 reads, bounded 120 reads, retry after exhaustion/network failure, FAILED/WORKER_REQUIRED handling, source/navigation abort, hidden-tab pause/resume and no JavaScript exceptions. These controlled lifecycle checks and static authorized Blade inspection are not logged-in business UAT or multi-user live SAP certification.
- The first native harness injected the full layout twice into a login document, redeclaring the classic `faros.js` globals. The failure is retained in `browser-checks-initial.json` / `browser-checks-injection-failure.json`. The corrected harness strips bootstrap scripts for static DOM inspection and explicitly mounts the owned ESM. No application workaround or financial negative was disabled.
- Actual local requested scope is READY, HTTP 200, company account counts 5/0/4. Latest controller + Blade render: 5.339 seconds; a preceding render took 3.849 seconds. SQL write inspection during the actual controller read found no non-audit writes; SAP HTTP is prohibited in the helper. Worker and supervisor are running, queue empty at the final health check. All 35 migrations remain Ran.
- At 12 December cut-off, all 9 balances are provisional, totaling **Rp1.150.973.606,25**. Verified bank and GL/difference remain N/A because same-date proof is not available. No approval was changed or older balance promoted. Compare the [actual desktop screenshot](../evidence/dashboard-2-loading/2026-12-13/actual-1440.png) and [mobile screenshot](../evidence/dashboard-2-loading/2026-12-13/actual-390.png).

Full evidence: [delivery manifest](../evidence/dashboard-2-loading/2026-12-13/delivery-manifest.json), PHPUnit `tests.xml` / `tests-cold-final.xml`, `browser-checks.json`, sanitized `state-read.json` / `state-render.json`, actual HTML, preimages and reverse-checked `owned.patch`. Scope stayed on Dashboard 2 and its direct dashboard/bank display dependencies; no unrelated full application sweep or canonical UAT update.

```mermaid
flowchart LR
  Scope[Current authorized company / source / environment] --> Metadata[Scoped account counts]
  Scope --> Worker[Existing reconciliation worker]
  Proof[Existing signed bank / SAP evidence] --> Worker
  Worker --> Display[Existing encrypted version-bound display]
  Metadata --> Page[Dashboard 2]
  Display --> Page
  Page --> Poll[Bounded visible GET refresh / explicit retry]
  Poll --> Display
```

Rollback only the four file hunks (three runtime files plus `BankBalanceConsolidationTest.php`) against this task's preimages; retain all independent Dashboard 2 and Report Center work, audit/source/finance/queue history. No external deployment or business phase was opened. The remaining limit is worker availability and proof completeness: long queued work can exceed the ten-minute monitoring window and needs an explicit retry; missing exact-cut-off evidence remains unknown. Manual guide: [Dashboard 2](../guides/DASHBOARD_2_KONSOLIDASI_SALDO_BANK.md). Use Ctrl+F5 once to load the updated script, then reopen Dashboard 2.

Signed engineering completion: audit `1f62f582-20b4-4147-9d5e-a399d30494c1`, authenticated, manifest SHA-256 `74524bbb5a15a512afe848ae0fd95c646b3d9e9f3bf10f13c412ec6e07e1f961`. Review is available against the concrete result; no new implementation approval is required for this authorized maintenance.
