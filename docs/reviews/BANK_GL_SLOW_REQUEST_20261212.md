# Bank-to-GL slow request investigation — 12 December 2026

Scope before coding: inspect the exact user URL (Production/account3/snapshot3841020c-a775-4abe-8b85-5a780a12f9fe/cutoff2026-12-12), local database responsiveness, display preparation worker and directly related Bank summary/company balance overview. Existing phase remains active; no phase gate is crossed.

Ownership: this report, new `scripts/bank-gl-slow-request.php`, and a new evidence directory `docs/evidence/bank-gl-slow-request/2026-12-12/`. Runtime changes will be scoped here with fresh preimages only if measurements justify them. All pre-existing dirty files belong to prior/concurrent work and must be preserved.

Acceptance: identify measured contributors rather than infer from old reports; distinguish database blocking, background preparation and application work; preserve permissions, source isolation, signature verification, finance and SAP read-only restrictions. Test only directly affected paths and relevant negatives if a fix is needed. Never print provider payload, credentials, tokens or customer details.

Rollback: remove only newly owned diagnostic files/document hunks; any future runtime fix uses contextual owned hunks after checking the latest shared source. No global cache/queue reset, forced worker kill, financial mutation, approval, SAP synchronization or business posting. No schema change is planned; database relationship/data dictionary remain unchanged.

## Finding

The exact requested Bank-to-GL controller and Blade render took **29.040 seconds** on the retained local Production-labelled dataset: controller24.537s,407SQL statements,14.373s reported SQL time,42MiB PHP peak. Analysis and company overview were ready; pending=false,error=false,zero raw source payload queries. Profiling invokes the existing controller with authorized actor4 and the exact account/snapshot/cutoff; it is not authenticated browser timing and excludes HTTP middleware/network/session wait. Diagnostic backtrace collection adds overhead. This is one measured sample, not a P95 or SLA.

The main repeated cost is `BankWorkspaceProjection.read`: every call streams **all34268metadata rows** of the same snapshot, in ID order, and recomputes their identity/namespace/version digest even when display cache is ready. The request invokes this scan **seven times**:

| Consumer | Scans | SQL time for metadata scans |
|---|---:|---:|
| Detailed GL lines |1|2.352s|
| Detail comparison daily movements |1|2.154s|
| Company balance overview, four accounts |4|7.729s|
| Header summary comparison |1|1.325s|
| Total |7|13.559s|

That is239876metadata-row visits per ready request. PDO result fetching, JSON serialization/hash work, proof/archive authentication and view rendering contribute additional wall time; SQL timing alone does not account for29seconds. No per-function CPU/archive timing was taken, so the remainder is not attributed to one exact function.

MySQL EXPLAIN confirms the metadata query uses `sap_rows_snapshot_object_key` then `Using filesort`. A focused read-only comparison measured original2.370s, forced existing index with unchanged order2.446s, and forced index with object/ID order2.226s. All scanned34268rows and produced the same digest on this particular snapshot. Changing an index hint alone does not address seven repeated scans; no index hint, row order or cache identity was changed. Generic equality of the two orderings is not assumed.

Managed reconciliation worker3384 was healthy and idle at three observations, queue empty, failed job count2retained. Process lists showed no sustained blocking query in these samples. A metadata query was observed executing while this diagnostic profile ran. Thus worker absence/queue backlog was not the explanation at observation time; transient prior contention remains possible. No jobs were stopped/deleted/replayed.

Application log contains earlier same-day max-execution failures at30and60seconds, including UTC15:34:36,15:36:12and15:38:21. Those fatal entries have actor4 but no request URL, so they cannot be conclusively attributed to the supplied URL. Existing single PHP development web process can also delay subsequent browser requests while a slow page occupies it; no concurrent HTTP queue benchmark was performed.

## Impact, safe next implementation and user guide

Changed menu: none; this request delivers investigation only. Investigated menu: Bank > Bank-to-GL. Direct dependencies: header summary, same-source company balance overview and shared display projection used by Matching. Runtime finance/scoring/permissions/source rules remain outside this diagnostic patch. No schema or migration change; all34existing migrations are Ran. No business UAT checklist update or full application sweep.

Relationship remains: authorized account/source + immutable snapshot rows -> authenticated display projection -> Bank-to-GL detail/company overview/header. Existing signed statement/final-allocation/opening proof remains the financial basis. No new table/column/dictionary field or visual change; screenshots are not applicable to this diagnostic-only delivery.

The implementation target is to share the immutable-row fingerprint across the same consistent read transaction for the whole display request, retaining fresh authorization/source/publication/final-allocation checks and every row's identity/version/namespace hash. Any reuse must end with that transaction/request and must detect changed row membership on the next read. A long-lived trust cache or simply skipping verification is not an acceptable fix. Focused future regression coverage must include added foreign-scope rows, source/version changes, revoked access, invalid signatures, cutoff and exact analysis equality, plus Matching/shared summary behavior.

User action: the current page can be slow even when preparation has completed. Re-uploading statements, re-syncing SAP or approving documents does not resolve the measured repeated display scan. Opening the same URL again is a read; avoid repeated rapid refresh while the previous request is running. Financial approval and SAP posting are not involved in this finding.

## Evidence and checks

Evidence: `docs/evidence/bank-gl-slow-request/2026-12-12/` contains three timestamped worker/database observations, exact profile, query plans/index metadata and isolated scan comparisons. No rendered finance HTML, credentials, tokens, raw SQL bindings or customer/provider payload were retained. Actual hashes identify analysis/overview contents without exposing them. `Http.preventStrayRequests/assertNothingSent` completed on diagnostic state/profile paths; plan/scan paths issue database SELECT/EXPLAIN/SHOW only. Controller read generated its ordinary signed `bank.workspace_viewed` audit; diagnostics do not request a sync or financial state change. No before/after finance preservation fingerprint was captured, so no global unchanged-data claim is made.

Verification: PHP lint passes for the new helper; migration status captured; state/profile/plan/scan completed with exit0. No PHPUnit or browser pass is claimed because no application behavior changed. Earlier migration command took substantial time before returning; sampled subsequent database connections/state queries were responsive. Existing unrelated historical log errors, dirty working tree and other agents' files were preserved.

Changed files: this review, new helper, evidence files and appended handover entry. Rollback needs only removal of these owned additions/hunk; retain normal read audits. Current phase stays unchanged; no phase/deployment approval is requested by an investigation.
