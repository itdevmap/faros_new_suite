# Closing company-switch performance — 23 December 2026

User-authorized maintenance of Closing company/global-source switching across every active company; no phase or UAT advancement. Final actual authenticated native HTTP/browser verification on prepared November2026 Production scopes: SMA/PMI/MAP global switches2.534–3.214seconds; exact-source switches2.400–3.333seconds; transaction detail1.730–2.126seconds. Timers start before actual Apply Global submit and stop when the verified report is rendered. A fast302/202 is not reported as a ready financial result. PTI, explicitly deferred by the user, has no active source; its unavailable state renders1.219seconds without an infinite preparation indicator. All-company selection preserves PTI and correctly refuses an invented all-scope total.

## Causes and implemented repair

The loopback /up endpoint repeatedly returned0bytes/timeouts of5–8seconds independently of Closing. Legacy artisan serve restarted its web child immediately after .env changes at14:57:47 and15:39:09WIB; old socket ownership remained under an absent web process. Cooperative dashboard/display/SAP worker drain released the socket and restored HTTP. Recurrence after the second configuration change confirms the reload connection failure; the exact inherited handle origin was not traced. After all three workers/supervisors drained normally, the precisely verified legacy web parent26504 and child28904 were replaced with detached PHP web27220 using the established FAROS launcher approach, on the same8871URL, without the automatic reload wrapper. No worker tree kill, queue/cache purge, financial mutation or memory/pool increase occurred. Original sessions/database/source state remain.

Closing's original-integrity cache previously scanned every raw storage row even when an authenticated original was unchanged. ClosingPublicationIntegrity now binds its first full canonical authentication to fresh snapshot/run/source/audit/key/reader/runtime metadata and the existing parent-derived append-only generation fence, including MAX+COUNT and storage mutations. A generation alone never proves content. Every noncash row participates; unsigned appends, malformed child namespaces, storage transitions and source changes invalidate reuse. A missing generation contract keeps raw identity scans; missing immutable/audit guards keeps canonical full reading. New publications still receive full original authentication. No source evidence or validation check is bypassed.

ClosingDisplay READY report retention changes900 to14400seconds, matching the existing CF projection lifetime. Fresh authorization and exact dependency versions still precede every cache read, so relevant publications/configuration/source/row/permission changes invalidate immediately. Nonreport900seconds and failure60seconds remain. This reduces repeated history preparation when returning to companies after15minutes.

A further native source-repeat observation took7.027seconds: context.update alone4.701seconds/4.600seconds SQL, followed by report1.524seconds. Its synchronous positive workspace audit waited for the actor lock used during publication. Only operational changes returning to Closing now persist an encrypted durable RecordClosingSourceAudit receipt on the existing database/display queue before session application/redirect. The original workspace/source_context.changed action, actor/company/request ID, observed time and context checksum are retained in the canonical signed stream. Authenticated idempotent replay and normal retry/failed-job retention prevent silent loss or duplication; later revocation cannot erase an earlier event. Other menus and all rejections retain synchronous auditing. A controlled unchanged actor row lock now allows the real POST to return302 in0.394seconds while the lock remains held, with its eventual audit authenticated.

```mermaid
flowchart LR
 Apply[Global company apply] --> Scope[Fresh source and company authorization]
 Scope --> Receipt[Durable encrypted existing-queue audit receipt]
 Receipt --> Redirect[Session and redirect]
 Redirect --> Version[Fresh exact report version]
 Version --> Ready[Encrypted verified prepared report]
 Version -->|missing or changed| Worker[Existing bounded display worker]
 Worker --> Original[Full original proof or exact unchanged proof fence]
 Original --> Ready
 Receipt --> Audit[Canonical signed workspace event]
```

## Evidence and focused impact

155 current backend cases/1093 assertions pass; 39 unique final native browser checks pass, plus the controlled held-actor HTTP proof. All 34 selected real read/context events authenticate. Tests cover source/permission/currency/cutoff isolation, raw-vs-fenced proof fallback, parent namespace, storage mutation and late-commit COUNT, complete original verification, CF/P&L/Trend arithmetic and detail parity, report expiry, encrypted durable receipts/replay, invalid actions/fields, revocation and synchronous other-menu/rejection behavior. Final source identities remain unchanged and42 local/testing migrations are retained; no schema/ERD migration is owned. Screenshots browser-stable.png and browser-missing-source-final.png were visually reviewed with the Green Premium design retained. No owned CSS/JS/Blade change.

The initial measurements are retained: global first preparations510.691seconds(SMA),408.520seconds(PMI) and21.172seconds(MAP); an early SMA repeat38.444seconds followed a new publication. Initial exact-source first preparations39.429/62.768/46.094seconds and the7.027second synchronous-audit repeat are not hidden. The initial related browser's PTI check mistakenly waited for an invisible JSON script to become visible; the corrected attached-state check passes without changing the product. Preparation of new/changed/expired data, arbitrary traffic and host scheduling are outside the measured prepared-scope five-second result. Cached output is never relabelled as an official SAP report match.

A concurrent P&L task changed closing.php/ClosingPnlNamePolicy at15:34:10 and private deployment settings at15:39:09. Its changes are preserved. An owned long-lived diagnostic observer with pre-change config produced obsolete versions and was stopped after exact PID/command verification; fresh-process observations replace it, while original observations remain. Workers were cooperatively refreshed to current code/config. The final regression includes the concurrent policy's newly added cases. During regression the host's existing memory guard temporarily paused read-worker starts; ten access receipts remained durable in jobs. Once test memory was released, all34 audits authenticated. No memory guard was disabled or enlarged.

## Manual, ownership and rollback

Open http://127.0.0.1:8871/closing, choose an available company and operational source, then Apply Global. Prepared company scopes now render in the timings above. A source/config/publication change still requires legitimate verification; PTI and other missing/ambiguous sources show explicit blockers. Do not include PTI silently, invent balances, classify unknown CF or claim intercompany elimination. Finance/official report acceptance remains separate.

Owned runtime hunks: ClosingPublicationIntegrity.php, ClosingDisplay.php and Closing-only positive-audit block in GlobalSourceController.php; new RecordClosingSourceAudit.php; focused ClosingReportTest/ClosingDisplayTest additions; own marked guide/architecture block, review and diagnostics. All other dirty changes, concurrent P&L defaults/name policy, prior source/controller/view logic and sealed evidence are preserved. See protected-work/foreign-current/prior-evidence artifacts and owned.patch. Prior sealed evidence569 artifact hashes remain identical.

Rollback only owned.patch in reverse with whitespace tolerance; never restore full preimages over shared work. Keep RecordClosingSourceAudit available until every previously persisted receipt/retry has been processed, and retain its signed events, all source/generation history and existing schema. No down migration, source reset or audit deletion. Keep the stable detached web launcher behavior; do not restore the legacy automatic reload wrapper. Handover is appended as bytes with its prior prefix verified. Evidence here is engineering verification, not Finance approval or official SAP reconciliation.
