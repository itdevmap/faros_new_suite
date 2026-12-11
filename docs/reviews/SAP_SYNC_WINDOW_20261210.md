# SAP sync period rejection - 10 December 2026

## Scope before coding
User reports generic failed sync message. Actual local source2 Production active/version4 and last successful metadata test15:10UTC (22:10WIB), worker running, zero source2 sync runs. Most recent SAP operation.rejected events at15:14:48/15:15:38UTC both SAP_WINDOW_TOO_LARGE. Existing SapSync rejects end-start >366days before queue/run creation. OperationMessage has no mapping for that code, so fallback obscures the cause. The rejected date values were not retained in sanitized audit; do not invent the chosen dates or start a guessed retry.

Ownership: OperationMessage.php adds precise bounded-window recovery text; canonical SAP Blade adds visible period limit guidance; extend existing SapProductionTest with HTTP rejection/no-publication and boundary tests. Preserve all prior Production/TLS/picker changes. No SAP policy/TLS/permission/approval/window-limit/engine change, no source/config/finance mutation, sync/retry, migration or worker restart. 33existing migrations Ran. Direct impact menu SAP Sync Periode, related rejection message/Riwayat behavior only. No unrelated module sweep.

Acceptance: oversized authorized Production HTTP request shows specific366day message, no run/snapshot/job/SAP request; exact366day difference accepted and367rejected; existing Production source/global/TLS tests remain. Limit guidance rendered on page; no secrets in flash. Existing source-context authorization and audit operation.rejected retained. Relations unchanged: authorized period POST -> SapSync validation -> sanitized rejection audit -> OperationMessage -> SAP page; rejected request creates no run/snapshot. No table/ERD/data dictionary change.

Rollback: revert owned mapping/hint/test hunks from preimages only, never whole SAP Blade over previous changes. Existing366day guard remains throughout. Documentation/status tracked in handover; canonical business UAT unchanged.

## Results
OperationMessage now explains SAP_WINDOW_TOO_LARGE: maximum366day difference, split by month/year, request not queued. SAP form displays the same limit before Object Scope. Existing guard and sync data behavior unchanged. No speculative actual retry performed; the rejected original dates are unknown.

13 focused Production tests/215assertions PASS, including two new HTTP/boundary cases and11existing Production/TLS/source/permissions/snapshot regressions. Oversized HTTP preserves source revision and creates no job/run/snapshot or sync HTTP; exact366day difference queues,367rejects. Initial test count comparison incorrectly mixed unscoped pre-request and scoped post-request Eloquent counts; corrected to raw table counts without changing runtime/security behavior. Initial failure retained.

24Chrome checks PASS,0JS exceptions, desktop1672x941/mobile390x844 screenshots visually inspected. Reused scripts/sap-production-browser.py with evidence-output replacement and one visible366day guidance assertion (browser-reuse.json). Guarded QA Testing DB/synthetic namespace only, QA retired and own server/browser stopped. Real source2 remains active/version4/last_test15:10UTC, zero Production runs/snapshots, worker running. Two actual window rejection audit events authenticate. No actual SAP request, source mutation, sync or financial write in this fix. Canonical UAT unchanged; no business/live sync pass claim.

PHP lint2files and git diff whitespace PASS. No migration/schema change (33existing Ran), no worker restart/public deployment/phase advance. Evidence/preimages/hashes: ../evidence/sap-sync-window/2026-12-10/verification.json. Manual: Ctrl+F5, apply Production globally, choose smaller interval (e.g. one calendar month or year), then Sync; a multi-year period must be submitted in smaller steps. This does not confirm that a chosen period contains transactions. No duplicate overlapping retries while a run is pending.

