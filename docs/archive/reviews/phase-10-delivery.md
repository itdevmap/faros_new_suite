> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase10 — Reports & Management local delivery

Authorization: user accepts Phase09 and says “ok lanjutkan ke tahap selanjutnya”, authorizing defined Phase10. [Scope/ownership/acceptance/rollback before coding](phase-10-plan.md). Only10 active;11/12 and deployment excluded. Existing Laravel13/PHP8.5/MySQL8.4/Blade/local CSS/JS retained. No SAP business writes/network calls, authentication rebuild, reconciliation engine changes or local financial fixture seeds. Accepted local previews preserved.

## Before and after

Before: operational reports.view catalog existed, but Dashboard was synthetic preview/local or empty Production shell; module-specific evidence workspaces did not provide a saved management report across Bank/AR/AP. After: existing /dashboard?mode=operational provides eight related tabs, scope filters, four evidenced KPI cards, nullable multi-company consolidation, Bank movement/cutoff/GL/coverage, latest whole-control AR/AP reviews, exceptions, signed workflow SLA timestamps, scoped closing readiness, immutable captured report history and private CSV. Existing workspaces are drilldown destinations. Local default preview remains accepted; Production requires scoped operational rights and never loads financial fixtures.

| Area | Delivered behavior |
|---|---|
|Bank report|Authentic cutoff plus full period coverage/canonical fully matched transactions; known subset distinct from final movement, overlap dedupe, empty complete period0|
|AR/AP report|Latest signed whole-control review per active source/module/control/currency/exact cutoff; BP-specific/repeated versions not added; current source hash/version/namespace, stale or unknown incomplete|
|Multi-company|Explicit permitted selection, same currency, group totals null if any member unknown, known subset separately shown;13-company missing-evidence negative tested|
|Exceptions/readiness|Missing source/master/control/history, stale reviews, unmatched or open workflow prevent READY_IN_SELECTED_SCOPE; selected accounts/controls only, never statutory/global close approval|
|SLA|Authenticated workflow timestamps, elapsed creation→approval/capture, selectable hours threshold; old unresolved workflows carry into current readiness, no invented contractual SLA|
|Capture/export|One immutable encrypted report plus signed hash, exact parameters/provenance/captured_at/MGMT10.1, request idempotence/conflict, fresh full selected/related-peer permissions; separately authorized no-store formula-safe CSV|

[Exact ERD/data dictionary/security/calculation/limits](phase-10-architecture.md), [manual](../guides/user-manual-reports.md), [changed files](phase-10-changed-files.md). Dynamic filter/drilldown/export journey references [official Odoo reporting](https://www.odoo.com/documentation/19.0/applications/finance/accounting/reporting.html); FAROS code, branding and mint visual remain its own.

## Test evidence

**306 tests / 3554 assertions PASS; 0 errors, 0 failures, 0 skips (306.78seconds)**, including19Phase10 test cases. Before/after executable-source hashes unchanged during final suite ([stability evidence](../../evidence/phase-10/2026-11-17/suite-source-stability.json)). [Final JUnit](../../evidence/phase-10/2026-11-17/phpunit-final.xml). Earlier targeted15tests/124assertions passed before final positive-ready/old-pending/forged-state/partial-coverage additions; these counts are not additive to the integrated suite. Full regression includes genuine native OCR and previous source/double-count/cutoff/approval/permissions negatives. Positive SAP/scanner contracts remain explicitly synthetic, not live verification.

Final browser **45PASS/0FAIL,21screenshots**, all eight tabs, actual native CSRF-protected capture success, maker export denied/server403, Manager private CSV/no-store, partial navigation preserves document, input labels/native invalid threshold/pending disabled, responsive1672/1440/1024/390, Production missing evidence stays unknown/notReady, no JS errors/remote requests. [Raw browser result](../../evidence/phase-10/2026-11-17/browser/delivery/browser-results.json). Own QA8881/Chrome stopped, identities/company/source/account scopes retired with history retained. Six accepted financial preview screenshots byte-identical to Phase09 ([SHA evidence](../../evidence/phase-10/2026-11-17/preview-preservation.json)).

Bounded report baseline:2companies/2banks/4control checks, **416.51ms /491queries**, local MySQL on synthetic signed/private source evidence ([measurement](../../evidence/phase-10/2026-11-17/browser/delivery/report-benchmark.json)). Single sample, not P95 or live/production/100k transaction throughput.1k/10k/100kcompany arrays rejected before wildcard validation expansion. Main detail15/history10 server pagination, full bounded calculation precedes display slicing; query-count optimization/larger load remain Phase11.

Report financial dates explicitly follow Asia/Jakarta while audit/capture storage remains UTC. A boundary regression reproduced rejection of valid local-today at01:00Jakarta (application UTC still previous day); corrected only this new reporting validator, positive local-today and negative local-future both pass. Prior module/global timezone unchanged. Earlier stable integration305tests/3550assertions passed before this isolated refinement; final integrated counts above supersede that run.

Pint changed PHP formatted; final style check and Composer strict validate/platform/audit evidence included under phase10 directory. No fabricated initial-pass claims.

## Visual comparison

[Before/reference/after offline gallery](../../evidence/phase-10/2026-11-17/comparison.html). Canonical image08/09 and existing V3Dashboard01 composition informed mint/forest/sidebar/filter/whitecard/table styling; operational evidence controls legitimately differ from mockup illustration. Do not copy fake connected state/progress/amounts. First browser review found inherited card/button class names had no styles for this new page; corrected only management-reports selectors to white rounded panels/shadows/green actions and amber incomplete status. Final desktop/mobile inspected, no body overflow, tab/table scroll confined to containers.

- [Desktop summary](../../evidence/phase-10/2026-11-17/browser/delivery/07-summary-1672.png).
- [Manager immutable snapshot](../../evidence/phase-10/2026-11-17/browser/delivery/10-manager-snapshot.png).
- [Mobile390](../../evidence/phase-10/2026-11-17/browser/delivery/11-responsive-390.png).
- [Production missing evidence](../../evidence/phase-10/2026-11-17/browser/delivery/12-no-production-evidence.png).

![Phase10 management report — synthetic Testing data](../../evidence/phase-10/2026-11-17/browser/delivery/07-summary-1672.png)

## Migration, audit and preservation

Additive000012 creates management_reports only, one restrictive creatorFK, JSON access members, encrypted payload/hash/parameters/time, unique creator/request and environment/currency/cutoff index; two SQL UPDATE/DELETE guards. Down refuses populated history. Original14 migration files/financial tables and Bank/AR/AP engines remain unchanged. Empty dedicated Testing up/down/up executed before browser capture; populated rollback must be refused. Local additive migration/catalog and final both-schema/audit evidence recorded separately. No reset/fresh/seed/financial history deletion.

Audit reports.viewed/captured/opened/exported/rejected/catalog_extended, sanitized IDs/hash/counts/reasons only. Full signed chain on capture; snapshot and event atomic, failure rollback tested. Read/export validate stored-member permissions before decrypt (including related transfer peers), payload/header/hash/signed event and creator identity. Rejection survives rolled-back capture. Existing shared audit consistency fix/previous negative tests retained. Configuration Admin remains separate from financial/report approval; no user/password/role assignment changed by Phase10 metadata extension.

Both schemas now15 migrations; populated Testing rollback refused, local additive up and permission extension succeeded ([exact migration/catalog evidence](../../evidence/phase-10/2026-11-17/migration-final.json)). Final [local audit](../../evidence/phase-10/2026-11-17/final-audit-local.json) preserves one configured company, no SAP sources/banks/financial fixtures, existing user1 system_admin only/no finance approval. [Testing audit](../../evidence/phase-10/2026-11-17/final-audit-testing.json) retains synthetic history/approved snapshots and retires owned QA scopes. Full audit chains valid/runtimeCRUD only. Existing8871/MySQL3307 retained, no password/key/env change.

Separate concurrently authorized SAP save500/URL setup amendments were observed during this task. Their SapPolicy/SapClient/SapRegistry/resolver/config/form/messages/tests/manual/docs changes are preserved and identified separately in the source index; not claimed as Phase10 implementation. Shared layout directive correction belongs to this task and was preserved by the SAP amendment. [Separate SAP URL delivery](sap-url-setup-delivery.md) has independent ownership/evidence. Final suite covers the combined workspace; only final source-stability evidence supports claims of a coherent code state. [Source preservation](../../evidence/phase-10/2026-11-17/source-preservation.json), [before source archive](../../evidence/phase-10/2026-11-17/source-before.zip), [machine diff](../../evidence/phase-10/2026-11-17/inventory-diff.json). Git unavailable, no commit claimed. Actual env/vendor/storage/evidence excluded; source archives are local review originals, not a deployment package. Restore only owned reviewed deltas and preserve other work.

## Initial findings retained

First targeted run12tests/69assertions had two failures. Period startOct31 preceded approved statementNov1, correctly leaving final receipts null although cutoff wasVERIFIED. Corrected positive fixture period to actual coverage and added explicit negative preserving this boundary. Profile-menu Blade directive adjacency produced a real500 parse error; inserted newline and reran. Historical failed XML/stdout redacted only HTML/SQL/session detail, preserving names/results/counts ([redaction manifest](../../evidence/phase-10/2026-11-17/evidence-redaction.json)).

An initial integrated run296tests/3446assertions had one SAP frontend regression failure while another authorized session replaced the mandatory endpoint allowlist. The process had loaded the old test before it was updated to reject genuinely unsafe endpoints; new resolver unit tests were also added after discovery. All18Phase10 tests passed in that run, but it is NOT claimed as a passing final integration. [Retained failed integration](../../evidence/phase-10/2026-11-17/phpunit-during-sap-change.xml). Retried complete suite after the SAP focused31tests/390assertions confirmation and recorded before/after source hashes to detect changes during verification. No SAP behavior/test expectation changed by Phase10 to force a pass.

First browser42PASS/1FAIL plus runner AttributeError: same-origin fetch without token was accepted by Laravel13 origin verification (valid framework behavior), and QA incorrectly accessed non-existent CDP.events. Framework protection unchanged; corrected negative to authenticated urllib request lacking token AND trusted-origin headers (419), and used existing transport-recorded request/error lists. Verified44/0 then final visual-correction delivery45/0. Failed initial evidence retained, not claimed passed. An attempted Pint command from root could not find vendor/bin; corrected to actual app path. No relaxed financial or permission assertion.

## Limits and next gate

One currency,366days; explicit AR/AP control per active source; active same-currency banks. READY_IN_SELECTED_SCOPE covers only that scope, not global/statutory approval or production certification. SLA is selected analysis threshold/elapsed current workflow capture, not historical time-travel/contractual business-day SLA. Missing values remain null; no FX/unsupported source inference. Bounds100companies/accounts/sources,100statements perbank,1000versions per source/module/workflows,10000banktransactions total; excess rejects rather than truncates. CSV is company summary, detailed provenance/SLA/aging stays in captured payload/UI; no PDF package promised. No real SAP/Gmail/scanner connectivity or UAT claimed.

Existing application/server/DB retained; use existing account and authorized read/report company grants. SAP Testing endpoint/identity/CA/read-only credentials/metadata, Gmail OAuth consent, real scanner/templates, workers/scheduler, real bank data UAT still pending external setup. Phase10 local implementation complete and ready for user review. Stop before Phase11/12 or deployment until written next instruction under AGENTS.

Control selection is one AR code and one AP code per request, applied across active sources; differing company codes/multiple controls require separate scoped captures. No automatic account-consolidation mapping; missing review never becomes a completed total.
