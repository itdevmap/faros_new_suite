# Closing: COA catalog remains available ? 24 December 2026

The November-only Trend screenshot exposed a lifecycle dependency: the controller substituted an empty report (including its catalog) whenever the complete journal-history report was PREPARING. The chooser consequently said no source/master existed although authenticated COA had already been synchronized. A new date range, expired report, code change or newly completed SAP publication could reproduce this behavior. The source metadata was present; financial preparation and master availability were being conflated.

## Change and ownership

ClosingController now reads ClosingCoaCatalog when a Trend response has no report catalog, including PREPARING/FAILED and incomplete READY reports. The service independently resolves each active authorized company and exact selected active source/environment, verifies local currency and profile, selects the latest completed source-version-bound publication covering the end date, and authenticates that complete original publication. It does not scan historical ledger segments or query SAP. ClosingSource.accounts extracts the existing normalization verbatim so dropdown/report account keys, names, UDF facts, mapping, sign and Finance policies stay aligned. Trend-only raw GL fallback remains explicitly UNMAPPED as before.

An encrypted bounded master-only cache avoids decrypting all COA rows on each pending response. Fresh permission, namespace, currency, master selection and full original-publication proof precede EVERY lookup. Source/version/CompanyDB, original ID/content hash, profile/config, application/database/key identity and resolver code hashes bind the disposable cache. Original-row mutation fences and complete first authentication remain mandatory; unsigned noncash or COA additions cannot be hidden by a catalog hit. Cache lifetime4hours, maximum4MiB plaintext; no amounts/history/readiness are stored. Tests verify repeated reads still authenticate, profile changes rebuild and unsigned append rejects a previously cached master.

The existing green style and chooser/search/selection behavior remain. A small provenance caption distinguishes available master accounts from financial report readiness, with per-SBU counts/sync time and specific missing-source/master blockers. Selected code/name remains visible while the graph is pending. No premature ready flag, zero opening, fake graph or automatic account choice. Missing PTI is still disclosed; user deferred its connection. No P&L/CF arithmetic, roles, SAP configuration or financial state changed.

Runtime ownership: ClosingController, ClosingSource, new ClosingCoaCatalog, Closing index Blade. Tests: focused additions and updated former missing-label expectation in ClosingReportTest. Full exact list/rollback patch: evidence owned-files.json/owned.patch. No schema/migration/data-dictionary change; all42existing migrations remain.

```mermaid
flowchart LR
  ACL[Fresh company and source access] --> Master[Latest completed master publication]
  Master --> Proof[Complete original authentication and mutation fence]
  Proof --> Catalog[Encrypted source-bound COA identities]
  Catalog --> Picker[Selectable accounts during preparation]
  Master --> History[Separate existing journal-history worker]
  History --> Report[Verified series and balances]
```

## Actual evidence

Production master: MAP830, PMI1101, SMA1005 accounts. PTI has no active source and remains deferred. Same numeric COA across sources retains separate source-qualified identities; no guessed consolidation. PMI2.1.2.11 Hutang Dagang is searchable/selectable and its ready November graph shows signed debit-credit GL -9612326268.5400, matching the previous verified12-child roll-up; this task does not repeat or claim independent official SAP report reconciliation.

Latest complete native Chrome run: MAP2.330s, PMI1.287s, SMA1.765s to expose the correct catalog. SMA was still PREPARING, proving the catalog no longer depends on final series. MAP/PMI were ready in that observation. Direct cached-master reads were0.171?0.236s. Original first observations before this cache included MAP6.044s/SMA13.112s, retained in browser.json; earlier full follow-up before cache had SMA6.424s. No universal cold-load SLA: the first authentication of a new master and full historical preparation can take longer.

135unique latest focused backend cases /1128assertions PASS, merged by test identity with provenance in test-index.json. This includes complete Closing feature regression plus Display/engine/Trend/definition, permission/source/currency/unsigned-master/cache/parent/detail and CF/P&L cases. Final25native checks PASS; earlier complete25-check run also passes.22successful reads from the recorded native runs have authenticated signed audits. Native sessions logged out/closed normally. Current requested-parent catalog and graph capture retained; no theme/CSS/JS edits. Browser captures can show existing expanded navigation overlay; no layout redesign was undertaken.

One intermediate repeat captured a missing applied DOM element and JS null-state read; no failing assertion or artifact was erased. Two subsequent full25-check runs passed. Exact cause of that transient is unproven; no guard was bypassed. Initial CLI date-cast error, root-cwd test invocation and early audit-observer invocation are recorded in test-attempts.md. Initial test41assertions failed only catalog key ordering; canonical field order was aligned before the complete regression. The final tests were run after the master-cache change.

Continuous existing SAP synchronization published newer retained masters during verification. It correctly invalidated report versions and queued fresh historical preparation again; ready-final.json must not be described as all reports READY. This repair keeps the picker populated through that transition. Full report readiness, native UI readiness and Finance approval remain separate.

Managed display worker refreshed cooperatively once, with authenticated request audit; no force stop/purge/cache flush/resource ceiling increase. Later inventory: active supervisor, no failures/stop flag, namespace configuration unchanged.733previous sealed evidence artifacts verified unchanged. Original historical/audit records retained; no SAP HTTP request was made by these diagnostic helpers (existing automatic synchronization continued separately).

## Use and rollback

Reload Closing -> Tren COA, apply the required company/source and period, open COA, search code/name, select and Terapkan. November2026 PMI2.1.2.11 is the reproduced example. The master caption may show accounts while the source completeness counter remains0/1 for the financial report. Use the master-specific issue for an empty list; a pending graph alone no longer empties choices. PTI requires its deferred connection before any catalog can be offered.

Rollback only owned.patch after reverse-checking shared hunks; preimages included. Revert controller dependency before removing the new class and cooperatively refresh workers. Retain financial/source/audit/queue state and evidence. No new phase, UAT status change, formal approval or deployment authorization is implied.
