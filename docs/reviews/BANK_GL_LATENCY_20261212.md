# Bank-to-GL navigation latency - scope before coding

Authorized repair of existing Bank-to-GL tab; phase unchanged. Audit existing published snapshot, immutable projection, comparison and overview, controller/render and navigation. Impact: Bank-to-GL and shared display projection/summary only; Matching projection regression required. No SAP call/write, automatic matching/reanalysis/approval, source namespace change, finance schema or migration. Preserve all existing dirty changes, especially current BP automatic matching and parsing/SAP/role tasks.

Ownership planned: BankGlAnalysis deferred read; BankWorkspaceProjection bounded lines-only sibling cache; BankReconciliationController Bank-to-GL branch; bank-gl-analysis Blade pending status; dedicated bounded display polling script if needed. Tests and read-only local profiling helpers, docs/manual/handover. Before/after timing on same authorized SMA Production source/statement; no removal of signature/hash/source/currency/permissions/final-allocation checks. Acceptance: cold navigation never synchronously rebuilds source, clear pending/retry/error, warm GL lines work even full document catalog exceeds8MiB, same Decimal outputs and source isolation, safe bounded stale-response handling. Rollback owned contextual hunks/newfiles only after merge, no whole-file restore, no cache/queue/data reset. Data model/ERD unchanged.

Measured follow-up: warm complete page still10.006seconds/524queries; result proof retrieval makes two SQL calls per visible open bank transaction. Extend existing MatchingEvidence.event/SmartBankMatching.resultIntegrity with optional latest raw event batch loaded by BankGlAnalysis. Preserve identical payload/namespace/hash/signature/action/entity checks and latest-event selection; no arithmetic/scoring/workflow change, no cross-request or long-lived trust cache. Add negative batch proof tests. Owned source preimages captured before edit.


## Root cause and implementation

The old Bank-to-GL path called BankWorkspaceProjection synchronously, requiring the full invoice/payment/partner catalog even though only detailed GL cash lines were needed. Large catalogs can exceed the existing8MiB full-cache cap, so repeated navigation rebuilds and authenticates raw snapshot rows. Bank-to-GL KPI summary also allowed synchronous preparation. In addition, matching-reason display retrieved and authenticated one immutable audit event separately per result, creating an N+1 query pattern.

Changes reuse the existing ShouldBeUnique WarmBankWorkspaceProjection, published snapshot source validation, shared Decimal calculator, bank statement proof and current finalized allocation checks. Added encrypted bounded `:lines` sibling cache with identical account/source/version/namespace/row identity/code/currency scope and900s maximum age; no payment/partner/document payload. Full catalog cap unchanged. BankGlAnalysis uses detailed-line companion; web caller and KPI summary defer cold build when async display enabled. Default service reads remain synchronous for existing internal callers. Pending and true missing evidence are different states.

The new GET-only browser poller replaces only Bank-to-GL display and header summary, retains exact filter/cutoff/page URL and source revision, ignores detached/source-changed responses, prevents duplicate retries, bounds attempts20/3s delay/15s request timeout, stops spinner on failure and exposes Coba lagi. No financial POST replay. Existing native source/date filters, review/approval and mint theme retained. In-flight source changes are checked both before fetch and before replacement.

MatchingEvidence optionally consumes a complete latest raw event supplied by latestRecords inside this same read transaction. It rechecks action/entity, expected result checksum and full signature using authenticateRecord; the ordinary path also authenticates the full record it just loaded. SmartBankMatching.resultIntegrity retains every original payload/hash/namespace/candidate-count check and merely forwards optional proof. No score, matching policy, capacity, result, state or approval semantics changed. No long-lived signature cache.

## Actual measurements and data preservation

Authorized actor4, company1/SMA, source2/Production, account3, immutable snapshot3841020c-a775-4abe-8b85-5a780a12f9fe, cutoff2026-12-12. Read-only controller+Blade timing from CLI, not authenticated Production HTTP/browser/P95 SLA:

| Sample | Time | SQL calls | Raw source payload queries | Peak PHP memory | State |
|---|---:|---:|---:|---:|---|
| Before |37.828s|1748|1207|208MiB|Complete |
| First new cold navigation |3.941s|141|0|36MiB|Pending, worker preparation |
| Cold after managed worker reload |8.872s|156|0|36MiB|Pending; SQL time7.005s retained |
| Ready before batched audit retrieval |10.006s|524|0|42MiB|Complete |
| Ready with batched audit retrieval |5.218s|305|0|42MiB|Complete |

Complete analysis SHA256 **697ccf1dfbbbdbe4e3d2e9162c5a67316fbae29ec837def0e30e59b71379e787** identical before/after, including comparison, gross/daily movements, residuals, offsets and reasons. The final sample is about86% faster than the old complete page. Cold preparation itself still performs full source authentication on the worker. Database contention materially affects timings; no universal5s guarantee.

All13 compared finance/source/security fingerprints except independent SAP sync history are unchanged: bank_allocations, reconciliation_cases, reconciliation_snapshots, bank_transactions, bank_match_current, bank_match_results, bank_allocation_reservations, sap_snapshots, sap_data_sources, bank_accounts, user_company_access, user_roles, role_permissions. sap_sync_runs fingerprint changed while an independent SAP queue job was observed reserved during this work; this task did not request a sync and does not claim that history stayed identical. Snapshot/source used by analysis stayed the same. No SAP transport from profiling/read helpers (preventStrayRequests/assertNothingSent), no SAP business write from this change. Existing read audits and display-prepared engineering events are expected.

Managed reconciliation worker was idle and queue empty before cooperative reload2708->3124 to load the line-companion builder; exact command/PID checked, no forced kill or duplicate worker. Intake/web/SAP workers retained. Final display queue empty; two historical failed jobs from November retained. An old in-memory builder/unique-job lifetime briefly delayed the new companion after reload; normal unique lease completion/expiry and the managed new worker resolved it without clearing global cache/locks/queue.

## Runtime files and relationships

Eight runtime paths:
- faros-app/app/Services/Reconciliation/BankWorkspaceProjection.php
- faros-app/app/Services/Reconciliation/BankGlAnalysis.php
- faros-app/app/Services/Reconciliation/MatchingEvidence.php
- faros-app/app/Services/Reconciliation/SmartBankMatching.php (optional proof parameter only)
- faros-app/app/Http/Controllers/BankReconciliationController.php
- faros-app/resources/views/workspace/pages/bank-gl-analysis.blade.php
- faros-app/public/js/operations-v3.js
- faros-app/public/js/bank-gl-analysis.js (new)

New test BankGlAsyncDisplayTest. Helpers scripts/bank-gl-latency-{profile,state,worker-reload,browser}, qa-bank-gl-latency, appropriate php/ps1/py extensions. Documentation: this review, guides/BANK_GL_ANALYSIS, architecture/BANK_MATCHING_DISPLAY_LOADING, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG. No migration/schema/financial table change;33 migrations remain Ran. Preimages and contextual patch preserve independent dirty parsing, BP automation, SAP and permissions changes.

Relationship remains: authorized company/source/account -> published immutable SAP snapshot + approved statement -> authenticated display projection -> read-only analysis; unique existing worker prepares cache only. Bank-to-GL display never publishes bank cases/allocations/approvals or AR/AP/WC state. No new data dictionary fields in database. Sibling cache payload: scope,verified_at,projection_kind=lines,lines=array;documents/payments/partners empty; all exact Decimal strings unchanged.

## Operations and limitations

UserCtrl+F5 then select the same company/source and Bank-to-GL tab. Warm proof appears directly. Cold proof shows preparation and refreshes itself; if worker is busy/stopped, bounded retry ends with a clear action. Coba lagi reads display only. No new sync, upload or financial approval required. Source/security/invalid proof remain fail-closed, missing GL opening remains NULL, not zero.

Retain all financial/source/audit/queue history on rollback. Apply only contextual owned.patch hunks/new files after checking latest shared edits; never restore whole shared files or replay an old DB snapshot. Reload the managed reconciliation worker cooperatively for projection rollback; do not reset global cache or kill workers. No new business phase or repeat implementation approval gate. Canonical business UAT checklist unchanged.


## Tests, browser evidence and known test-environment issues

33unique latest focused automated tests /247assertions PASS: focused.xml,async-final.xml,final-related.xml, merged by exact class/name in tests-summary.json. Includes cold navigation without raw snapshot payload SQL; existing unique worker -> ready result; no financial mutations/SAP HTTP; lines cache without full catalog; exact original gross/daily/current-final residual arithmetic; missing historical opening/period/source permissions; revoked company access; sync queue rejection; XLS-independent approved source guards; shared Matching/catalog/BP display regression. Optional batch audit records return identical payload with zero per-result SQL and reject forged signatures/wrong entity. Initial new test incorrectly counted HTTP calls used to seed fixture; reset factory after fixture, final pass. Original failed XML retained.

First complete native browser invocation passed12checks: pending vs missing, nonblocking shell, authorized preparation, automatic GET replacement, company overview, desktop1672/mobile390without overflow, network failure/retry, no financial POST/finalization change, no JavaScript error. Screenshots inspected: browser/pending-desktop.png,ready-desktop.png,ready-mobile.png. These are **synthetic isolated Testing**, not authenticated Production browser or live business UAT. QA identities retired, own browser/server stopped, only2own unreserved Testing display jobs removed after direct test preparation. Original existing queues/failedjobs retained. first-pass-provenance.json explicitly records terminal result and screenshot/fixture provenance.

A supplemental rerun adding duplicate-retry/in-flight source-change browser checks was blocked during seeding the shared Testing database by transaction errors (non-JSON Laravel exception output); no browser started and no supplemental pass is claimed. Sanitized diagnostics and original rerun failures retained in browser/results.json and initial-rerun-failure.json. No credentials/error payload persisted. Additional guards are present in code but those2extra browser cases remain unverified. Backend signature/permission/source negatives above passed. Avoid concurrent QA writers on the same Testing database when rerunning; do not kill unrelated testers or change Production to solve QA contention.

No unrelated full application sweep or canonical UAT changes. Final customer work remains complete: actual same-source analysis ready, bit-identical, no raw payload query on navigation, performance improvement measured. No promise of subsecond response or10user/P95 certification. Data volume/metadata authentication and database contention remain contributors to roughly5s warm read on this laptop.

Delivery engineering event129db715-0c92-4828-88da-15228b142a0a authenticates runtime manifest (delivery-audit.json); not financial approval. Helper initially treated append return UUID as model; corrected to use returned UUID and reused the already-written event, no duplicate. Completion manifest verifies all owned runtime hashes after tests. Retirement is confirmed for the completed browser invocation only; failed supplemental seeds returned no fixture IDs, so uncertain concurrent Testing records were not blindly retired.
