> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank-to-GL missing historical balance — delivery 22 November 2026

Implemented within existing phase, following BANK_GL_OPENING_SCOPE_20261122.md. No migration, SAP business write, financial posting, approval change or matching-engine rewrite. Read-only integration and private signed evidence were added; original snapshots are untouched.

Root cause: a period sync contains movements but cannot certify closing without opening evidence. Existing 366-day request guard also prevented solving this by requesting all history in one ordinary sync. Bank GL closing therefore correctly stayed unknown, but the integration had no way to obtain the missing opening.

Now new partial-period syncs with JournalEntries/COA and authorized bank scope automatically queue preparation. Old snapshots have **Ambil Saldo GL dari SAP** in Bank-to-GL. Worker uses confirmed local-currency native COA Balance, subtracts every later GL journal through the latest posting date (including future postings), and verifies native balances/max date unchanged. Current-period raw journal hashes must match the original immutable snapshot. When native local proof is unavailable, monthly first-journal history is the fallback. Completed proof and original compressed/encrypted rows are private and signed. Partial checkpoints never certify a balance.

## Actual SMA Testing result

Retained snapshot a34a0cf2-8453-4c0a-b5e9-405a15e29026, source1/version3, cutoff18November; statement1–31October. Successful preparation run26fe588d-9e8c-4ed7-b368-01c872968367 checked6610journals with native anchor and latest posting22November. It published separate bank-specific proof without changing snapshot coverage/content hash or AR/AP completeness.

| Account | Approved bank31October | Verified GL31October | Difference |
|---|---:|---:|---:|
| •5454 /1.1.1.14.12.01 | 64,154,337.38 | 64,154,337.38 | 0 |
| •2133 /1.1.1.14.12.08 | unknown | 7,183,970.27 | unknown |

GL total71,338,307.65. Available bank64,154,337.38 remains headline with1/2coverage. Difference headline0 is explicitly **Selisih rekening tersedia**, covering only the one account with both balances; whole-company difference remains null. Duplicate/shared COA is excluded from partial per-account pairs and counted once in full GL totals. Existing net0/gross9,723,934differences and36bank/62GL open allocation warnings remain; closing equality does not declare matching complete.

## Ownership and relationships

New: SapBankOpeningCollector, BankGlOpeningEvidence, PrepareBankGlOpening, Bank-to-GL opening partial/ES module, focused tests and guarded operational/evidence scripts. Shared owned hunks: SapClient targeted Balance/latest date GET; SapSync after-publication hook; BankReconciliation closing resolver; BankBalanceOverview proof/paired subtotal; BankReconciliationController request/status actions; two bank routes; operations-v3 module mount; analysis/overview includes. No AR/AP/Working Capital source implementation files owned. Guides, architecture/dictionary, CURRENT_PHASE, DECISION_LOG and HANDOVER_LOG updated.

Relationship/dictionary/security/retention: [BANK_GL_OPENING_EVIDENCE.md](../architecture/bank-gl-opening-evidence.md). User/Windows runtime guide: [BANK_GL_BALANCE_SYNC.md](../guides/bank-gl-balance-sync.md). Full owned paths/hashes and shared-file diffs are in evidence manifest; rollback owned hunks only after inspecting newer work, never whole-file restore shared routes/controller/docs. Private artifacts/audits remain auditable on rollback; no financial rollback needed.

## Focused verification and provenance

Canonical final counts and latest per-case evidence: docs/evidence/bank-gl-opening/2026-11-22/test-results.json. Final delivery suite22cases/166assertions, worker recovery3cases/26assertions (two repeated), sync hook/cache authority/SAP idempotency/write-policy4cases/77assertions. Initial fixture permission, selector, resume/actor test failures were corrected and retained in initial logs; no failed initial run counted as final pass. Technical results are not business UAT acceptance.

Native synthetic Testing browser10checks PASS: authorized preparation button, one POST after double click, disabled/queued state, live progress, SPA remount, completion refresh, safe changed-period error/retry, mobile overflow, no finance approval/case POST, no JS exception. Progress states were simulated, not accepted as source proof; separate backend tests prove cache alone cannot certify GL. One synthetic queued read job was retired with failure provenance without execution; QA grants/company and owned server/browser were retired. Browser screenshots are synthetic; actual-component.png is a labeled actual-data component preview, not an authenticated-browser claim. PHP lint passed; Node CLI unavailable, JavaScript was validated in Chrome.

Actual retained-source verification and private proof authentication passed; display verification made no SAP request. Before/after local finance/security unchanged:5cases/5snapshots/223allocations,10AR/4APanalysis runs, zero claims/settlements/tasks/plans/reports. Counts10/4 already existed at this task baseline; do not replace with older9/3notes. Schema33migrations/72tables, audit chains valid in local and isolated Testing. A separate Working Capital task was active; its files/results were not claimed or changed. Its unrelated test failures are outside this delivery.

## Runtime and limitations

Database queue sap, retry_after900; unique job, max100attempts, timeout580, slice90, execution lease850. Monthly checkpoints verify namespace/anchor/archive prefix before continuation. Fresh permissions/source version are checked again before publication. A stale worker state retains its original run; re-reservation resumes after lease expiry; terminal failures release only their lease owner. UI offers bounded polling, progress, safe error, retry and GET refresh; no successful timer or POST replay.

First owned live collector was stopped during GET-only history scanning to replace it with resumable bounded collection; exact queue failure was preserved. Its stale lease was recovered only after verifying the old process gone, replacement worker stopped and no successor lease. Subsequent worker replacements were cooperative, preserving checkpoints. Final managed SAP worker PID16432 is active; web and reconciliation services retained. No global queue/cache/session flush. Native method then completed successfully. Historical pilot checkpoints/archives remain private for provenance.

Native anchor requires stable balances/latest date and unchanged captured period. Changed period requires fresh sync; incomplete/over-limit/offline/foreign-currency-unproved/tampered inputs remain unknown. Existing limits are retained. Bank2 still needs an actual same-date approved statement before whole-company bank/difference can be complete. Bank-specific GL proof is not global ledger, AR/AP aging, budget approval, statutory close or verified Working Capital completion. Production and later phase gates unchanged. Canonical UAT checklist untouched.
