> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Session recovery — 22 November 2026

Fixed the plain423 `/context` failure shown by the user while preserving same-session serialization/source revision checks. Local logs show execution limit failure at10:42:31UTC/17:42:31WIB in PDO statement execution, followed by LockTimeouts10:42:56,10:43:11,10:43:26,10:43:41. All authenticated routes use120second leases and15second acquisition waits. Laravel's normal finally cannot run on PHP fatal/exit, leaving a lease until expiry; this explains the repeated post-failure session blockage. Exact slow SQL/route causing the original execution timeout was not captured by the sanitized trace; no claim that every performance cause is resolved.

[Laravel session blocking contract](https://laravel.com/framework/docs/session/config) and installed vendor StartSession/DatabaseLock code were inspected. The old global LockTimeout renderer also labeled unrelated cache contention as session failure and returned bare text before session/auth load. Premium source-navigation catch could then send the user to/context while its session was still blocked.

## Runtime change and relationships

New `RecoverableStartSession` replaces StartSession in the web middleware stack. Same configured atomic cache store, key prefix/table, owner condition, route lease120/wait15 retained. For database-backed locks only, a separately named PDO connection clones the exact existing database configuration in memory. This preserves interoperability with current leases while preventing fatal lease cleanup from being rolled back with an aborted financial transaction. Normal finally releases the owner lease; shutdown fallback covers PHP fatal/exit and frees a small reserved allocation before cleanup. It never force-unlocks another owner, clears cache/sessions or commits financial transactions. OS-kill/database-outage limits still rely on lease expiry.

During the recovered Dashboard journey, its default monitoring period was found to follow the last approved October statement instead of the latest November SAP source, yielding unavailable AR/AP after otherwise successful recovery. BankMatchingController now uses the existing authorized source defaultCutoff for Dashboard only when no period was explicitly supplied and enhanced AR/AP is enabled. Explicit dates and the Bank workspace still retain original behavior. A discriminating fixture uses an older bank statement and newer analyzed SAP cutoff; real default Dashboard now shows AR1881500251.94/AP277061257 after retry. This also closes the related default-entry gap from the prior Dashboard enhancement, without recalculating financial data or creating analysis runs.

Typed `SessionBusy` is raised only on session acquisition failure before session state/action execution. Expected busy responses are not logged as unexpected server errors. `BusyResponse` renders session-independent mint HTML or423JSON withRetry-After2/X-Faros-Session-Busy; no user/session/CSRF/dashboard dependency or cookie reset. Other uncaught cache lock timeouts are503RESOURCE_BUSY. JSON safe-retry flag is GET-only. Recovery JS retries GET at most3times, can pause/manual retry, and stores only a pathname-based attempt counter without query tokens. POST is never replayed. Premium navigation handles confirmed busy headers inline, preserves the prior page/form and restores controls rather than redirecting to/context.

```mermaid
flowchart LR
 R[Incoming same-session request] --> L[Existing owner-bound atomic session lease]
 L -->|acquired| S[Load original session/auth/source guards]
 S --> F[Existing application/financial transaction]
 F --> N[Normal finally releases own lease]
 F -->|fatal or exit| H[Shutdown releases own lease on independent lock PDO]
 L -->|wait timeout| B[Stateless recovery HTML/JSON]
 B --> G[Bounded GET retry or manual recovery]
 B --> P[POST remains unexecuted and is never replayed]
```

No database/schema/migration:32migrations/72tables retained. No new financial record, SAP request/write, role/source configuration, posting, approval or worker change. Database alias is view/request infrastructure, same target schema/table and existing grants; no credential logged or written. Existing AR/AP/Dashboard engines/calculations/source versions and Bank/Working Capital policies remain protected.

## Validation and evidence

Focused test evidence under docs/evidence/session-recovery/2026-11-22:25unique latest cases/522assertions PASS. Final24tests/511assertions PASS, followed by8overlapping session handler tests after expected-error logging change,4overlapping period-control cases and1new Dashboard default-date case/11assertions. Latest per-case test-results.json is authoritative. Source/global access/revision/guest/CSRF/Production-preview negatives, Dashboard period controls and monitoring regression remain tested. Session tests prove acquisition does not run the action/release another owner, legacy namespace compatibility, independent lock PDO, normal/error cleanup, expired-owner versus successor protection, actual subprocess exit/fatal execution deadline and aborted transaction rollback, GET/POST/JSON safe responses and unchanged route locks.

Initial19-case run retained one fixture error: the legacy compatibility test inserted a supposed pre-request lease inside the test's outer rollback transaction, making the independent PDO wait for its uncommitted row. Test now models a committed legacy acquisition on a separate synthetic connection, matching real middleware ordering. No production transaction bypass was introduced to make the test pass. Two later Dashboard attempts failed only an added malformed-array environment assertion: first a pre-existing scalar cast in global-source middleware, then an incorrect assumption that clearing context still reached the operational controller. That unrelated assertion was removed from the date-default scenario; the three date/default/Bank assertions passed in each attempt and are retained in the final discriminating case. Existing11global-source/security cases remain passing. Malformed-array source-filter handling is a separately identified pre-existing limitation; this delivery does not claim to repair it.

Actual own-browser contention checks hold only the isolated authorized admin session lease, acquire no other user's lease, send one refused source-selection POST, then release the owner and verify/context/auth/source recovery. Desktop/mobile recovery screenshots, finite GET/no-POST retry/pause logic and real source context are recorded in browser-checks.json. Early browser harness attempts are retained separately (CDP15s socket timeout equal to server15s lock wait; then a CSS-selector quote issue); no PASS claimed for those attempts. No financial form is submitted. Cookies/CSRF/passwords travel only in memory/stdin and are absent from evidence/code.

Premium-navigation browser checks additionally mock exactly one refused source POST and one refused navigation GET, confirm no replay/URL replacement/control disablement remains, then perform a real GET retry to Dashboard. Initial comparison exposed the October default-period gap above; after its fix, actual Dashboard returns the same AR/AP amounts as before with source preserved. Frontend evidence is frontend-checks.json, and the initial failing observation is retained in frontend-checks.log.

Before/after actual finance/security fingerprints and signed source/AR/AP/Bank history verification recorded in preservation.json. Original engine/migration/route/security/source-context/UAT hashes protected. Full local/Testing audit checks and signed owned source package complete the handover. Own browser logged out/closed after checks; original web/managed workers retained.

## User action, limits and rollback

Manual: [Session recovery](../guides/session-recovery.md). Reload the old/context error page to use the new handler; do not clear sessions or force-unlock. No repeated implementation gate because user authorized repairing this defect.

Limits: shutdown cannot run after OS kill; cache/database outage can prevent cleanup; leases still expire. Original slow SQL diagnosis remains incomplete. This is not15k/10-user SLA/business UAT/Production certification. Existing snapshot coverage,12other company/report inputs and Gmail pending decisions unchanged.

Rollback: restore only owned current-hash-checked bootstrap/premium.js and Dashboard default-date controller/test deltas and remove new referenced recovery middleware/exception/response/assets/template, using task preimages/patch. Retain all financial/source/analysis/report/audit data. No schema rollback, global cache flush, session deletion, account changes or SAP operation.
