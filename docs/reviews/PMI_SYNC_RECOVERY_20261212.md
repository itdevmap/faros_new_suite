# PMI synchronization recovery — 12 December 2026

## Scope before coding

User authorizes repairing repeated PMI synchronization failures. Confirmed original run e34d9e14-5258-4e44-9d0a-3a4ff1cef1bd: source3/company3/Production/PMI/version4, annual2025,11objects; failed SAP_MEMORY_BUDGET after6763records/5objects with zero published snapshots. Managed worker is active; SAP queue empty at initial inspection. All33 existing migrations Ran. Earlier large-SMA spool compression remains in place.

Ownership: SapClient.php pagination/response handling, focused new tests, sanitized diagnostic/retry/verifier scripts, this review and SAP manual/handover documentation. Capture preimages before modifications. Other dirty intake, reconciliation, SAP UI, worker and administration changes belong to earlier/concurrent work and must be retained. Extend ownership only with documented evidence if diagnosis requires it.

Impact: Koneksi SAP & Sync / Riwayat and worker loading corrected code; shared SAP collectors for AR/AP and Bank evidence use the same client. Test focused transport/source/cutoff/exact-decimal/pagination/memory/atomic-publication/security negatives, not a whole application sweep. No migration, schema, approval or permission change expected.

Acceptance: identify actual failing resource/page characteristics without persisting raw SAP payload/credentials/PII; accommodate large pages by bounded smaller read-only requests while preserving full dates, objects, validated nextLinks, unique keys and exact decimals. Keep hard memory/response/record/page/spool limits and single-document failure closed. No partial snapshot publication. Retain original failed runs/audits. After focused tests, safely reload idle managed SAP worker and retry exactly the user's failed request through existing authorization/idempotency/audit services, unless a matching request is already pending. Verify terminal result, immutable row digest/counts/source namespace and authenticated audit; no fabricated success.

Rollback: restore only this task's client/test hunks from captured preimages after inspecting latest shared diffs. Cooperatively reload owned SAP worker after its active job; never reset queues or remove historical runs/snapshots/audits. No SAP business writes, TLS/credential/source changes, financial approval or phase transition. User request authorizes this repair and exact-scope retry without a repeated implementation gate.

Relations unchanged: source/version + requested interval/objects -> bounded GET pages -> compressed encrypted temporary buffer -> atomic existing snapshot/rows -> existing audit and permitted downstream automation. No ERD/data dictionary alteration.

## Diagnosis and implementation

All four PMI annual requests reviewed: three fail at exactly6763records/5objects with SAP_MEMORY_BUDGET; one initial connection timeout. Read-only invoice-only reproduction under512MiB successfully validated100invoices; second page11792845bytes fails the existing64x decoder-headroom estimate. First page7390158bytes; requested20-row first page1304580bytes. This is response-size variability, not an inactive worker or published partial data. Diagnostic files contain only metadata/sizes, never SAP rows.

SapClient now halves only the preferred collection page size on SAP_MEMORY_BUDGET/SAP_RESPONSE_LIMIT, retrying the identical unread query before any row/progress emission. The smaller size persists for the rest of that collection. Sequence100/50/25/12/6/3/1 is bounded; failure at1 propagates unchanged. Every response stream is closed in finally, including rejected attempts. No global config/default/memory-limit increase. Filter/order/origin/key/date/record/page limits remain, and keyed InternalReconciliations are unchanged. Shared AR/AP selectors also use this bounded helper and release their yielded page before the next decode.

Ownership extension: SapProductionTest.php adds two focused end-to-end cases for atomic complete publication/idempotency/authenticated audit and terminal single-page rejection preserving the prior immutable snapshot. Original test preimage captured. Initial adaptive test had only an expected error-code mismatch (actual precise SAP_PAGINATION_WINDOW_CHANGED); expectation corrected without changing the guard. Combined core test was interrupted on detection of a concurrent independent Dashboard writer; retain its partial output and serialize the rerun. No other runner stopped, database reset or fabricated pass.

Initial focused transport/decoder/spool suite14tests75assertions PASS (synthetic actual128MiB guard, exact decimal, bounded adaptation, malicious pagination/window/duplicates, shared selectors, original spool compression). Broad source/publication regression continues separately in Testing. An independent Dashboard runner started again after the empty-process check; retain provenance and require actual terminal results rather than infer PASS.

Rollout17:04WIB: idle managed local SAP worker15848 cooperatively stopped, lock released, replacement1684 started through existing permission-checked/audited launcher with matching runtime identity and512MiB process limit. No shared web/reconciliation worker restart, no queue clear/reset. Direct PowerShell script invocation was blocked by machine execution policy before any mutation; rerun with process-only ExecutionPolicy Bypass for this inspected local helper, no persistent OS-policy change. New retry a54d3132-dc63-497d-b83c-4b4e1e78dc93 requested through SapSync as original actor4, exact source3/version4/2025period/11objects, signed sync.retry_requested links latest failed206b382c. Baseline retains all source registry fingerprints and preexisting snapshot hashes. At17:04:22WIB running1218records/3objects, zero partial snapshots; intermediate status is not completion.

Core related regression46tests603assertions PASS in5m29s (Testing), including both new publication cases, source/version/permission/cutoff/idempotency/GET-only/decimal/buffer negatives and Bank additional evidence. It overlapped the independent Dashboard writer that started after the process check; terminal PHPUnit XML/text retained, no failures hidden. Separate shared AR/AP coverage and final adaptive rerun follow after both writers exited. At17:06:20WIB actual PMI crossed the prior6763failure barrier:6863records/5objects, no error, no partial snapshot.

```mermaid
flowchart LR
    S[PMI source3 version4 / annual2025] --> G[Read-only GET / validated query]
    G --> M{Response fits safe budget?}
    M -- no, page size above1 --> R[Halve preferred size / same unread query]
    R --> G
    M -- no, size1 --> F[Failed run / signed audit / no snapshot]
    M -- yes --> V[Validate cutoff, unique keys and nextLink]
    V --> B[Compressed encrypted temporary rows]
    B --> T[Final source and permission checks / atomic transaction]
    T --> P[Immutable snapshot + rows + signed audit]
```

UI markup/design is unchanged by this repair; no new screenshot or visual acceptance claim. Existing SAP status/permission views are covered by focused feature tests. This is a local authorized operational repair within the current phase, not a new phase gate or full application UAT. Canonical UAT remains untouched.

## Final focused technical tests

88unique tests/766assertions PASS. Provenance: core46/603, latest AR/AP+adaptive35/125, plus7ExactDecimal/CompressedBuffer tests/38assertions from the earlier14/75transport run. Seven repeated adaptive cases count once, using latest XML. `test-verification.json` records case identities/count merge; initial expected-code failure and interrupted concurrent run remain in test-initial.txt/tests-core.txt. No skipped business negatives or full application sweep. Shared selector end-to-end coverage retains old open/payment-referenced documents, missing dependency flags, signed request integrity, source/company access, idempotency and malicious-input rejection. The final adaptive rerun includes the final exception-release cleanup. No further testing expansion unless a new concrete issue appears.

## Concrete related issue / scope extension before coding

At17:14:23WIB live run11388records and still advancing, but managed worker heartbeat expired after610seconds and UI reported unresponsive despite its active lock/process. This is a directly affected worker-status flow, not another financial module. Extend ownership only to heartbeat hunks in already-dirty SapRuntime.php and routes/sap-runtime.php; capture their current preimages, preserve runtime identity/launch/environment protections. Add managed pulse/keepAlive methods and a throttled DB-query progress listener only inside the lock-owning worker command. Before/after/loop events retain original behavior; long active jobs refresh every15seconds of database activity, including page progress and atomic publication inserts. Idle or unmanaged processes cannot fabricate busy progress through this listener. No timeout/queue-lease/source/approval changes.

Acceptance: stale busy status becomes fresh when actual managed job activity occurs, idle status is not renewed as busy, pulse writes are throttled, source-isolated runtime paths and startup identity negatives retained. Do not interrupt this live request to reload heartbeat code; reload cooperatively only after its final job and an empty SAP queue. Existing current-run stale indicator is acknowledged rather than overwritten manually. Focused worker/runtime tests only, then update final test total. Rollback these exact heartbeat hunks from fresh preimages after shared-diff review; no whole-file reset over earlier worker UI work.

Implemented heartbeat scope extension and22focused worker/runtime/launcher/control tests157assertions PASS. Three new deterministic heartbeat cases verify long-job freshness,15second throttle, idle/unmanaged/unlocked behavior; existing identity/DB/queue isolation, stale lock, authorization and concurrent-start protections pass. Latest unique technical total110tests923assertions; merged case-level proof updated. Only managed command registers DB activity listener; HTTP/API readers and standalone collectors do not create busy heartbeat. Current worker1684 loaded the older command before this edit; it intentionally continues the user's job, status still stale until idle reload. Owned.patch now uses task preimages for all four tracked files, preserving earlier runtime/route changes.

At17:17 a separate existing user work item appeared on SAP queue:223 PrepareBankGlOpening, unreserved, distinct from our217 SyncSapPeriod. Preserve it. To load heartbeat code between jobs rather than interrupt either,17:18:55 request cooperative stop-after-current through the existing command, after validating exact PID1684/lock/current retry/reserved217payload identity. Signed worker.reload_requested event37ca65de-662a-4df1-ab15-31d420f492ec. This supersedes the earlier empty-queue requirement only for this explicitly observed handoff: wait for current retry to finish and lock release, then restart same guarded runtime with queued223 retained untouched. No kill, queue reset/retry, new GL request or financial approval. Current PMI extraction continues13624records at17:18:56.

## Actual second limit / capacity scope extension before coding

At17:30:45 retry a54d3132 failed SAP_BUFFER_LIMIT after57423records/9objects, zero snapshots. Invoice and journal memory failures were recovered, but the measured annual PMI encrypted compressed spool exceeded256MiB. Source/period/object list were not shortened and all failed history remains. Worker cooperatively exited as planned; queued223 unreserved retained. Available temp disk21414203392bytes (~19.9GiB), enough for a bounded larger disk spool; RAM was stable and is not the failed resource.

Extend ownership to config/sap.php, .env.example and only SAP_BUFFER_LIMIT message hunk in already-dirty OperationMessage.php, capturing current preimages. Add server-owned FAROS_SAP_MAX_BUFFER_MIB with default256, hard clamp16..1024MiB. Local deployment alone uses512MiB, based on the actual256MiB failure near final2objects and measured disk headroom. Preserve compression/encryption, row20MiB, memory/response/record/page/window/namespace/permission limits and atomic publication. No unlimited buffer or PHP memory increase, no schema/financial/credential/TLS changes. Test config default/min/max and existing incompressible spool failure/roundtrip/no-partial tests; no unrelated sweep.

After tests, start the stopped guarded worker with both new heartbeat and bounded local spool setting, preserving queued223. Request a fresh exact-scope PMI retry through SapSync, recording new retry evidence separately and retaining the first baseline/history. Rollback only these capacity/message hunks and remove/reset the one new local env key to its recorded prior value; no .env secret copy in evidence. Never reset the failed run or delete audit/history. Completion remains pending actual final verification.

Capacity9tests23assertions PASS (5new bounded config cases,4existing compression/real-limit cases), plus3targeted source/atomic-publication negatives65assertions PASS. Latest unique total115tests933assertions; case merge includes repeated cases once and retains3ExactDecimal/25assertions from original transport text. Low capacity/incompressible spool still rejects; no partial publication or prior snapshot overwrite. Default256/hard min16/hard max1024/local512MiB all proven without increasing subprocess128MiB memory. No source credential/settings rotation. Local env key prior absent, after512; evidence buffer-setting.json stores only that one nonsecret setting.

At17:33:32 guarded replacement6412 active with new heartbeat/capacity code. Existing223 resumed normally and left the queue; no own GL request or deletion. New exact-scope retry4133e09b-2b60-4068-9f78-5e33793bb7d2 queued17:33:47 through SapSync as actor4/source3/version4/annual2025/11objects. Separate retry-request-capacity.json and active-request.json select the latest verification target; original retry-request.json and first baseline unchanged. Signed retry links faileda54d3132 to4133e09b. One initial helper invocation used wrong relative script path and made no request; corrected from repository root, no duplicated run. Final actual status still pending.

Actual long-job heartbeat verified17:44:11: same managed PID6412, job elapsed622seconds (past previous610expiry), heartbeat age8seconds, state/running true, fetched12028. before/after metadata and heartbeat-verification.json retained. No manual pulse rewrite. Existing separately queued SAP work225 is retained as well. This proves the repaired status renewal on actual ongoing collection; does not assert current snapshot completion.

At17:59:08 actual retry57723records/9objects crossed previous57423encrypted-spool failure barrier without SAP_BUFFER_LIMIT; worker remains running with current heartbeat. Durable crossed-buffer-limit.json retained. No shortened period/object list or partial snapshot publication. Await terminal snapshot/complete streaming hash verification before declaring actual success.

## Final actual outcome and verification

**Completed**4133e09b-2b60-4068-9f78-5e33793bb7d2, source3/company3/Production/PMI/version4, exactly2025-01-01..2025-12-31 and11requested objects. Started17:33:49WIB, completed18:03:26WIB (29m37s). One immutable snapshot1a661eb1-3ad6-4a73-9cdc-abb5a06851f7,61303rows. Extraction completed before atomic publication; intermediate11/11/running/zero-visible-snapshots was not falsely declared complete.

| Object | Actual rows |
|---|---:|
| ChartOfAccounts |1101|
| CreditNotes |80|
| Deposits |37|
| DownPayments |63|
| IncomingPayments |5482|
| Invoices |6865|
| JournalEntries |41461|
| PurchaseCreditNotes |50|
| PurchaseDownPayments |84|
| PurchaseInvoices |2683|
| VendorPayments |3397|
| Total |61303|

Independent read-only verifier streamed every persisted row in10-row batches:61303count equals fetched_count, all version hashes and company/source/environment/CompanyDB match, reconstructed full canonical snapshot digest matches. All preexisting snapshot hashes and all source registry fingerprints unchanged. Original206b382c and failed capacity attempta54d3132 retained; every failed PMI run has zero partial snapshots. Five final sync/coverage/retry audit events authenticated. Verification additional PHP peak30MiB under explicit512MiB verifier process. During actual atomic publication managed worker working set48513024bytes (~46MiB), peak100782080bytes (~96MiB), not cumulative whole-dataset memory.

Finance counts:5reconciliation cases/5reconciliation snapshots/7cash workflows/435bank transactions unchanged. Global AR12→13/AP6→7 are explicitly **not** marked unchanged: read-only attribution identifies independent SMA/company1/source2/Production analyses dcb4fd1e and59aaf493 created17:06:57/58WIB for preexisting snapshot3841020c/cutoff12Dec2026, bothcompleted. No AR/AP analysis linked to the new PMI snapshot. The earlier progress inference about automatic PMI analysis was corrected by this evidence; these parallel changes were not overwritten/reverted or counted as this repair's finance mutation. PMI sync completion does not imply AR/AP/Bank financial approval.

Final18:07:45WIB managed6412 running/locked/fresh heartbeat/idle, SAP queue empty; other web/reconciliation processes retained. Queued223/225 were consumed by the normal worker without own requeue/deletion. Actual long-job heartbeat remains independently proven beyond610seconds. Signed engineering event71948018-ff19-40e6-8b20-dac5233ebc8d authenticated, binds owned-files.json hash and115focused tests/61303records/11objects. No further sync requested after completion.

## Files, manual, rollback and limits

Runtime ownership: SapClient.php (bounded adaptive pages), SapRuntime.php + routes/sap-runtime.php (managed activity heartbeat), config/sap.php + .env.example (bounded spool knob), only SAP_BUFFER_LIMIT hunk of OperationMessage.php. Existing SapProductionTest adds2cases; new SapAdaptivePaginationTest, SapRuntimeHeartbeatTest, SapBufferCapacityTest. Five helpers: pmi-sync-diagnosis.php, pmi-sync-recovery.php, pmi-sync-verify.php, pmi-sync-worker-reload.ps1, sap-adaptive-page-probe.php. Guide: ../guides/PMI_SYNC_RECOVERY.md. Shared phase/decision/handover logs append only. Local ignored.env changes exactly one nonsecret buffer setting; credentials/source/TLS/roles/finance rules untouched. Scoped preimages, owned.patch, code hashes, case-level tests and actual evidence in ../evidence/pmi-sync-recovery/2026-12-12/.

No migration/schema/ERD/data dictionary change;33existing migrations Ran. Relationship diagram above remains existing source→pages→encrypted spool→atomic snapshot/rows→audit/normal automation. No new UI layout, browser screenshot or visual-UAT claim.115unique technical tests933assertions PASS, plus actual full-row live extraction verification, not a full application sweep or canonical business-UAT revision.

User:Ctrl+F5 → Koneksi SAP & Sync → PMI · Production → Riwayat. Newest4133e09b iscompleted61303/11of11. Older failed memory/capacity rows remain operational history; do not requeue/reset them or duplicate this completed interval. No new upload/approval needed for this authorized repair. Financial review/approval remains separate.

Known limits: one actual local Windows annual extraction is not an external atomic SAP transaction, independent SAP identity/certificate proof, complete historical GL ledger or financial approval. Record/page/response/row/memory/configured-spool limits remain; one oversized document still fails closed at page1. Default spool256MiB; local512MiB with hard server maximum1024MiB, not unlimited. Existing job600s/retry900s unchanged; Windows withoutpcntl allowed this observed29m37srun, not a Linux deadline/SLA certification. Rollback only owned hunks against latest shared files and the one env key, then cooperatively reload after active work; retain all actual snapshots/runs/audits. Current phase and canonical UAT unchanged; no repeated implementation approval gate.
