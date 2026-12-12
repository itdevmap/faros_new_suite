> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Rencana AR checklist — local delivery

User request: choose which customer AR invoices are projected to be collected next week by checking and submitting directly in Working Capital → Rencana AR. [Scope/ownership/rollback](wc-ar-checklist-plan-20261122.md), [architecture/dictionary](wc-ar-checklist-architecture-20261122.md), [user guide](../guides/rencana-ar-checklist.md).

## Result

Added native outstanding invoice checklist, receiving-account context, next Monday–Sunday range, server search/25-row pagination, cross-page selection and exact count/total, optional note and one-click submitted proposal. Maximum100 invoices; amounts are recalculated from authenticated source at submit. The scrollable mint table keeps its header and leaves totals/submit near the list. Submitted proposals have scoped, signed, encrypted revision history. A new complete account/week revision replaces prior selection; source/permission changes, stale concurrent base, duplicate IDs and repeated invoice planning across receiving accounts are rejected.

This is a collection proposal, separate from existing approved-budget invoice plans. Submit does not produce financial approval, actual cash, settlement, invoice posting or an automatically approved forecast. The existing approved-budget panel remains below the checklist. The new proposal kind is excluded from generic financial case reads/actions.

## Changed files and migration impact

Eight runtime files (five modified, three new):

- `faros-app/app/Http/Controllers/WorkingCapitalController.php`: checklist reader, submission action, domain error messages and proposal-kind case exclusion.
- `faros-app/routes/web.php`: guarded POST `capital/ar-plans`.
- `faros-app/resources/views/workspace/pages/working-capital.blade.php`: AR-only checklist include.
- `faros-app/public/js/wc-operations.js`: checklist mount alongside original controls.
- `faros-app/public/css/wc-operations.css`: scoped mint checklist/scroll/search styles.
- `faros-app/app/Services/WorkingCapital/ArReceiptPlanning.php`: authenticated source reader and atomic submitted-proposal service.
- `faros-app/resources/views/workspace/pages/ar-receipt-checklist.blade.php`: checklist, totals, state, history and recovery controls.
- `faros-app/public/js/ar-receipt-checklist.js`: in-page selection, exact BigInt display sum and same-scope GET continuation, no browser storage.

Focused tests: new `ArReceiptPlanningTest.php` and two corrected GET targets in existing `WorkingCapitalHttpPhase09Test.php`; reproducible QA/browser/actual-read scripts under `scripts/*wc-ar-checklist*`. Source preimages/SHA/owned diff, raw attempts/JUnit, browser evidence and retained-data check: `docs/evidence/wc-ar-checklist/2026-11-22/`.

No migration/table/column change; all33 existing migrations retained. Reuses existing input-immutable `cash_workflows` with distinct `ar_selection` kind and encrypted payload. Relationship diagram/logical dictionary are in the architecture document. No edits to shared AR analysis/portfolio engine, GlobalSourceContext/middleware, CashEvidence, ApprovalPolicy, approved-budget/report/funding calculations, source configuration, bank matching or GL opening services.

## Focused verification

Final completed-run counts are recorded in `verification-summary.json`; raw logs and XML retain exact provenance. Initial12 backend cases/93 assertions passed. Two early full attempts were interrupted during progress investigation and are not completed-run evidence; an unrelated full historical audit-chain assertion was replaced with authentication of task-owned signed proposal events to keep checks focused. The26-case related run had1fixture error and3failures (two unscoped QA-history counts, one pre-existing weekly-policy test still pointed at the redesigned Ringkasan). Corrected company scopes/unique QA account and both weekly-policy GETs to Forecast; the next4-case run passed the3new cases and exposed the second old Ringkasan GET, then the final weekly negative passed8assertions. Raw attempts remain; no rejected business/security assertion was removed or financial guard weakened. Latest case-identity merge is not a claim that the initial26-case invocation passed cleanly.

Latest unique focused backend result: **26 cases / 267 assertions PASS**, merged by exact case identity from the completed26-case run plus3corrected proposal cases, the corrected weekly negative and final source-revision rerun. Includes16new checklist cases,6WC HTTP cases and4AR portfolio cases; not a full application sweep or clean initial invocation. Actual retained SMA Testing read: **250 eligible invoices**, **IDR1,881,500,251.94** native outstanding, source cutoff18November, first page25; next collection week23–29November2026. It uses the current signed AR run/snapshot, independently of missing bank statements for a November bank cutoff. Read1.34seconds is a single local observation, not a performance SLA. Original finance row counts remain equal (zero real cash workflows/snapshots/plan lines/reports;223Bankallocations/5cases/5snapshots/10ARruns/4APruns/6SAPsnapshots). The diagnostic outer transaction rolls back its view audit; normal actual web reads append their standard view audit. No actual proposal, approval, analysis, sync or SAP request was performed.

Browser evidence is synthetic Testing with normal login on a task-owned loopback server/profile, not an authenticated actual SMA browser/UAT claim. It covers selection/count/total, two pages, empty-result search with off-page selections, one-click submit and authenticated2-invoice history without cash snapshot, clear/select-page, related Forecast and desktop/mobile overflow. Original first harness attempt failed before controls because a CDP recording variable was missing; preserved separately and corrected in the harness. Latest screenshot evidence is under `browser/`; manual visual inspection is recorded in verification summary. Only owned synthetic identities/company/source are retired; real web/workers/source/user/finance are retained.

Final native browser result: **18 checks PASS /5 screenshots**, zero browser JS errors and HTTP requests confined to the owned loopback server. An earlier transport assertion incorrectly rejected an embedded `data:` asset after all functional checks passed; attempt03 is retained, final assertion inspects HTTP(S) destinations and still forbids any external HTTP request. Final desktop/mobile selection and desktop submitted history were visually inspected: bounded list, readable count/total/submit and separate approved-budget section. These are synthetic customer/amount screenshots, not fabricated actual SMA financial UAT.

## Audit, limitations and rollback

Scoped WC+AR read rights and WC plan+submit mutation rights are rechecked on the server; global operational-source revision/environment/preview guards cover the new route. Source/run freshness, document integrity, positive native balance/currency/cancellation, exact source namespace, idempotency, source/account serialization and optimistic complete-revision checks apply. No PII in audit payloads; user/source details remain encrypted. `cash.created` and `cash.transitioned` authenticate submitted content/state, and history reuses `CashEvidence.workflow` verification. No false approval or historical-proof conversion.

Current limits: full remaining invoice amount only, one receiving bank, next week only, max100 per proposal, no per-invoice date/probability/partial amount or cancellation of an entire stored submission. Corrections use a complete nonempty revision. Native balances are source-at-extraction evidence, not guaranteed future receipts or all-company ledger certification. Source freshness can require an AR refresh/analysis performed through its existing authorized workflow. Automatic promotion of proposals into Budget/Forecast approval is not implemented or claimed. Canonical business UAT remains unchanged; no Production deployment or phase advance.

Rollback only owned hunks after latest shared-file comparison, preserving generic proposal-kind exclusion while populated proposal records exist. Retain source, workflows and immutable audit histories; no database reset/delete or whole-file restore. No new approval gate is opened by this authorized enhancement.

Authenticated local engineering handover event and manifest hash: `docs/evidence/wc-ar-checklist/2026-11-22/completion.json`. This engineering audit is not a collection submission or finance approval. Existing web/workers were not restarted; reload the current browser page to load the new checklist module.
