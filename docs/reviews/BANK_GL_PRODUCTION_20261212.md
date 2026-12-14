# GL opening evidence for enabled SMA Production - precode scope

User asks to repair missing GL balances for SMA/source2/Production at10Dec2026; bank statements approved4accounts. Audit identifies hardcoded Testing-only guard in BankGlOpeningEvidence.authorize, left behind after central SapPolicy Production read-only switch was enabled explicitly on10Dec. No replacement of evidence with bank balance or zero. Scope: reuse central enabled-environment policy and original independent bank.match.view/sap.sync.execute permissions at request/execution/publication; clear source-aware UI; focused negatives; fetch authorized read-only SAP bank opening evidence through existing worker and verify all4account GL/date/source provenance. No business SAP writes or financial matching/approval mutation, no schema/migration/phase change.

Owned planned: BankGlOpeningEvidence one guard; controller safe source-aware errors; bank-gl-opening Blade guidance; focused tests/helpers/docs. Preserve dirty AR/AP/SAP/Bank latency/party/parsing work. Acceptance: default-off Production still denied; explicitly enabled active tested mapped company/source can prepare true source-scoped GL opening and history, worker rechecks kill switch/permissions/sourceversion;4account Dec10comparison uses signed proof not bank totals; partial/failed stays NULL with action. Existing snapshot immutable, no mixed namespaces, no inline heavy work or fake100%. Rollback owned contextual hunks only; retain signed proof/archive/audits/queue/source/finance history; revert supported environment behavior only with central switch authority, never silently disable the already-authorized Production integration.


Operational scope extension before execution: existing managed SAP worker1684 holds unrelated reserved SyncSapPeriod job217 and reports unresponsive telemetry; do not force kill/restart/drain/delete/retry that sync. Authorized GL request queued normally as job223/runa425f4b9. Execute only that exact persisted actor4/snapshot/source/run through the original BankGlOpeningEvidence service in a transient CLI process; original850s per-snapshot execution lock and state/audit/permissions/switch/source checks prevent concurrent duplicate collection. Preserve ordinary queued job; original managed worker will observe terminal/completed state when it reaches it. No second general SAP queue consumer, no queue rename or financial job manipulation. Resume bounded original collector slices for this run only, stopping on failed/changed state. This is read-only source sidecar preparation, not financial approval.

Actual authorized run failed RECON_SNAPSHOT_MEMORY_BUDGET before SAP read: readFinancial retains all annual GL rows although collector only consumes context and independently streams raw row hashes. Extend ownership SnapshotEvidence readIntegrity (full canonical ordered source+row hash/sourceversion/signature verification with no retained objects; same bounded per-row memory guards, no increased limits), and BankBalanceOverview progress guidance. Verify ordinary financial projections still reject configured budget; streamed verifier authenticates entire publication rather than trusting publishedContext only. Preserve first failed run/audit, create new ordinary request after fix.

Final actual strict comparison correctly blocked4new native journals posted12Dec, zero changed/missing among21228old rows. User comparison is10Dec. Before coding explicit date-bound proof: request optional verifiedThrough defaultfullsnapshotend; sign target in request event/state; collector compares every source and native journal through target, still reads all later journals for reverse native anchor; existing completed signed checkpoint/archive may be resumed, and filtered actual prefix recomputed from authenticated encrypted archive. Add signed period_verified_through to proof, enforce requested date<=proven bound in opening/closing/overview; no full12Dec claim or score/approval changes. Date10validates unchanged original prefix; date12 remains blocked until sync includes4newrows. Ownership extends collector and opening Blade target/date tests; preserve both failed attempts, alloriginalsnapshots anduniquequeuedjob.

Before final publication: make historical proof cutoff equal10Dec and store original snapshot_cutoff12Dec separately. This preserves truthful semantics and causes pre-fix readers (which require cutoff=snapshot end) to fail closed on partial proofs after rollback. Keep prior signed partial attempt1d6 immutable, reissue ordinary signed exact-date request and republish corrected proof via existing checkpoint, never edit signed artifacts in place. New reader validates both snapshot date identity and proof comparison date; old full proofs remain compatible.

Before final retry fix: exact transient execution can leave an older ordinary queued GL job while retry creates a new signed run. Original ShouldBeUnique key snapshot-only can suppress that new retry for14400s. Change uniqueId to include runId; request state lock still prevents duplicate active snapshot requests, per-snapshot execution lock still prevents concurrent collection, obsolete job run guard preserves newest state. Retain old jobs/locks until normal handling/expiry, no queue purge. Add retry-distinct-key regression plus original duplicate-request test. Ownership extends PrepareBankGlOpening job only, constructor/queue unchanged.

## Delivered result

<!-- BANK_GL_PRODUCTION_PROVEN_20261212 -->
12 December 2026: repaired missing SMA/source2/Production GL balances for comparison date 10 December. Reused explicitly enabled central Production read-only policy; removed stale Testing-only sidecar gate without relaxing bank.match.view/sap.sync.execute or execution/publication checks. Full authenticated streaming snapshot verification avoids annual payload retention. Signed explicit historical target verifies unchanged original journal prefix; all later journals remain included in native reverse opening calculation. Full 12 December remains unproven: 4 new SAP journals dated 12 December, no changed/missing old rows. Never bypassed full-period drift rejection.

Actual final run 00cf0f54-b0fd-45dd-91d0-b72f8c0e95b2 completed: 21,232 source journals examined, 4/4 accounts have GL and same-date differences at 10 December; authenticated signed audit and unchanged snapshot hash. Bank Rp572,578,808.41; GL Rp572,583,808.41; bank minus GL -Rp5,000. Individual differences remain visible and are not a completed reconciliation. Proof cutoff=10 December, snapshot_cutoff=12 December; later date blocked for all four, old readers fail closed. Retry uniqueness is per signed run; snapshot request/execution locks and stale-run guard retained.

30 unique latest focused tests / 211 assertions PASS; evidence XML and latest-case merge retained, no business UAT claim. Screenshot is an actual authorized rendered component captured statically, not a logged-in browser. Scope: Bank-to-GL, opening sidecar, snapshot authentication and SAP collector; no unrelated menu sweep. No migration/schema/phase/role/settings/financial approval/SAP business writes. Existing unrelated SAP worker sync continued independently; no forced stop, duplicate general worker or queue purge. 13 financial/source/security table fingerprints unchanged; independent sap_sync_runs changed. Review files, operations, precise ownership/rollback and evidence: docs/reviews/BANK_GL_PRODUCTION_20261212.md. Canonical UAT unchanged. Refresh Bank-to-GL with SMA/source2 and comparison date10Dec; no upload needed. For12Dec refresh SAP snapshot first and prepare evidence for that date.
<!-- /BANK_GL_PRODUCTION_PROVEN_20261212 -->


## Exact owned implementation files

- `faros-app/app/Services/Reconciliation/BankGlOpeningEvidence.php`
- `faros-app/app/Services/Reconciliation/SnapshotEvidence.php`
- `faros-app/app/Services/Reconciliation/BankBalanceOverview.php`
- `faros-app/app/Services/Sap/SapBankOpeningCollector.php`
- `faros-app/app/Http/Controllers/BankReconciliationController.php`
- `faros-app/resources/views/workspace/pages/bank-gl-opening.blade.php`
- `faros-app/app/Jobs/PrepareBankGlOpening.php`
- `faros-app/tests/Feature/BankGlOpeningEvidenceTest.php`
- `faros-app/tests/Feature/BankBalanceOverviewTest.php`

Supporting CLI-only helpers: scripts/bank-gl-production.php, bank-gl-production-execute.php, bank-gl-production-drift.php, bank-gl-production-state.php, bank-gl-production-screenshot.py and bank-gl-production-delivery.py. They target the authorized local source/snapshot and do not expose a public endpoint. Documentation: this review, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG, architecture/BANK_GL_OPENING_EVIDENCE and guides/BANK_GL_ANALYSIS. No table changes: physical ERD unchanged.

## Evidence and focused tests

`../evidence/bank-gl-production/2026-12-12/`: final verify.json, request.json, execution-progress.json, drift-diagnostic.json, tests-summary.json and original six JUnit runs, preservation-comparison.json, file-manifest.json, owned-contextual.patch, actual-gl-balances.png and screenshot-provenance.json. Failed first memory attempt and full-period drift attempt remain separately preserved. Final signed run replaces neither old snapshot nor audit history.

Tests cover Production enabled/default-off/rechecked gates, real authorization, immutable namespace/hash, streaming versus regular financial memory budget, native/future journals and checkpoint integrity, source drift/duplicates, explicit target and signed-date tampering, unavailable/progress/failed NULL states, older-date proof blocking later dates, retry uniqueness and stale job protection. 30 latest unique cases pass, 211 assertions. This does not certify live multiuser browser or unrelated AR/AP/Working Capital workflows.

## Source relationship and provenance

```mermaid
flowchart LR
 A[Authorized company and SAP source] --> S[Immutable authenticated snapshot]
 S --> Q[Signed exact-date request and unique run]
 Q --> C[GET native balance and journal archive]
 C --> P[Encrypted signed historical proof]
 S --> P
 P --> G[Opening plus authenticated movements through 10 Dec]
 B[Approved same-date statement] --> V[Bank-to-GL overview]
 G --> V
```

Snapshot3841020c-a775-4abe-8b85-5a780a12f9fe hash26a23c77bdedd9ce65153d4fafa6c4b05e07a0dca08c6656ada88286a3b970c6 unchanged. No replacing GL with statement balances. Reconciliation worker15848 healthy; unrelated SAP worker6412 active. Exact authorized GL service executed via transient bounded CLI under original snapshot lock because ordinary SAP worker was processing another sync. Ordinary stale GL queue item225 retained for idempotent normal handling; no queue deletion or unrelated sync retry. Current normal worker need not be stopped to see already-published10Dec proof.

## User operation and limitations

Open Rekonsiliasi Bank > Bank-to-GL, select SMA / SAP SMA Production, compare10December, refresh Ctrl+F5. All four GL rows and difference should be present. No statement re-upload/approval needed. For12December sync a new snapshot containing the four added12Dec journals, then request GL evidence for12Dec. A historical proof is never widened automatically. Net -Rp5,000 does not conceal individual account differences of +150m,0,-300.005m,+150m; investigate through existing daily Bank-to-GL source detail. No balancing journal was created.

## Rollback

Use owned-contextual.patch and preimages as review aids; reverse only this task's hunks and preserve concurrent edits. Never whole-file restore dirty shared services/controller, delete snapshot/audit/archive/queued jobs or rewrite balances. Preserve partial-proof date bound; final cutoff10/snapshot_cutoff12 deliberately causes older readers to reject this proof rather than certify12Dec. Keep signed historical artifacts immutable. Any worker code reload must use existing cooperative lifecycle after its active unrelated job, not a forced kill. User request is a repair within current gate, not a new phase approval.
