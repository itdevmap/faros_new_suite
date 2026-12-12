> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP sync status — 18 November 2026, 13:41 WIB

Scope: read-only diagnosis of Koneksi SAP & Sync → Riwayat Sinkronisasi run d929b049-6c24-47aa-9165-7152a3a15206 (SMA, Testing). Related dependency: Laravel database queue and startup worker. No unrelated menu sweep. Ownership: this evidence note and handover entry only. Acceptance: distinguish queued vs executing from stored status, reservation/attempt count and live worker processes. Rollback: documentation-only removal; no runtime/database changes performed.

Observed: period2026-09-01 through2026-11-18; created13:38:48WIB; status queued; fetched_count0; started_at/completed_at null;8objects selected. Database queue sap has1ready unreserved job, id5, attempts0, matching run ID. No failed SAP job. Live PHP processes are only artisan serve and its development HTTP server; no queue worker active.

Root cause: SapSync.request dispatches SyncSapPeriod to queue sap after commit. START_FAROS_APP.ps1 currently supervises intake/parsing worker only, not sap. At this check no intake worker was running either; this note does not diagnose scanner/intake beyond that observation. SAP job has not started, so no conclusion about SAP connection/data compatibility can be made.

Operational next step: enable a controlled worker for database connection and sap queue, ensure retry_after exceeds SyncSapPeriod600s timeout, and prevent duplicate workers. Do not click sync again or delete/requeue the existing valid job. Existing Testing/source/actor authorization must remain. Worker activation and live SAP read were not performed under this status-only request. No SAP write, financial approval, schema/migration/source/role/config change or process launch/termination. No application tests executed because no application code changed; evidence is direct queue/run/process inspection. No user UAT case marked passed.
