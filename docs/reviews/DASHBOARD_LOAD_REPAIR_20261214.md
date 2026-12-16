# Dashboard 1 load repair and Dashboard 2 diagnosis

14 December2026, local maintenance under the latest explicit user request. Scope, ownership, acceptance and rollback were recorded before runtime edits in [SCOPE](../evidence/dashboard-load-investigation/2026-12-14/SCOPE.md). No new phase, SAP business write, source/grant/approval change, schema or migration.38 applied migrations retained. Preserve independent statement parsing, statement-account UI, Bank worker controls, AR/AP and security work.

## Outcome and impact

Dashboard 1 default Monitoring Rekonsiliasi and its Kas & Laporan Keuangan tab share dashboard display-version readers. Version computation previously rescanned all historical SAP snapshot row identities and encoded large encrypted history payloads into JSON on every GET, even when a verified display already existed. Financial sample640queries/9.034sSQL/12.923scontroller+render; six SAP row fingerprint queries alone2.612sSQL. This is distinct from the earlier stopped Maybank matching worker incident: all managed workers were active during this investigation.

DashboardDisplayVersion now uses the existing parent-source append-only SAP read generation when its four required migrations are installed. Original canonical workers still authenticate the complete evidence. Logical UPDATE/DELETE SQL guards and INSERT/storage-transition generation triggers are retained. New malformed child namespaces invalidate their owning parent source. Older migration contracts fall back to the complete fingerprint.

Every mutable row column still contributes. Full stored payload bytes are SHA256-hashed before JSON framing to avoid expanding large temporary JSON values. Completed AR/AP payloads use immutable run identity, content_hash and all other run fields under the installed completed-run guard; queued/running/failed payload bytes remain bound. Audit selection binds EVERY immutable event id/sequence/event_hash, not max/count. Original audit authentication, permissions, source/environment/company/cutoff isolation, file/archive hashes and source-code binding are retained.

Runtime MySQL CRUD credentials intentionally cannot enumerate TRIGGERS. Installed migration contracts follow existing DocumentWorkspaceDisplay conventions, rather than granting runtime DDL. Separate read-only loopback setup inspection confirms expected actual local trigger names; isolated integration tests exercise rejection and generation behavior. Administrative removal/alteration of schema guards remains outside the supported installed contract and requires deployment repair. No runtime exact-trigger-enumeration claim.

## Measurements

Actor4, FAROS Production/all permitted companies, identical local controller/render instrumentation, no SAP HTTP. These are small engineering samples, not browser TTFB, P95, load certification, or Production-server deployment results. Isolated tests/normal workers shared the local MySQL host during measurement.

| Dashboard path | Before | After | Interpretation |
| --- | --- | --- | --- |
| Default Monitoring, repeated warm GET |3.432s|1.897s,1.883s,1.630s|Median after1.883s, approximately45% below warm before |
| Default Monitoring, first sample |8.260s|See warm samples|First render included4.150s view rendering; do not attribute the entire cold/warm difference to code |
| Kas & Laporan Keuangan, PREPARING |12.923s|4.289s|Approximately67% lower, same global scope; original9.034sSQL became2.740s |
| Kas & Laporan Keuangan, prepared READY |No matching READY baseline|5.360s|Contains completed report; no invented before comparison |

Evidence: before-monitoring-all.json, repeat-before-monitoring-all.json, before-d1-all.json, final-1-monitoring-all.json, final-2-monitoring-all.json, render-final-monitoring-all.json, installed-contract-after-d1-all.json and final-2-d1-all.json in the owned evidence directory. Initial intermediate optimizations and slower samples are retained; do not treat them as final passes.

## Dashboard 2 diagnosis only

At21.29WIB, actual controller returnedHTTP200, display.status PREPARING, model_available false, cut-off10December, four authorized companies. The page had no prepared monetary model, so N/A did not prove missing/zero bank data. GET spent9.881s,7.450sSQL deciding the display version. The original helper pending-marker detector did not recognize .d2-pending; its old Boolean is not status evidence. The detector was corrected; controller display/model are authoritative.

Signed audit shows repeated reports.dashboard_display_superseded after fresh source publication/analysis and ongoing maintenance changes, including Bank consolidation at21.18,21.19 and21.20. The current display key binds snapshot/run/workflow/file/code state, and all Services/Models/Support file changes invalidate it conservatively. Queued preparation whose requested dependency version differs is intentionally refused. Normal serialized dashboard jobs and subsequently queued GL projections add preparation time. No stopped-worker finding or current dashboard failed-job incident was established; historical failed jobs are not treated as current failures.

A comparison once showed different web/worker keys while preparation was changing. Follow-up controlled reads showed equal keys; a further observation at21.52 differed again, while repeated controlled reads at21.53-21.56 agreed. The original21.43 part-comparison file was overwritten by its later enriched21.52 capture; the original equal-key observation remains in recorded tool output and is independently reproduced by d2-first-read-scope.json, d2-outer-scope.json, d2-original-outer-scope.json and d2-repeated-scope.json. Therefore a permanent web/worker namespace defect is NOT established. Exact changing field for the intermittent version mismatch has not been isolated; no unsupported specific-field cause is claimed. The initial suspicion was corrected in user commentary. No financial/cutoff/source rules, Dashboard2 controller/view/poller or approval logic were changed for this analysis.

The original worker published portfolio21.42.09 and Bank consolidation21.42.18WIB, signed event sequence28210 for actor4. At21.44/21.45, the actual page had monetary values:13IDR accounts across4authorized companies, with verified bank-statement balances13/13 on10December.4VALID and9REVIEW; GL known9/13, MAP4pending. MAP4accounts, PMI5, SMA4, PTI0active accounts. Total bank-statement balance -8,636,272,205.5700; this is a source-derived subtotal with negative MAP PANIN, not a new accounting judgment or fully reconciled/approved cash position. Existing [MAP source explanation](MAP_BANK_BALANCE_EXPLANATION_20261214.md) applies.

Important later check: at21.49.59, the same scope returned PREPARING/model null again, followed by a signed SUPERSEDED event at21.50.07. At21.56.44 monetary values returned from the same-scope last verified model. Dashboard2 display stability therefore remains an identified issue, not a completed repair. The bank data exists; intermittent scope/cache availability plus pending GL are the verified reasons for the missing display. Broader dependency invalidation and serialized read preparation amplify the delay; exact mismatch-field isolation remains a limitation. Suggested subsequent repair is to isolate bank-statement balance readiness from GL/matching progress and narrow the display dependency contract with integrity/permission/file negatives retained. This has not been implemented because the requested Dashboard2 scope is analysis.

REFRESHING/model.pending may remain while GL evidence prepares even though bank amounts are displayed. N/A provisional balance with0provisional accounts is expected. Missing GL stays null, not zero. Shared display-key efficiency benefits this reader; no separate Dashboard2 repair is claimed. Render evidence: render-final-d2-all.json and d2-masked.html.

Dashboard1 native AR/AP cards at latest global14December still report source/snapshot/analysis coverage gaps; this is separately visible and was not changed to guessed amounts. Latest per-source coverage differs from monitoring bank period1-10December. This task repaired Dashboard1 latency, not source completeness at a new date.

## Relationships and migration impact

```mermaid
flowchart LR
  GET[Authorized scoped dashboard GET] --> V[Display version]
  M[Installed migration contracts] --> V
  G[Existing parent-source read generations] --> V
  R[Snapshot and run identities / signed event identities] --> V
  F[Mutable bytes / original files / source code] --> V
  V --> C[Encrypted same-version display cache]
  C --> W[Original read worker on miss]
  W --> P[Full canonical proof verification]
  P --> C
```

No table/column/FK relationship changed. Existing evidence_read_generations(id,sap_data_source_id,module) is append-only; SAP insert/storage transition selects source from authoritative sap_snapshots parent. Signed audit fields and cache schemas are unchanged. Display digest algorithm changes intentionally invalidate older cache versions once, without cache-wide flushing or historical deletion.

## Validation and delivery

Focused final results and manifest are appended below after completion. Browser evidence uses actual authorized masked Blade, native Chrome at1440/390, scripts removed: no logged-in business UAT, no business POST. Desktop Monitoring and mobile Dashboard2 captures visually inspected. Canonical business UAT is unchanged.

Audit coverage: existing queued/prepared/superseded and reports/bank viewed events remain; original financial proof readers retain their signed audit checks. An engineering completion audit binds the owned delivery manifest. No new financial command or public operation requiring an additional action audit was introduced.

Manual: [Dashboard loading and values](../guides/DASHBOARD_LOADING_AND_VALUES.md). Rollback: revert only owned DashboardDisplayVersion hunks from preimage and remove the owned DashboardVersionGuards class after the reference is removed. Preserve every other dirty change and all data/approvals/audit/jobs. Cache keys self-separate; do not flush global cache, stop healthy workers or restore shared files wholesale. No repeated implementation approval gate for this authorized maintenance; user acceptance of measured behavior remains separate from business UAT.

## Focused final evidence

55 unique tests passed /477 assertions across DashboardVersionEfficiencyTest(6), DashboardDisplayPerformanceTest(22), BankBalanceConsolidationTest(12), DashboardBankMonitoringTest(5), DashboardDocumentPortfolioTest(10). JUnit XML and console output stored in the evidence directory;0final failures/skips. Native Chrome28/28checks passed with4actual masked captures. Initial test helper collided with PHPUnit final run() and was renamed analysisRun() before the valid run; initial fatal log is retained and is not counted as a business-test pass. No negative assertion was bypassed.

Changed runtime files: DashboardDisplayVersion.php and new DashboardVersionGuards.php. Added DashboardVersionEfficiencyTest plus owned diagnostics/browser/manual/review/evidence; four shared documentation files receive append-only handover. No Dashboard2 controller/view/poller, finance engine, permission or schema change. Manifest/preimages/owned.patch identify exact ownership. Current source-code fingerprint remains stable since21.37; do not attribute later21.49/21.52 mismatch solely to ongoing code editing.
