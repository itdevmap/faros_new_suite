# Windows development server temporary directory

28 December 2026, Asia/Jakarta. Scope: `faros_new_suite_pak_vian` only.

Closing and Dashboard returned HTTP 500 when their managed display launcher created a Symfony Process. Laravel's reloadable `artisan serve` filters the child environment. Its Windows allowlist omitted `TEMP` and `TMP`, so PHP in the web child fell back to `C:\Windows`. Symfony WindowsPipes could not create `sf_proc_00.out.lock` there.

`AppServiceProvider::register()` now adds only `TEMP` and `TMP` to Laravel's existing serve passthrough allowlist, on Windows console execution. Existing defaults and automatic `.env` reloading remain. Application secrets and HTTP headers are not added to that allowlist. Worker launchers, vendor files, PHP installation settings, `.env`, source permissions and financial rules are unchanged.

## Verification

- Before the fix, the two focused regression tests failed; a real nested Symfony process reproduced the same `C:\Windows` permission error.
- After the fix: PHPUnit passed 2 tests / 26 assertions, including real nested-process output, writable user temp, case-insensitive Windows names, repeated registration and excluded secret/header variables. Tests use a bare application registration and do not connect to a database.
- Pint passed for the new regression test; provider PHP syntax passed.
- Port 8002 restarted with `.env` reloading enabled. Health, login and both Closing CSS/JS endpoints returned HTTP 200.
- Actual display and dashboard supervisors started, reported running with zero failures, and were waiting for the existing memory capacity guard at observation time. No capacity limit was raised. This does not certify completed report generation.
- The authenticated Closing request was not replayed using another user's browser session. No SAP request or business write was initiated by the verification scripts.

## Operator guide

From `faros-app`, use the installed PHP x64 to run:

```powershell
& "$env:LOCALAPPDATA\FAROS\runtime\php-8.5.12-x64\php.exe" artisan serve --host=192.168.1.180 --port=8002 --tries=1
```

Use an available deployment address/port outside this local installation. Restart an already-running development server once after applying this provider change, then reload Closing. Do not grant application write access to `C:\Windows`. A later `waiting_memory` state means the existing worker capacity guard is active, not the temporary-file failure described here.

No migration, column, entity relationship or ERD change. Existing flow remains Closing/Dashboard -> managed display launcher -> supervisor -> display worker -> derived report cache. Rollback only the added provider import/block, regression test and this documentation; restart port 8002. Retain `.env`, database history, queues and existing worker state. Local scope/preimages and verification receipt are under `.git/windows-temp-fix/`.
