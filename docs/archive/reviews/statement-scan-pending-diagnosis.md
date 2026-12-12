> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Statement scan pending diagnosis - 2026-11-17

Scope/ownership: read-only diagnosis of queue metadata, scanner configuration and worker processes; this note and handover only. Acceptance: identify why scan is pending without executing unrelated jobs, exposing uploaded content, changing approval/state or bypassing scanner. Rollback: documentation only. No phase advancement, code/schema/config/grant/financial/SAP changes.

Observed local import prefix1cf8ae3b is quarantined / scan_status pending, no error_code. Database queue contains one App\\Jobs\\ScanStatement on queue intake, attempts0, unreserved. No active PHP artisan queue:work/queue:listen/horizon process detected. FAROS_CLAMSCAN_BINARY is not configured and its target file does not exist. No failed jobs;17 migrations unchanged. No upload filename, document contents, account number, email or credentials inspected/logged.

Cause: web startup script starts artisan serve only; background scan worker has not consumed the job. Even after starting a worker, real scanner configuration must be completed first. MalwareScanner expects an absolute executable path and invokes clamscan --no-summary --infected -- file, accepts only exit0 as clean, rejects infected and fails closed on errors. Pending does not mean infected, nor does successful upload mean clean/parsed/approved.

Manual resolution: install/configure trusted ClamAV and current signatures, set FAROS_CLAMSCAN_BINARY in private application environment to the real absolute executable path, reload application configuration/processes as applicable, then run an intake worker from faros-app: php artisan queue:work database --queue=intake --timeout=600 --tries=1. Existing retry_after must exceed timeout (configured default900; verify before operating). Pending job can then be consumed without upload duplication; if it fails, correct configuration and use the existing authorized Ulangi Scan action. Never set clean/ready directly or install an always-clean mock scanner for user documents.

Validation: configuration booleans, safe job class/attempt/reservation metadata, import state and process inspection only. No runtime test or real scanner completion claimed. Real clean scan and parser/approval remain separate required steps. Previous full suite results are historical, not scanner installation proof.
