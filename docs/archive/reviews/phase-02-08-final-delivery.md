> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS UI07–08 / Phase02–08 — final local delivery

17 November 2026. Scope implemented sequentially under explicit user preapproval; no additional routine gate confirmation requested. Phase1 and accepted UI01–06 preserved. **Local implementation complete; SAP/Gmail/scanner live acceptance and production deployment are not complete.** No business phase currently active. Phase09+ requires a new instruction.

## Delivered and tested

| Phase | Result | Suite at phase exit | Browser checks |
|---|---|---:|---:|
|02 / UI08|Company RBAC, configuration administration, three-actor foundation, signed append-only audit|101 tests /1608 assertions|42 pass/0 fail|
|03 / UI07|Read-only SAP registry, encrypted credentials, TLS/IP/host policy, period sync and immutable snapshots|114/1770|31/0|
|04|Private PDF/CSV/XLSX intake, Gmail OAuth/PKCE, quarantine and provenance|138/1976|36/0|
|05|Exact parsing, digital PDF/native Windows scanned-PDF OCR, corrections and independent statement approval/canonical bank ledger|166/2242|24/0|
|06|Bank GL-line partial/group matching, transfers, remaining difference, historical bank-to-GL, immutable review snapshots|184/2387|32/0|
|07|Independent AR source payment/credit/manual IR applications, historical aging/AR-to-GL and exception-preserving review|204/2591|35/0|
|08|AP equivalent plus independent two-company Holding payment attribution; signed scan proof hardening|**233/2869 final integrated**|**AP35/0 + Holding22/0**|

Suite counts are cumulative, not additive. Final zero errors/failures/skips. Pint passed changed PHP. Composer strict validate/platform/audit passed, zero advisories/abandoned packages at execution. Full actual artifacts: [Phase08 evidence](../../evidence/phase-08/2026-11-17), [final JUnit](../../evidence/phase-08/2026-11-17/phpunit-integrity-final.xml), [AP browser](../../evidence/phase-08/2026-11-17/browser/ap/final/browser-results.json), [Holding browser](../../evidence/phase-08/2026-11-17/browser/holding/final/browser-results.json).

## Before / after and visual preservation

Before: six accepted local financial previews and foundation account; no granular business workflows. After: same accepted preview presentation plus real permission-scoped administration/SAP and explicit operational intake/bank/AR/AP workflows backed by local MySQL. Existing Blade/local CSS/JS retained; no framework/auth replacement. Dashboard/Working Capital remain labeled synthetic previews locally; no false live metrics or dummy production data.

UI07/08 visual composition follows their V3 references using truthful empty configuration/history rather than fabricated Connected/sync/approval counts. Operational pages necessarily add source/cutoff/evidence/permission controls and use actual scoped rows; they do not claim pixel identity with populated mockups. Six accepted financial desktop captures remain **byte-identical** to Phase07 ([SHA evidence](../../evidence/phase-08/2026-11-17/preview-preservation.json)). AP/Holding final screenshots inspected at desktop and390mobile;1440/1024 also tested, no body overflow. Native tables/tabs scroll within their containers. File names inherited from AR QA refer to AP content in this directory.

Screenshots:

- [UI07 SAP/Sync](../../evidence/phase-03/2026-11-16/ui07/review/07-sap-1672x941.png), [UI08 Authorization](../../evidence/phase-02/2026-11-16/ui08/review/08-administration-1672x941.png).
- [AP operational desktop](../../evidence/phase-08/2026-11-17/browser/ap/final/07-ar-operational-1672x941.png), [AP mobile](../../evidence/phase-08/2026-11-17/browser/ap/final/15-ar-390.png).
- [Holding approved attribution](../../evidence/phase-08/2026-11-17/browser/holding/final/06-two-company-approval-saved.png), [Holding mobile](../../evidence/phase-08/2026-11-17/browser/holding/final/07-holding-390.png).

![UI07 SAP configuration](../../evidence/phase-03/2026-11-16/ui07/review/07-sap-1672x941.png)

![UI08 Authorization](../../evidence/phase-02/2026-11-16/ui08/review/08-administration-1672x941.png)

![AP operational isolated Testing](../../evidence/phase-08/2026-11-17/browser/ap/final/07-ar-operational-1672x941.png)

![Holding independent approval isolated Testing](../../evidence/phase-08/2026-11-17/browser/holding/final/06-two-company-approval-saved.png)

## Financial and security evidence

SAP business methods strictly GET; exact Login/Logout exception for sessions only. No real SAP connection or business mutation occurred. Sources bind company/source/environment/CompanyDB and signed encrypted snapshots. Invoice status uses dated source applications, not current PaidToDate or matched bank alone. Unknown amounts stay null and remain Unknown after FAROS approval. Historic positive Open/Partial requires complete bound ledger capacity; unsupported history/currency/discount/WHT/IR cannot masquerade as settled.

Bank allocations consume only proven bank GL economic lines; payments/invoices are context, not duplicate cash. Holding links independently approved subsidiary AP manual-IR clearing and already-matched Holding outflow, matching reference and mapped intercompany GL. Creator/reviewer/third approver require both company AP rights plus Holding bank read permissions. Claim sums are serialized across review/resync IDs. True two-process bank and Holding races tested: one publication succeeds and competing overcapacity is denied. Final Holding race [actual evidence](../../evidence/phase-08/2026-11-17/browser/holding/final/concurrency-results.json) shows total300000 and one new snapshot. AP raw result hash and bank allocation totals unchanged by attribution.

Audit events are signed, chained, append-only at SQL level. Financial publish/action/version/source locks and audit writes are transactional. Parser/private file download now require authentic signed scan events matching source/version/checksum; raw clean flags denied. Native OCR was actually executed on a synthetic scanned PDF in Phase05, with preview; SAP/scanner positives elsewhere are explicit isolated test doubles. No fabricated OCR confidence. Negative audit-failure, cutoff, doublecount, permissions, stale evidence and SoD tests preserved.

## Database / rollback / changed files

Five original migrations unchanged. Eight additive migration files through000010, both schemas now13 recorded migrations; per-phase ERDs/data dictionaries and immutable triggers documented. Empty guarded Testing migration down/up exercised; populated rollback refused. Phase08 initial missed reverse-drop/partialDDL recovery retained honestly, fixed before final local up. Runtime schema privileges exactly SELECT/INSERT/UPDATE/DELETE. Dedicated loopback migrator temporarily uses separate setup credentials in memory; production is not targeted.

[Final local audit](../../evidence/phase-08/2026-11-17/final-audit-local.json): all company/source/financial tables empty, sole existing active user1 system_admin,0 finance approval grants, full audit chain valid. [Testing audit](../../evidence/phase-08/2026-11-17/final-audit-testing.json): retained synthetic history, browser QA companies and grants all retired, full audit chain valid. User server8871/login200/MySQL3307 retained; own QA servers/Chrome stopped. Actual env credentials not modified/included in archives.

[Exact changed-file index](phase-02-08-changed-files.md) groups every source change/new file by phase. Main implementation in faros-app/app/Services, Controllers, Models, routes, operational Blade/CSS/JS, additive migrations and tests; QA scripts/manuals/architecture included. No deleted source files in Phase08. No Git available; inventories/hashes and per-phase secret-free source-before archives are evidence, not commits. Phase03 backup captured after coding and cannot prove pre-Phase03 rollback; root startup files captured immediately before final documentation edits with separate boundary record. Never restore a source archive over unrelated work or delete populated financial/audit records. Roll back empty guarded Testing only; populated data uses forward correction/migration and reviewed code restoration with hashes.

## Run and continue without redoing analysis

From root PowerShell run `powershell -ExecutionPolicy Bypass -File .\START_FAROS_APP.ps1`, visit http://127.0.0.1:8871 and use the existing account/password. No default password or auth recreation. Existing configuration Admin must explicitly configure company/source/roles; no real companies or finance approvers were invented. Operational paths: `/workspace/statements?mode=operational`, `/workspace/bank?mode=operational`, `/workspace/ar?mode=operational`, `/workspace/ap?mode=operational`. Empty data/insufficient rights is expected before configuration; six default previews remain local/testing only.

Read AGENTS/start/current/decision/handover, then this report, [Phase08 architecture](phase-08-architecture.md), phase delivery and assigned manual. User manuals: [administration](../guides/user-manual-administration.md), [SAP setup](../guides/user-manual-sap-setup.md), [Gmail intake](../guides/user-manual-intake-gmail.md), [parsing/approval](../guides/user-manual-parsing-approval.md), [bank](../guides/user-manual-bank-reconciliation.md), [AR](../guides/user-manual-ar.md), [AP/Holding](../guides/user-manual-ap.md). Inspect current filesystem/migrations before changes; no agents should overwrite accepted or unrelated work.

## Remaining external setup and limitations

SAP Testing is unavailable by user confirmation. Need approved endpoint/IP/CA, read-only credentials, actual metadata/origin/date/CompanyDB identity checks, historical completeness and real-data UAT. Explicit source local currencies and subsidiary-source→Holding-company→Due-to-Holding GL mapping required; empty mapping denies. Gmail OAuth client/consent/offline refresh and real sender authentication must be configured. Malware scanner/signatures and working queue/scheduler require deployment verification; unscanned files remain quarantined. Production intentionally not enabled/certified. These are pending external verification, not passed by local doubles.

Supported exact money DEC20,4; excess precision rejected. Source windows<=366days,500pages/10kobjects,50k nested lines,100 selector candidates/allocations,15-row main pagination. Analyzer benchmarks1k104.3ms/10k986.5ms only synthetic pure analysis, not DB/live throughput;100k refused by configured cap. Ambiguous multiple IR/FX/discount/WHT/cancellation/unallocated controls/history stays Unknown. OCR production templates/correction accuracy need actual bank-document UAT. No complete exception case-management/export/deployment certification claimed.

Working Capital operational weekly budgets, Budget vs Actual, AR/AP plans, Forecast, verified cut-off and Funding Holding remain **Phase09+**, outside current authorization. Existing UI06 is accepted preview only. Phase08 attribution is distinct from budget/funding or intercompany debt elimination. Stop here pending new user instruction; do not silently advance.
