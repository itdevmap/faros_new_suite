# Report Center display preparation

`GET /reports` with `v2.report_async_display` validates through ReportCenter.parameters and ManagementReports.scopedParameters (the same validation used by canonical calculations), then reads ReportDisplayProjection. There is no financial calculation on a cold async GET. Saved-report GETs use ReportCenter.open directly.

```mermaid
flowchart LR
  GET[Report filters and pagination] --> ACL[Current ReportRegistry rights]
  ACL --> V[Fresh DashboardDisplayVersion financial digest]
  V --> C[Actor and normalized scope bound encrypted display]
  C -->|cold| Q[Unique WarmReportDisplay on reconciliation_batches]
  Q --> ACL2[Revalidate current rights and input]
  ACL2 --> CALC[Canonical ReportCenter.calculate]
  CALC --> SRC[Signed SAP and statement evidence / finance workflows]
  CALC --> PEER[Authorize every related member]
  PEER --> C
  C -->|ready| PAGE[Ten rows plus whole scope verified totals]
  POST[Explicit capture POST] --> CANON[Fresh canonical calculation and signed capture]
  CANON --> MR[(Existing management_reports)]
  MR --> OPEN[Open signed snapshot and current export rights]
```

No tables, relationships or data dictionary fields change. The existing file cache and jobs queue are disposable display infrastructure; a cached display is never approval, reconciliation state, SAP evidence or a saved management report.

Version binding includes runtime database identity, actor, kind, normalized financial parameters, current report-authorized companies, Jakarta day, configuration, local SAP currencies and the existing complete financial dependency reader. That reader authenticates version identity against complete immutable source-row identities and signed manifests/publications, relevant parent/child finance state, related peer state, policy versions, completed private proofs and original uploads, and implementation file hashes. Reuse is deliberately conservative across financial modules. Current view rights are checked before every read and for all cached related members; capture/export rights are evaluated independently.

The worker invokes the unmodified report calculation engines, authenticates the actual selected source evidence and checks all related members before publishing. READY displays are encrypted, at most 8 MiB JSON and valid for 900 seconds; failures retain no partial data and expire after 60 seconds. Invalid encryption, scope, schema, clock or excessive size forces preparation. The 480 second lock/job/cooperative lease budget and existing unique job lock prevent repeated simultaneous preparation for one scope. Database queue retry_after must remain greater than the existing 600 second worker limit. A synchronous queue yields WORKER_REQUIRED; it cannot run the heavy calculation in the web request.

The view shows unknown values until complete, a preparation or failure explanation, and a verified preparation timestamp. Capture is available only after a result is ready. The browser uses the shared visible-page poller: GET only, every five seconds, maximum 120 attempts, each HTTP request limited to 15 seconds; hidden pages pause, source revision/navigation changes cancel, errors show a retry. These reads cannot replay capture/export/approval POSTs. Filters, history and pagination retain the existing routes and bounded complete-result math.

The local default enables async displays; other environments require FAROS_REPORT_ASYNC_DISPLAY=true with the existing managed reconciliation worker. An unavailable worker can leave a queued scope pending; System provides worker control. Cold financial verification is still real work and may take minutes for large PMI snapshots. This change removes it from page loading; it does not declare pending evidence verified or raise decoder, export, record or financial limits.

Regression evidence and limitations: docs/reviews/REPORT_LOADING_REPAIR_20261213.md. Rollback only owned hunks captured in evidence; never restore dirty files wholesale or roll back financial/audit history.
