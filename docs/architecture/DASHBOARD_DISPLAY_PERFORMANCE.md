# Dashboard display preparation

This maintenance repair uses existing management, cash, AR/AP and bank evidence engines. It changes no financial calculation, approval workflow or schema. The separately authorized source filter is preserved through the Dashboard's base management calculation. Saved management captures retain their separate entry point.

```mermaid
flowchart LR
  A[Actor and selected company/source/environment/cutoff] --> B[Fresh authorization and dependency digests]
  B --> C{Encrypted display matches exact version?}
  C -->|Ready| D[Dashboard with preparation time]
  C -->|Missing| E[Unknown values and preparation status]
  E --> F[Unique display job on existing reconciliation queue]
  F --> G[Existing canonical management/cash or AR/AP verifier]
  G --> H[Encrypted scoped display and signed preparation audit]
  H --> C
  E --> I[Bounded visible-page GET polling]
  I --> B
```

`DashboardDisplayVersion` binds the runtime/database, normalized parameters, actor and current company rights, relevant source/run/publication records, signed analysis payload/manifest, current selected analysis identity index, relevant workflow/peer evidence, private source/opening files, configuration and implementation hashes. New pending analysis, changed source version, changed signed payload, added result row or changed workflow evidence cannot use the previous version's display. Monetary calculations and finance POST services never consume this cache.

Native portfolios consume the existing signed analysis and its authenticated result index. Before a display is prepared, the original AR/AP verifier checks the whole run/manifest and every INDEX hash. Existing MySQL triggers unconditionally reject UPDATE/DELETE of these result rows. Every row identity (id, run id, family, source key) is then scanned in deterministic order using the existing `ar_doc_identity` / `ap_doc_identity` covering index on subsequent display reads. The whole encrypted run payload binds the complete original manifest; this is not a row-count/max-id shortcut. Added rows force the canonical verifier to run again and fail closed when absent from the manifest. Delivery verifies these SQL guards on both local and Testing using a read-only setup connection; runtime receives no new database privilege.

The financial overview additionally consumes raw SAP evidence, so its version includes full ordered snapshot row identity/version/namespace digests through the existing `BankDisplayReadScope`. Current source/publication, original/current source and related workflow dependencies remain bound. Private statement files use the canonical `statements` disk; GL opening proof files and state use the existing local evidence store. Financial overview history/export abilities are loaded fresh by the controller. Bank progress is read through the original short-lived monitoring service on each ready financial request, preserving its verification lifetime. Pending Bank Difference is refreshed through its original scoped reader.

Ready displays are encrypted/authenticated with Laravel Crypt, limited to 8 MiB plaintext and 900 seconds, checked for matching scope/time/type on every read. Preparation failures use a 60-second encrypted failure marker and show unavailable values. Corrupt/expired displays are rejected. The worker re-authorizes the actor; its unique key binds the complete version. It uses the existing reconciliation worker/queue, one attempt, 480-second job budget and existing owner/activity lease. Preparation appends `reports.dashboard_display_prepared`; original signed read audits remain. No matching, synchronization, settlement, approval or SAP business mutation is initiated by the new display job.

Malformed child namespaces are included through the authoritative bank account/snapshot parent; they cannot hide from the version merely by claiming another company. Relevant proof identities are also joined independently of the audit row's claimed company. A DISTINCT derived identity set is materialized once for this join; a dependent IN/UNION per audit row is avoided. Tables without an id are fingerprinted in full-row-digest order. Completed GL proofs and their archive bytes are bound, while unpublished collector checkpoints and progress counters cannot create a new display job on every polling tick. Conservative invalidation of other financial evidence in related companies is permitted; financial amounts remain calculated under the explicitly authorized scope.

The expensive native manifest verification runs before the first component-view audit takes the shared audit-stream lock. This preserves the signed audit trail while shortening the lock held by the financial display builder. Page view audits continue on every Dashboard GET; canonical component audits are produced during preparation.

Cold GETs do not run the heavy builder or wait on its lock. Database-queue unavailability is explicit; sync queue configuration does not trigger a synchronous fallback. `FAROS_DASHBOARD_ASYNC_DISPLAY` defaults on for local, and is opt-in in other environments. Disabling it restores the original direct Dashboard reader. Worker preparation remains canonical computation; the repair removes this work from page navigation and reuses authenticated display results.

Bank Difference now requests paired balances only. An account without an approved same-date bank closing contributes no pair and cannot queue unused GL preparation from this KPI. Regular Bank workspace overview keeps its original full-account behavior through the default optional argument.

The existing display poller limits retries to 30 GETs with 5-second delay and 15-second timeout, pauses hidden pages, and aborts on navigation/source revision changes or detached content. The operations module mounts it after partial navigation. No financial POST is replayed. Missing balances remain null and are labelled unavailable; a prepared display is not approval, closing certification or live SAP refresh.

There is no table, relationship, migration or data-dictionary change. The diagram describes read dependencies only. Existing SQL guards, grants, immutable business history and canonical UAT records remain authoritative. Timing evidence is retained local data and technical Testing fixtures, not external Production deployment or business UAT certification.

## Deferred Bank Difference within a ready financial display

The signed/version-bound report may be READY while BankBalanceOverview has deferred a GL daily projection. A READY parent is not proof that the Bank Difference component is complete. ManagementReportController refreshes a missing or originally pending bank component using the current authorized DashboardBankDifference reader, on both full page and `display_status=1` GET. A complete bank component may therefore be shown even while the broader report is still PREPARING; AR/AP and other unavailable report values remain unknown. The full report calculation, AR/AP evidence and financial cache remain as before. The earlier full-page-only refresh is now shared with status reads.

The private no-store status response includes `bank_pending` and `bank_revision` (hash of the current component, not an authorization token). A ready page with pending bank evidence shows its own progress notice and mounts the existing bounded visible-page GET poller. Equal bank revision plus pending keeps polling; a changed revision or completed bank result reloads the authoritative page once. A changed bank revision may also refresh a PREPARING report, so completed bank proof does not wait behind the whole report. This allows known pairs to appear as partial while remaining accounts prepare, with source/navigation/visibility cancellation retained. No amount, account identifier or financial payload is returned by the status endpoint. Current source and permissions are checked before the status response.

Relationships are unchanged: current scope → existing report display + current bank evidence → bank component → private status revision → page refresh. No schema, approval, SAP write, monetary formula or evidence-validation change. See [repair evidence](../reviews/BANK_DIFFERENCE_READY_20261213.md).


## Availability maintenance ? 13 December 2026

Authorized Dashboard maintenance; no schema or relation change. Diagram: current ACL/source/publication ? original signed native AR/AP index ? encrypted component display; in parallel original ManagementReports ? full display, and approved bank statement + signed GL opening ? Bank Difference. Partial component display has analysis=null and cannot enable report export or approval.

Fresh display remains 900 seconds. Separate last-verified financial/daily/lines values may remain for 86400 seconds under the exact current dependency digest and fresh authorization; timestamp and refreshing status are explicit. Synchronous evidence consumers never use retained display. Failed rebuilds cannot overwrite the separate last-verified copy. A portfolio-scoped component cache prevents an unrelated bank workflow update or cash-report failure from hiding independently authenticated native amounts. This component cache is fresh for900seconds and retains last-verified display up to24hours with its original timestamp and binds native publication, index, source, code and ACL; never substitutes for a financial report.

Managed queues: financial worker retains bank_matching,reconciliation_batches; DisplayRuntime owns reconciliation_display for full candidate views and requested native AR/AP analysis; DashboardRuntime owns reconciliation_dashboard for financial/daily display. Distinct locks/heartbeats, original supervisor, fixed CLI flags and bounded 512MiB heap. Read workers recycle after each job. Only default projected retention ceiling in the managed CLI reader is 64MiB; explicit configured ceilings and every original per-row/heap/integrity guard remain. Web memory and SAP/business workers unchanged.

Missing native indexes and authenticated historical indexes with changed engine code get one deterministic request per source/snapshot/cutoff/currency/code (and bounded capacity revision). Corrupt evidence is not retried away. Queued runs without an actual delivery get at most two audited requeues with age and duplicate barriers. Cached pending responses ensure the managed worker is running. Native delivery retries preserve typed failure reasons. Queued?running bookkeeping does not invalidate a published display; run identity, terminal changes, signed completion and immutable results do.

Polling follows bank and native-document revision hashes independently, with current source/visibility/navigation guards. Only hashes/status/time appear in the private no-store status response; financial values stay in authorized page output. Known partial values remain visible; missing forecasts, absent GL or failed native analysis remain unknown with explicit reasons. See docs/reviews/BANK_AVAILABILITY_20261213.md and focused evidence directory.


Native component-view audits commit before full report preparation begins, in a separate short transaction. The full report transaction never inherits that early global audit lock. Cold financial reads may queue a components-only WarmDashboardDisplay on reconciliation_display; it prepares signed native AR/AP presentation only and cannot execute the full cash report. This independent component job keeps known amounts available while reconciliation_dashboard builds the complete report. The components/native portfolio calendar anchor is the selected cut-off, rather than the browser's current date; a midnight boundary cannot discard an otherwise current native result within its freshness/retention limits. Full report day/SLA versioning remains unchanged. Short component publication and heavy cash build remain independently version-bound and authorized.


Final expiry check: native component values also retain encrypted last-verified display for24hours after900second freshness, under the same current source/publication/index/code/ACL/cut-off digest. Stale component reads return REFRESHING with the original timestamp and queue an original native recheck, with a60second dispatch barrier. Age>24hours, changed source/index or invalid ciphertext still refuses reuse. This covers the real15minute native-cache expiry observed during the long inspection; it must not drop independently verified AR/AP while the complete report rebuilds. Focused age901/86401 and midnight checks pass.
