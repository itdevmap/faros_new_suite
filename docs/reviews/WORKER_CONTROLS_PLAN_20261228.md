# Worker controls + scheduler ? 28 December 2026

Scope: faros_new_suite_pak_vian only. Five administrator controls on Koneksi SAP & Sync: Dokumen (intake/parsing/email), SAP, Rekonsiliasi (main/display/dashboard), Closing (dedicated closing_display), Scheduler FAROS. Reuse current workers and security/audit services. Other repository untouched.

Ownership: new ProcessRuntime/RuntimeProcessControl/RuntimeProcessController, RuntimePause, SchedulerRuntime/Launcher/console hooks, Blade partial + JS/CSS, focused tests/docs. Targeted hunks in existing launchers, supervisors, worker commands, SAP page/controller, routes and asset versions. Preserve current Closing performance/login/temp fixes; baseline owned preimages stored privately under .git/worker-controls-20261228.

Acceptance: auth + admin.companies enforced before side effects, session/CSRF/strict allowlisted route/action/body, safe sanitized status without commands/PIDs/paths/secrets, audit before process changes, persistent cooperative pause honored by launchers/supervisors/CLI worker loops, pending work retained, no forced kill, truthful partial/draining states, scheduler pause shared with existing cron and one-server schedule mutexes. Start/stop buttons and five-second polling work on desktop/mobile. No unrestricted command execution.

Verification: use DB-free isolated fixtures with temp storage, mocked launch/audit/ACL and browser DOM; never redirect tests to the operational DB. Existing guarded feature DB requires 127.0.0.1:3307/faros_phase01_testing/faros_p01_testing and is not provisioned by this task. Run PHP lint/Pint, focused worker/scheduler tests, JS/Blade/route checks and local UI fixture browser if available. Distinguish unit/mocked checks from live business UAT.

No schema/migration, financial changes, SAP calls, live worker start/stop or scheduler ticks during verification. User authorizes implementing controls; actual operational activation remains an operator action. Roll back only owned hunks using preimages, not whole dirty files; retain runtime pause/queue/evidence and pre-existing Closing edits. Phase unchanged; no future phase work.
