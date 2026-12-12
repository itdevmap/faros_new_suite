> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

<!-- AR_COMPLETENESS_DELIVERED_20261122 -->
Latest 22 November 2026 WIB:authorized AR source-completeness continuation delivered locally. Read `docs/reviews/AR_COMPLETENESS_DELIVERY_20261122.md`, design and `docs/guides/AR_SOURCE_COMPLETENESS.md` (paths from repository root). Actual SMA Testing/source1/version3:one immutable11364-row source refresh,1172 invoices including243 pre-September;631 verified matches. Native captured-invoice outstanding250/Rp1881500251.94,overdue120/Rp709779031.28 at extraction21Nov23:42WIB (document cutoff18Nov), not whole-company ledger.217account/6supplier receipts excluded from customer AR;1076customer payments,19unverified residuals (17canceled/2non-invoice).541historical balances still unproved on expanded population; same926old invoices530->531matched with no known-to-unknown regression.

31 migrations/68tables:only2additive sync metadata fields; preserve original30migrations/UAT/security. Signed mode/request/coverage, bounded open/native dependency GET, automatic AR analysis, receipt/installment correction, source-readiness UI, optional real-report comparison, separate SAP worker in START_FAROS_APP.ps1. Bank activity-window guards MUST remain while extended snapshots exist;1900dependency header is not exhaustive GL history. Existing Bank unlimited/global/reference-waiver policy retained; actual source refresh triggered2authorized Bank matches (cases/snapshots3->5,allocations221->223), all5cases authenticated; ARclaims/settlements/tasks/cash plans0.241latest unique technical cases pass with full provenance;8actualHTTPcounts/fiveviewport checks pass, not business UAT/13realcompanies/15kP95 certification. Historical IR/complex contracts,12company configs and official reports remain waiting; Gmail decision unchanged. Full audit/source/history preservation and owned preimages/manifest/patch under `docs/evidence/ar-completeness/2026-11-22/`. Explicit autonomous authorization persists; no repeated phase approval or Production deployment. Do not overwrite newer records with old generators.
<!-- /AR_COMPLETENESS_DELIVERED_20261122 -->

<!-- AR_PORTFOLIO_CURRENT_20261121 -->
21NovemberUTC/22NovemberWIB: AR now has separate operational SAP-extraction portfolio and strict historical cutoff basis. Native current amounts/aging/due/collection schedule are analyzed without promoting header paid-to-date to historical evidence. Current [design](../../reviews/ar-portfolio-design-20261121.md), [delivery](../../reviews/ar-portfolio-delivery-20261121.md), [guide](../../guides/ar-portfolio-analysis.md), [test provenance](../../../evidence/ar-portfolio/2026-11-21/test-results.json).63unique focused tests/418assertions PASS plus affected read/render reruns; native actual outstanding199/Rp1758399527.71, overdue55/Rp524483130.66, due-soon17/Rp28711538.58; full portfolio scope/date limitations apply. Earlier historical accounting definitions below remain valid for the cutoff basis. Canonical business UAT is unchanged.
<!-- /AR_PORTFOLIO_CURRENT_20261121 -->

<!-- AR_SOURCE_AUTOMATION_FINAL_TESTS_20261121 -->
21 November 2026 final:93 focused tests/717 assertions PASS, exit0,898.69s; all9 native actual AR journeys and automatic source detail/system-wait/payment counts/pending refresh,1672x941/390x844 no page overflow verified. Local7762/Testing104152 audit chains valid. Actual SMA18Nov:530 matched/Rp514535121.27,384system-wait,6review,6discrepancy. New DP live read BLOCKED SAP_CONNECTION_TIMEOUT; unsupported draw money and historical/IR completeness remain unproved. No business UAT/Production/performance-target claim. Current [delivery](../../reviews/ar-source-automation-delivery-20261121.md), [JUnit](../../../evidence/ar-source-automation/2026-11-21/final-focused-tests.xml) and [evidence summary](../../../evidence/ar-source-automation/2026-11-21/test-results.json). Initial development failures are retained and superseded by final frozen-code passing run.
<!-- /AR_SOURCE_AUTOMATION_FINAL_TESTS_20261121 -->

<!-- AR_SOURCE_AUTOMATION_20261121 -->
21 November 2026: source automation supersedes older limitations concerning mandatory AR LinkDate and routine manual reanalysis. Canonical current [design](../../reviews/ar-source-automation-design-20261121.md), [user guide](../../guides/ar-source-automation.md) and execution/evidence in docs/evidence/ar-source-automation/2026-11-21. Standard original SAP payment applications use posting date when optional Poland-specific LinkDate is null/absent; explicit later dates retain cut-off. Target-control journal capacity and global payment cash are checked separately. Native IP/CM/ARDP/JE/known-IR source graph is automatic; same-customer JE preview is bounded at10 with signed count/truncation. ArAutomation queues authorized idempotent cached-source analysis after compatible sync or on missing/stale AR analysis; AR sync includes DownPayments. WAITING_SOURCE is system data work, distinct from human NEEDS_REVIEW and proved DISCREPANCY. Monetary unknowns remain unknown, unsupported gross/net DP contracts are not guessed, SAP business writes remain prohibited. Current delivery/test results are recorded separately; older historical counts below are not the new acceptance result.
<!-- /AR_SOURCE_AUTOMATION_20261121 -->

<!-- PENDING_AR_CAPACITY_20261120 -->
20 November 2026 continuation:31 focused AR/UI tests,218 assertions PASS;2 render/workflow repeats after index PASS/17 assertions. Same15k synthetic invoice/13-source/10-independent-user workload:60/60 HTTP200,13 checksPASS,P95 2.384s,aggregate12.708s. P95<2s remains unmet; no live-company/UAT/Production capacity claim. Both exact local schemas30 migrations/68 tables after one nonunique scan index. Full negative protections retained, original source evidence gaps remain. See [continuation delivery](../../reviews/pending-continuation-delivery-20261120.md) and [index dictionary](16-performance-index-dictionary.md). Earlier results below are preserved with their original scope.
<!-- /PENDING_AR_CAPACITY_20261120 -->

# Phase B results and acceptance boundaries

Implemented and enabled in the existing local application under the written Phase B approval. **Technical local delivery; financial/business acceptance remains conditional on source evidence.** No Production deployment or SAP business write. Canonical business UAT remains unchanged.

Latest unique backend results: **130/130 PASS, 1084 assertions**, merged per class/method from executed JUnit attempts, with overlaps removed. Evidence: [test-summary.json](../../../faros-v2/ar-reconciliation/evidence/phase-b/test-summary.json). Native isolated Testing browser: **35/35 PASS**, five viewport images plus full-page image, normal login and actual maker/reviewer/approver actions; [results](../../../faros-v2/ar-reconciliation/evidence/phase-b/browser-12/results.json). These are technical synthetic checks, not business UAT or real SAP acceptance.

Two independent PHP processes competed for the same 60,000 source edge: exactly one reserved and the other returned AR_ALLOCATION_CAPACITY; one claim retained. [Race](../../../faros-v2/ar-reconciliation/evidence/phase-b/race/results.json). Private evidence tests check clean encrypted download, current rights, byte tamper and infected rejection (scanner is mocked in fixtures; no live scanner certification claim).

Direct regression scope: AR/source engine, AP, Holding/shared settlement, SAP read-only transport/namespace, Bank multiple allocation and permission-gated trace, global source, original approval policy, Working Capital integrity/receipt guard, and three directly relevant management-report readers. No unrelated full-application sweep. Fixture tests do not establish unsupported DP positive settlement, historical opening completeness, thirteen live sources or a 15,000-invoice benchmark.

Actual SMA Testing cached snapshot `fa3c6228-42d5-45a1-968b-478916f8c382`: 926 invoices, 1,287 payments; 1 MATCHED, 919 NEEDS_REVIEW, 6 DISCREPANCY; 925 open balances and 1,203 payment residuals unproven. Unknown is not zero/unpaid. Queued analysis completed in 18.213 seconds on the existing worker; the UI waits for an explicit run, not full sync per navigation. Three display CLI profiles run at 128M with no raw SAP payload reads; [profile](../../../faros-v2/ar-reconciliation/evidence/phase-b/actual-profile.json). Ten concurrent CLI reads all succeeded in 4.083 seconds overall, each around 2.4-3.1 seconds/32MiB. This is not ten HTTP browser sessions, thirteen active companies or a 15k invoice load test.

Actual finance remained 3 existing cases /3 approved snapshots /221 Bank allocations /0 AR claims /0 AR settlements /0 WC plans. Bank automation and reference waiver event IDs are unchanged. Local schema and isolated Testing schema are 29 migrations/68 tables: four additive AR tables only. All 28 original migration files and canonical UAT hashes match the baseline.

Full consistent READ ONLY audit verification: local 7659 events valid; Testing 102815 events valid. Every HMAC, sequence, previous hash and stream head checked, without appending fake audit inspection events. Actual helper view/profile calls do append ordinary workspace view events. Synthetic QA identities/grants are retired; history is retained.

## Attempt provenance

| Attempt | Executed tests | Failure/error results at that attempt |
|---|---:|---:|
| b1-source-tests.xml | 22 | 0 |
| core-attempt01.xml | 5 | 0 |
| core-ui-attempt01.xml | 7 | 0 |
| core-expanded-attempt01.xml | 15 | 0 |
| focused-regression-attempt01.xml | 86 | 1 |
| recommendation-tests.xml | 6 | 0 |
| final-delta-attempt01.xml | 44 | 1 |
| unknown-diagnostic.xml | 1 | 1 |
| unknown-diagnostic02.xml | 1 | 0 |
| final-ar-attempt02.xml | 32 | 1 |
| final-ar-corrections.xml | 3 | 0 |
| private-evidence.xml | 2 | 0 |
| final-ar-attempt03.xml | 36 | 0 |
| final-integration.xml | 4 | 0 |
| final-exception-evidence.xml | 5 | 0 |
| unapplied-ambiguity.xml | 1 | 1 |
| unapplied-ambiguity02.xml | 1 | 0 |
| final-ar-attempt04.xml | 38 | 0 |
| wrong-invoice-edges.xml | 1 | 0 |
| currency-coverage-final.xml | 4 | 0 |

Earlier failures are retained: the Bank global-picker test expected an obsolete KPI marker, corrected to its actual Bank summary; AR snapshot selection was nondeterministic for tied timestamps and now uses publication/request audit order; the tie fixture initially froze time before its own setup snapshot, correctly rejected by the unchanged stale-source guard and then corrected. An unapplied fixture first omitted its required non-reversal proof and correctly remained unproven; corrected fixture subsequently proved the review-only proposal and receipt guard. Browser attempts 01-04 exposed helper setup/header readiness and a legacy CSS selector collision; corrected before passing attempts 05-12. Earlier beyond-viewport full-page captures showed a Chromium fixed-layer artifact; authoritative browser11 uses a settled tall viewport and verifies main/sidebar separation. Normal viewport checks remained valid. No failed attempt is counted as PASS. Direct PowerShell execution was restricted; the owned reload used process-only ExecutionPolicy Bypass without changing global policy.

## Remaining acceptance limits

- BLOCKED_EVIDENCE: complete historical opening/application/Internal Reconciliation coverage and final company-wide balances. Accounting/SAP source owner must provide verifiable history; the UI preserves unknowns.
- BLOCKED_CONTRACT: drawn DownPayment and unsupported complex credit/tax/FX/cancellation variants. The existing quarantine remains; no positive settlement fabricated.
- BLOCKED_CONFIGURATION: thirteen real active authorized sources and their business acceptance; only SMA Testing is currently configured.
- NOT_RUN: 15,000-invoice/thirteen-company load benchmark, ten simultaneous native HTTP sessions, live SAP corrections/collection follow-up and a live AR attachment scanner end-to-end certification. No claim of PASS for these.

Use [delivery](phase-b-delivery.md), [manual](07-ar-green-premium-ui.md), [schema](12-snapshot-cutoff.md), [changed files](../../../faros-v2/ar-reconciliation/evidence/phase-b/changed-files.json) and preserved Phase A evidence for handover. No further scope approval is needed for already delivered Phase B implementation; Production and financial business acceptance remain separate.
