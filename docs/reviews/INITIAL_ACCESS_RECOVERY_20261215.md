# Initial access500 recovery —15December2026

Authorized maintenance of initial access/login/session and local startup. [Pre-code scope](../evidence/initial-access-recovery/2026-12-15/SCOPE.md). Initial git status clean. Preserve prior Dashboard1 repair and Dashboard2 analysis. No new phase, financial/source/grant/approval change, SAP business write, schema change or migration;38 existing migrations confirmed after connectivity recovered.

## Cause and actual recovery

Web8871 was active but no listener/process served MySQL8 on127.0.0.1:3307. The running MySQL5.5 service on3306 is unrelated and was preserved. Sanitized08.17–08.18WIB Laravel records show PDO/MySQL2002 connection refused during session/cache initialization. Database-backed encrypted sessions therefore prevented initial login/authentication. Cookie deletion was unnecessary. The exact reason MySQL8 stopped is unproven; no corruption, credential-expiry or reboot-specific cause is asserted. The previous launcher assumed MySQL already ran.

Actual probes reproduced500 on /, /login and operational dashboard (8.515/8.264/16.628s). Verified the existing MySQL8.4.3 Laragon binary, my.ini port3307/datadir and initialized system/FAROS schema files. Started the same engine with upgrade disabled, original data/config, loopback binding for MySQL/X Plugin, hidden process and private logs. No initialization, account/password/permission changes, data reset or forced termination. Ready08.22.55WIB; enginePID29464 preserved throughout later health checks. Existing authorized workers can resume original queued work after connectivity returns; this repair introduces no SAP business operation.

Root/login now return200 through expected login routing; unauthenticated dashboard redirects to login. Local/Testing probes report MySQL8 READY. /up200 is liveness, not a database-readiness certificate. Some concurrent browser/HTTP samples waited8–16s while login application telemetry was about50–65ms; no login latency/SLA or web-host concurrency redesign is claimed.

## Implementation and boundaries

START_FAROS_APP.ps1 now checks the database before view warming/scanner/workers/web. The CLI probe requires explicit Local/Testing and exact loopback3307 schema/runtime-account contract, without URL/socket override or cached configuration. Only safe status/reason metadata is emitted; runtime credentials remain private. Probe SQL reads server version/current schema only.

Automatic launch is restricted to the existing verified MySQL8.4.3 Laragon installation and initialized data. Port/datadir/version checks, unsafe-directive rejection and exclusive .runtime/mysql-startup.lock protect startup. Existing process/port is preserved; slow recovery is allowed45s without killing it. Authentication/config/schema failures stop startup rather than modifying accounts or data. No Windows service/logon task is installed. Existing data directory contains other schemas and is not owned by this task.

DatabaseUnavailableResponse handles PDO connection refusal/loss/connection-limit codes1040/2002/2003/2006/2013/2055, including QueryException/nested causes. Explicit HTTP denials remain intact; authentication1045, syntax1064, lock1205/1213 and constraints1452 retain their original behavior. Stateless mint HTML/JSON return503, no-store/security headers, Retry-After5 and retry-safety metadata without resolving user/session/CSRF. GET has manual reload only; no automatic timer or POST replay. Disconnected writes can be uncertain, so POST instructions require checking the last result before resubmitting.

Known connectivity exceptions no longer report raw SQL/bindings/session IDs through generic exception logging. Sanitized database.unavailable operational telemetry remains; RequestIdentifier records uncaught outages503 and rendered completed503 accurately. File telemetry/cache do not require the failed database. Other errors remain reportable. No session encryption, CSRF,120/15serialization, business verifier, source isolation, permission or approval changes.

## Focused evidence

26 unique feature tests/412 assertions PASS: outage7, authentication11, session recovery8. Includes failure during session start, nested exceptions/secrecy, GET/POST/JSON, explicit HTTP errors, login/logout/inactive/throttle/regeneration/audit failure, original owner-only lock cleanup and fatal/rollback recovery. Dedicated Testing schema only. Initial fixture returned Store rather than SessionHandlerInterface and expected request.failed where Laravel rendered request.completed503; corrected assumptions retain the negative checks. Initial failures, subsequent25/409pass and final26/412pass are retained.

Seven PowerShell contract cases PASS with mocked process/network/health responses and real existing-installation checks: healthy, stopped engine, existing engine, occupied port, CheckOnly, invalid config and authentication failure. No engine is started/stopped by this harness. Actual engine recovery was observed separately before coding; new helper healthy/idempotent Local/Testing calls keep the same engine. No live shutdown or reboot fault injection.

Native Chrome28/28checks PASS at1440/390: real root/login/protected redirect/CSRF and layout; synthetic stateless503GET/POST, manual GET retry back to actual login, no POST retry/form or internal SQL/port leak. Six captures; actual login desktop and synthetic POST mobile visually inspected. Initial15second DevTools timeout retained; bounded40second wait passed. Actual DB stayed healthy during simulated outage checks. No user password/business POST, logged-in financial UAT or canonical UAT update.

Evidence directory: docs/evidence/initial-access-recovery/2026-12-15. Includes before/HTTP/startup/JUnit/render/browser results, screenshots, preimages, manifest, reverse-checked owned patch and signed engineering completion. Stateless view render uses0DBqueries/0SAPHTTP. This is local engineering verification, not Production deployment certification.

Runtime ownership: START_FAROS_APP.ps1; bootstrap/app.php; RequestIdentifier.php; DatabaseUnavailableResponse.php; database-unavailable.blade.php; database-recovery.js; faros-database-health.php; ensure-faros-local-database.ps1. Added focused test, harnesses, guide/review; shared phase/decision/handover/security architecture notes are append-only. No Dashboard calculation/cache repair is claimed here.

## Relationships, audit and rollback

```mermaid
flowchart LR
  Launcher --> Check[Exact local configuration/readiness]
  Check --> MySQL[Existing MySQL8 data/port]
  MySQL --> Session[Original encrypted DB session]
  Session --> Auth[Original auth and permissions]
  Outage[PDO connectivity failure] --> Safe[Stateless503 and sanitized telemetry]
  Safe --> Retry[Manual GET reload / POST result check]
```

No table/column/FK/ERD change. Existing sessions/cache/mysql data remain. Completion audit binds the engineering manifest as a system event, not a human login/financial approval.

Rollback only owned hunks/preimages. Remove handler registration before removing its class/view/JS; remove launcher call before helper files. Retain healthy database/web/workers, original data, sessions, credentials, sources, approvals and audit. Preserve MySQL5.5 and every other schema. No repeated maintenance phase approval gate; acceptance is separate from business UAT.

Manual: [Initial access recovery](../guides/INITIAL_ACCESS_RECOVERY.md).
