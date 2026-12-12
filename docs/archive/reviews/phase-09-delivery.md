> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# FAROS Phase09 — Working Capital local delivery

Authorization: user “jalankan phase 09” after Phase02–08 local delivery. Phase09 implementation completed locally; final integration evidence recorded below. Only Phase09 authorized; Phase10+ and production deployment excluded. SAP Testing unavailable by prior confirmation; local integration contracts first. No SAP business writes, no authentication/framework rebuild, accepted previews retained.

## Problem and result

Before: existing WC nine-tab UI06 was a synthetic preview only, real WC mode404. After: the existing route supports real permission-scoped local budget/version/approval, separate source-derived AR/AP plans, bank cutoff validation, classified actual/variance, roll-forward/reserve/shortfall, independent Funding Holding proposals and realization/cancellation, immutable reports/private CSV. Laravel/PHP/MySQL/Blade/local CSS/JS retained; no new module menu or replaced backend.

| Area | Delivered behavior |
|---|---|
|Budget Mingguan|Per bank/company/currency/ISO week, exact AR/AP budget and nullable reserve, independent selected invoice plans,3actors, frozen original baseline, append-only reforecast versions, idempotence/stale controls|
|Rencana AR/AP|Positive evidenced outstanding from approved source review; same cutoff/source/currency, partial allocations across active banks/weeks capped, AR probability/AP priority, no SAP mutation|
|Saldo Cut-off|Authentic approved statement+full historical bank-to-GL equality; VERIFIED/PROVISIONAL/MISSING/INVALID_MASTER distinct, duplicate active bank GL mapping invalid, explicit provisional scenario permission|
|Actual / BvA|Canonical transaction dedupe, matched source, independent classification/reclassification, transfers/fees separate; current/future/incomplete finalactual null; closed complete empty statements prove0; signed original-baseline variances|
|Forecast|Exact multiweek roll-forward, reserve/free cash/shortfall, unknown propagation, same currency scoped consolidation; derived later opening PROJECTED, not VERIFIED|
|Funding Holding|Both-company3actor requests, verified source cash/target shortfall and conservative capacity; draft excluded, sender−/receiver+, internal group elimination, partial transfer realization/cancellation without second cash/AP settlement; missing peer access rejects calculation, not0|
|Laporan|Immutable parameters/member/source/baseline/current/coverage/captured_at/WC09.1; scoped history, private no-store CSV with formula protection and audit|

## Tests and evidence

**277 tests / 3307 assertions PASS; 0 errors, 0 failures, 0 skips (194.38 seconds)**. [Final JUnit](../../evidence/phase-09/2026-11-17/phpunit-peer-final.xml). Earlier full integration276 tests/3303 assertions also passed before the final peer-access completeness negative; counts are cumulative, not additive. Pint changed PHP passed, Composer strict validation/platform/audit exit0,0 advisories/abandoned packages. Actual native OCR tests retained; source/scanner contracts remain explicitly synthetic, not live proof.

Browser **55PASS/0FAIL,28screenshots**, actual HTTP maker/reviewer/third approver for budget and funding, copy revision/source lines, duplicate submit prevention, negative amount, nine tabs/partial navigation, snapshot/export, responsive1672/1440/1024/390, no body overflow/JS errors/external requests. [Raw browser result](../../evidence/phase-09/2026-11-17/browser/verified/browser-results.json). Actual two-process approvals: one approved, one CASH_FUNDING_CAPACITY_EXCEEDED; total proposed500000, exactly one additional snapshot, loser remains reviewed ([race evidence](../../evidence/phase-09/2026-11-17/browser/verified/concurrency-results.json)). Unit13-company/source/account coverage and currency isolation genuinely exercised on isolated synthetic data, not an assertion that13live companies are configured.

Captured bounded local report baseline:2companies,4rows,212.13ms/251queries on signed synthetic/private local evidence ([measurement](../../evidence/phase-09/2026-11-17/browser/verified/report-benchmark.json)). This is one local baseline during browser verification, not P95/production/live SAP/100k approval throughput.1k/10k/100k plan arrays rejected before nested validation by100-line bound. Full source-integrity calculation remains bounded, no false load certification.

## Visual comparison and screenshots

[Offline before/reference/after gallery](../../evidence/phase-09/2026-11-17/comparison.html). Main references assets/ui08/09 and V3image06. Mint/forest sidebar, topbar, nine tabs, four white KPI cards, rounded bordered panels/tables and scoped responsive form realized in code. Operational scope/evidence/filter controls add information beyond the illustrated mockup. Connected badge, future actual,13-company totals or fake72%progress are not copied as facts. Charts show eligible projection; missing is not a zero bar.

First review corrected plaintext KPI, inherited admin form-grid layout, wrapping headings/body overflow, explicit submit types and copy-page focus/wait behavior. Final desktop/mobile images inspected. Six accepted desktop financial previews remain byte-identical to Phase08 ([SHA evidence](../../evidence/phase-09/2026-11-17/preview-preservation.json)); no claim that populated operational data is raster-identical to mockup.

- [Budget input/source plan](../../evidence/phase-09/2026-11-17/browser/verified/09-budget-editor.png).
- [Approved budget](../../evidence/phase-09/2026-11-17/browser/verified/11-budget-approved.png), [new revision draft](../../evidence/phase-09/2026-11-17/browser/verified/12-reforecast-new-draft.png).
- [Approved funding](../../evidence/phase-09/2026-11-17/browser/verified/14-funding-approved.png).
- [Immutable report desktop](../../evidence/phase-09/2026-11-17/browser/verified/15-report-snapshot.png), [mobile390](../../evidence/phase-09/2026-11-17/browser/verified/16-responsive-390.png).

![Working Capital report — synthetic Testing evidence](../../evidence/phase-09/2026-11-17/browser/verified/15-report-snapshot.png)

## Migration, relationship, audit and preservation

Additive000011 creates five normalized tables: cash_workflows/cash_snapshots/cash_plan_lines/cash_actual_classifications/cash_reports,10immutable guards, namespace/optimistic/revision/request/capacity indexes and restrictive FKs. Proposed blueprint rollup tables are normalized into signed inputs and derived report snapshots, not blindly recreated. [Exact ERD/data dictionary/security](phase-09-architecture.md). Original13migration files unchanged. Empty Testing down/up verified, refinements performed only while new tables empty; populated Testing rollback refused. Local additive up succeeded; bothschemas14recorded migrations/runtimeCRUD only. [Migration evidence](../../evidence/phase-09/2026-11-17/migration-final.json).

Audit coverage created/transitioned/snapshot/rejection/workspace/provisional/report/export/catalog and exact QA retirement; before/after financial values are retained in linked encrypted immutable versions, sanitized global audit stores hashes/IDs/version/status. AuditTrailService two-line current locking-read fix prevents false head/chain disagreement inside an older outer REPEATABLE READ view. Deterministic two-connection tests reproduced false verify and append refusal, then passed after fix; signatures/head checks and SQL immutable negative tests remain enforced. Keep this integrity fix if rolling back WC presentation.

No local financial fixtures seeded. A company was configured in local during this session and preserved; final local state and user role/grants are in [local audit](../../evidence/phase-09/2026-11-17/final-audit-local.json). Existing account remains configuration Admin, no financial approval grant. No passwords, actual env/key/SAP credentials changed or included in archives. Testing synthetic source/financial/audit history retained, own QA identities/companies/source/accounts/grants retired. Both full audit chains valid ([Testing audit](../../evidence/phase-09/2026-11-17/final-audit-testing.json)). Existing user server8871/login200 and MySQL3307 retained; QA8881/Chrome stopped. MySQL was initially offline and restarted from existing data/config without initialization/reset.

[Exact changed-file index](phase-09-changed-files.md), [source inventory/archive](../../evidence/phase-09/2026-11-17/inventory-diff.json). No Git executable/repository available, no commit claimed. The machine diff also observes a separately documented SAP frontend credential amendment; its changes are preserved and separated from Phase09 ownership in the index. Integrated tests cover the combined current workspace. Bootstrap was outside the Phase09 precode collector; do not infer rollback ownership there. Secret-free precode archive includes captured source originals, excludes actual env/vendor/storage/evidence. Restore only reviewed owned source matching hashes; do not overwrite unrelated/user work. Populated snapshots/audits require forward repair/migration, not drop/delete/reset. Existing Bank/AR/AP reconciliation business classes and financial migration schemas preserved; shared audit consistency fix narrowly tested.

## Findings retained rather than hidden

Initial DB unavailable halted baseline; own DDL/baseline overlap caused deadlocks and was corrected to serial verification. Existing SAP test selected any InternalReconciliations row and collided with retainedIR4; scoped to its own requested snapshotIR12 and added keyed-GET/no-business-POST assertions. Early PHP/Blade/test-helper setup failures retained. Browser copy timing/selector quoting were QA synchronization defects, not relaxed assertions. Peer fixture had old cutoff and correctly failed real approval until fixture source matched its declared period.

HTTP integer strings exposed a real funding receiver omission:1.5m group instead of1.8m in an empty-plan scenario. Reproduced via dedicated HTTP regression; normalize account IDs before hashing/storing, assert both legs and net0. Frozen report scope selector now reflects stored member set. Multiuser browser also exposed valid-chain false failures under older MySQL read views; fixed current reads and exact orphan QA cleanup, retaining financial history. Historical failed XML/stdout sanitized to avoid SQL/HTML/session disclosure; failure counts/test names and summarized causes retained. No skipped/deleted negative controls or fabricated initial-pass claims.

## Manual, limits and next gate

Run existing launcher/account. [Operational guide](../guides/user-manual-working-capital.md), URL http://127.0.0.1:8871/workspace/working-capital?mode=operational. Default local preview remains accepted; operational access needs WC role and real company grants. Configuration Admin alone cannot approve/view finance; configure independent finance/reviewer/approver accounts through existing administration. Seven new permission metadata codes/grants appended without detaching custom grants or assigning user roles.

Limits: Sunday cutoff and1–13Monday–Sunday weeks, one currency at a time;100accounts/plan lines/selector candidates/source statements peraccount,10ktransactions peraccount/50kreport and1000active versions/funding closure bounds. AR weighting4decimals downward, AP gross. Actual/current partial distinct from whole-week approved-plan scenario; fees/transfer actual separate, no automatic unsupported invoice/FX/history assumption. Original baseline and reforecast not interchangeable. Old/expired/rebased funding not silently available cash; explicit cancellation/realization required. Missing peer rights prevent calculation instead of dropping approved obligations. Broader exceptional SAP metadata/discount/WHT/multi-IR/history unsupported evidence remains unknown under preceding phase rules.

External actual SAP Testing endpoint/identity/CA/read-only credentials/metadata, Gmail OAuth consent, real scanner/templates, workers/scheduler and bank-document/real-data UAT still pending. Production is not enabled or certified. These are external verification/setup, not passes inferred from local doubles. No Phase10+ or production deployment performed.

Phase09 local implementation is ready for user review/approval. Per AGENTS phase gate, stop before Phase10 pending written instruction. Continue by reading CURRENT_PHASE/this report/manual/architecture/changed-file index and actual evidence; do not repeat foundation or accepted UI analysis.
