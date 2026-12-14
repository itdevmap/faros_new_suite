# 11 — Regression and safety verification ledger

<!-- PERFORMANCE_BC_FINAL -->
**Status terbaru — 13 Desember 2026: Phase A/B/C selesai untuk perbaikan lokal yang diotorisasi melalui ‘jalankan semua phase’.** Deployment server Production tetap terpisah. Bagian Phase A di bawah dipertahankan sebagai catatan historis, bukan status pekerjaan terkini.

Hasil final: 284 automated tests / 2277 assertions, 32 native browser checks dan 6 scale checks PASS. Bukti utama: [ringkasan mesin](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json), [hasil performa](10-performance-test-results.md), [regresi](11-regression-test-results.md), [manual](../../guides/FAROS_PERFORMANCE_AND_WORKERS.md), [arsitektur/ERD](../../architecture/FAROS_PERFORMANCE_RUNTIME.md). Technical Testing bukan business UAT/live SAP certification.

Final automated result **284unique tests / 2277assertions PASS**,0failed/0skipped, from31focused suites run sequentially with direct PHP512MiB and per-suite JUnit/logs;32native browser checks and6scale checks PASS. Counts deduplicate classname+testname; repeated earlier runs are not added. [Suite evidence](../../evidence/faros-v2-performance/2026-12-12/implementation/regression-final/progress.json), [machine summary](../../evidence/faros-v2-performance/2026-12-12/implementation/verification-summary.json).

| Requested test | Result in tested scope | Evidence / qualification |
| --- | --- | --- |
| TEST01ready/no rematching |PASS |30actual reads,0raw/finance mutation; exact hashes; BankGlAnalysis negative |
| TEST02background usable |PASS |Native pending/controls/GET refresh; no blocking shell |
| TEST03actual queue consumption |PASS |Real database worker consumes unique job and writes signed display audit |
| TEST04failure/retry |PASS |Revoke own fixture grant→failedjob;restore→retry exactUUID→ready;finance unchanged |
| TEST05multiple users |PASS,2sessions |Independent browser contexts/concurrent200;not5/10-user capacity |
| TEST06 13companies/60accounts |PASS,synthetic |60real readers/source/statement/GL checks;identities retired |
| TEST07thousands bank rows |PASS,synthetic |15002canonical rows;250perbenchmarkaccount;not15000inoneaccount |
| TEST08unavailable SAP |PASS,fake transport |Transient503/source change and bounded adaptive/atomic failure tests;no liveoutage |
| TEST09large DB query |PASS |Existing245366snapshotrows/34268selected;coveringEXPLAIN,digest,30reads |
| TEST10repeatedfilter/paging |PASS |30scale paging reads;native duplicate/stale/hidden/detach/limit cases |
| TEST11partial/manual |PASS |BankPhase06/MultipleAllocation/ManualCandidate guards;capacity/hold/reject preserved |
| TEST12approved/finalized |PASS |12table full-row equality;approved retry/immutable snapshot negatives |
| TEST13crossmodule |PASS,focused |Executed classes listed in machine summary;nofullsweep/businessUAT |
| TEST14restart/recovery |PASS,local/isolated |Native childrecycle/crash/circuit/locks;lease>1200s/rollback/ownerloss;idleactualreload;rebootNOT_RUN |
| TEST15unique processing |PASS,tested scopes |Shared actor scope key/sourceversion distinction,actualonejob,duplicate lock and oldowner noack |

New negative coverage: foreign row insert cannot hide behind digest, immutable update refusal, failure clears scope, source mutation invalidates cloned publication memo, savepoint rollback cannot retain digest, permission revoked after caching denied, no synchronous raw build, tampered signatures/current source/cutoff fail closed, queue lease oldowner cannot release/delete successor. No runtime grants/security gates bypassed.

Earlier failures/partial runs retained as display-reuse.xml, interrupted-own-test.json/supervisor-display.xml, browser/attempt-01 andattempt-03, plus regression-interrupted.json/zero-byte partial JUnit. Wrapper process exit cause was not conclusively captured; the exact test passed direct PHP512MiB. Fatal-hook completed-request retention was independently fixed and WeakReference-tested; owner loss now fences business/failure SQL before execution. Per-suite evidence retains final complete results. Attempt02 passed earlier22checks; latest32supersedes it. Timestamp and nested-commit defects were corrected and affected tests rerun. Native desktop/mobile screenshots inspected; mint UI/nooverflow/noJSerrors. Canonical businessUAT unchanged. Production/reboot/Linuxharddeadline certification remains NOT_RUN.

<!-- /PERFORMANCE_BC_FINAL -->

## Arsip Phase A — sebelum approval implementasi

Phase A status: **no runtime fix applied; implementation regression NOT_RUN**. Existing technical test files are available, but historical passes are not new results. No business UAT IDs/revision changed.

| Requested case | Status | Concrete Phase C check |
|---|---|---|
| TEST01ready page/no rematching | BASELINE_OBSERVED | Two ready local controller reads; no SAP HTTP; add assertion no MatchBankAccount/request and no finance delta |
| TEST02usable during background work | NOT_RUN | Native page pending + usable filters/navigation, no spinner indefinite |
| TEST03worker consumes dispatched job | NOT_RUN | Actual database queue reservation→existing handler→ready proof; heartbeat/UUID/timing, not Queue::fake only |
| TEST04failure/retry no duplicate allocation | NOT_RUN | Scoped display/matching retries, signatures/capacity/idempotency/finance hash retained |
| TEST05multiple users | NOT_RUN | Independent browser sessions; unique job and scope isolation; same-session contention behavior |
| TEST06 13companies/60+accounts | NOT_RUN | Dedicated synthetic Testing fixture; no fake actual SAP pass |
| TEST07thousandsbankrows | NOT_RUN | Generated signed valid statement fixture, pagination/budget/throughput |
| TEST08slow/unavailableSAP | NOT_RUN | Fake transport delayed/429/503/timeout; GET-only/retry bounds/no partial publication |
| TEST09largeDB | BASELINE_OBSERVED |245366snapshotrows/34268selected; EXPLAIN and timed scan; afterfix load benchmark still needed |
| TEST10filter/paging repetition | NOT_RUN | Native browser,debounce,abort stale responses,bounded GETcounts,source guards |
| TEST11partial/manualmatching | NOT_RUN | Shared current residual/hold/reject/partial capacity unchanged |
| TEST12approved/finalized | NOT_RUN | Exact allocation/case/snapshot hashes before/after and retry; no silent mutation |
| TEST13crossmodule regression | NOT_RUN | Focused matrix08; Bank/AR/AP/OCR/SAP/WC/Snapshot dependencies |
| TEST14restart/recovery | NOT_RUN | Own isolated worker cooperative stop/recycle/crash/recovery; no live interruption |
| TEST15unique scope processing | CODE_REVIEW_ONLY | Existing locks/idempotency reviewed; prove concurrency/sourceversion/releaseowner negatives |

Candidate focused suites: BankGlAnalysisTest,BankGlAsyncDisplayTest,BankBalanceOverviewTest,BankWorkspaceSummaryTest,BankScopedSourceReadTest,BankGlOpeningEvidenceTest,SapBankGlTest,SapProductionTest,SapAdaptivePaginationTest,SapWorkerControlTest,SapRuntimeHeartbeatTest,SapWorkerMemoryTest,SessionRecoveryTest plus Bank capacity/approval/manual/partial tests. Add meaningful transaction-lifetime/new-row/source/code/revocation/invalidsignature tests for B1/B2; do not mirror implementation with trivial tests.

Actual Phase A checks: new diagnostic helper lintPASS; runtime snapshot and Http::assertNothingSent completed; exact controller profile completed; old diagnostic scan/plan results preserved; migration status34Ran. Markdown deliverable/link checks and runtime manifest comparison recorded in completion evidence. First host inventory had inaccessible process StartTime and was retained as partial; corrected inventory does not claim inaccessible metadata. Detailed MySQL lock views unavailable; no grants changed to make the test pass.

No browser screenshots captured because UI unchanged. Before/after desktop/mobile screenshots and JS/network assertions become mandatory for B4/B5UI changes. No automated full application suite or destructive recovery executed in Phase A.
