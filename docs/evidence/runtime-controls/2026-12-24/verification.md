# Worker and scheduler UI — verification

Implemented three worker groups plus Scheduler FAROS in Koneksi SAP & Sync. Admins with global `admin.companies` can start or stop each row and receive live state without page reload. Existing SAP source controls, readonly users and infrastructure monitoring remain available. No production process was started/stopped, no operational scheduler tick was invoked, and no real SAP call, financial job, approval, schema migration, environment edit, commit/push or server deployment was performed during delivery.

## Implementation

- `ProcessRuntime`, `RuntimeProcessControl`, `RuntimePause`, controller and allowlisted routes provide process grouping, real lock/heartbeat/lease inspection, admin authorization, CSRF, request validation, throttling, audit-before-action and normalized failures. Browser requests cannot choose executable/PID/path/command/queue/database/environment. Status reads never launch processes.
- Existing launcher/supervisor/CLI worker paths respect persistent `.paused` files and cooperative `.stop`. Rekonsiliasi groups main, dedicated matching, display and dashboard. A stop waits for current work, retains jobs and cannot be revoked by a concurrent start until draining finishes. Existing auto-ensure cannot revive paused workers. Intake startup/health accepts intentionally paused intake without claiming its scanner is ready, so web startup is not blocked by an intentional stop.
- `SchedulerRuntime`, `SchedulerLauncher` and scheduler console registration reuse existing Laravel schedules. A single managed owner has a lock/heartbeat and launches fixed schedule:run children, at most once per minute. Active ticks drain. External cron/schedule:work invocations participate in shared tick locks and metadata; pause filters and database onOneServer mutexes apply to all existing FAROS schedule events. No cron/system service is edited. A recent external scheduler is resumed without spawning a competing owner.
- Blade/JS/CSS adds four rows and eight per-row controls. Polling is every five seconds, uses observed server state, and never automatically replays a POST after uncertainty. Partial module removal aborts polling. Original SAP monitoring and legacy native POST contract remain; the admin no longer gets a duplicate SAP-only start button.
- No DB tables/columns/relations/ERD changed. Files are private, server-derived, and scoped by existing runtime namespaces; scheduler identity additionally follows the existing complete SAP runtime identity. Keep runtime storage and cache configuration consistent across web/CLI/cron.

## Actual verification

| Check | Result |
|---|---|
| RuntimeProcessControlTest, SapWorkerControlTest, ManagedWorkerSupervisorTest, IntakeWorkerSupervisorTest, WindowsDetachedProcessTest, OptionalMalwareScanTest | **57 tests, 399 assertions passed** on guarded isolated QA |
| Chromium desktop 1366/mobile 390, actual QA Blade and real control JS | **27 checks passed**, [JSON](browser.json) |
| PHP syntax | **21 affected PHP files passed** |
| Pint | **8 new/scoped files passed** |
| JavaScript syntax | Both runtime-processes.js and sap-v3.js passed Node module syntax checks |
| Routes | Authenticated GET system/processes and allowlisted POST system/processes/{process}/{action} registered; internal faros:scheduler:work command registered |
| Blade | SAP tabs/new controls render through feature tests; desktop/mobile screenshots inspected |
| Diff whitespace | Passed on task-owned changes |

Tests cover guest/inactive/unauthorized users, a SAP-only manager denied global controls, CSRF, unknown process/action and injected request fields, no-op GET, duplicate starts while launching, queue preservation, persisted pauses and auto-ensure refusal, all three paused CLI entry points returning before job locks, current-job draining, group-scoped resume, normalized provider failure, missing required scanner and audit failure preventing launch, optional scanner compatibility, cron guards and shared scheduling mutex, observed cron vs exited managed tick, external tick draining, and app-launcher compatibility with intentionally paused intake. The scheduler loop test launches only an owned harmless PHP fixture that exits after writing its completion marker; it never runs actual schedules. The existing Windows detachment regression launches its harmless temporary fixture to verify no inherited web listener.

The browser uses sanitized QA Blade/current CSS and the real new JS against an owned static loopback API simulation. It clicks SAP start/stop, observes starting/running/stopping/paused responses through automatic polling, checks buttons re-enable correctly and confirms the same document remains loaded at both sizes. No app endpoint or actual process control is called by the browser. Screenshots remain ignored in `faros-app/storage/app/private/runtime/process-controls-browser/processes-1366.png` and `processes-390.png`; no fixture HTML, CSRF token, screenshot or operational PII is added to Git.

## Existing regression limitations

An initial expanded run included SapWorkerLauncherTest and IntakeWorkerLauncherTest. Three pre-existing failures were reproduced with the exact pre-change HEAD launcher classes through a QA bootstrap: two old assertions expect plain -WindowStyle Hidden in the outer wrapper even though the established Windows launcher wraps the inner script in another encoded hidden process; one PHP-child test receives the existing duplicate-gd extension warning. Baseline result: 7 tests, 20 assertions, 3 failures. New source was never replaced for this comparison, and these unrelated assertions/configuration were not changed. The actual Windows listener-detachment test and new scheduler fixed-command/hidden-wrapper test pass. No claim is made that the entire legacy suite is green.

The existing SAP all-tabs test was updated to expect the new admin controls, retaining its original native redirect/open-redirect negative checks. Its cleanup also removes the newly observed supervisor lock fixture. All scoped final cases above pass. No frontend build/dependency change is required by this static-asset FAROS application.

## Deployment and rollback

Deploy all new PHP/Blade/public assets and reload the page so the new module is loaded. Ensure web and CLI use the same environment, database and cache profile, writable retained private runtime storage, working database cache/cache_locks, and a supported PHP CLI. The hosting account must allow subprocess launch; the application cannot override hosting restrictions or manage root-owned OS services. Actual server runtime remains **not verified**; the server was not accessed.

Only administrators with admin.companies see the panel; permissions are rechecked server-side. Each group controls all installed sources/companies, clearly stated in the panel. Use Aktifkan and wait for observed Aktif/Siaga; Hentikan persists pause and drains current work. Existing external cron remains an OS process but its FAROS tasks honor pause and the common mutex. A stopped scheduler does not cancel already-started tasks or delete queues. Keep profile and storage ownership consistent when using an external process manager.

Rollback must preserve queue/evidence and runtime pause files. Resume paused groups using compatible controls before removing pause-aware code; otherwise old auto-start code can ignore a deliberate pause. Stop any managed scheduler cooperatively before removing its command. Never kill all PHP processes, delete jobs, reset financial state or rewrite signed evidence. See [operator guide](../../../technical/background-jobs.md#kontrol-proses-dari-halaman-sync).
