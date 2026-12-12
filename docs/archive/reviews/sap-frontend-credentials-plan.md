> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP credentials through Data Source — 2026-11-17

User explicitly requests entering SAP username/password through the frontend. This is a scoped SAP setup amendment; it does not advance the active Phase09 gate or authorize production deployment.

Scope and ownership: SapController, SapRegistry, SAP Blade view, routes/web.php, bootstrap/app.php (sensitive flash exclusions), SAP credential feature tests and a dedicated browser check; SAP setup architecture/manual, this plan, delivery evidence and HANDOVER_LOG. Preserve other working changes, accepted financial previews, existing CLI, SAP read-only/TLS rules, source namespace and history. Generate credential references automatically for the web form. Permit an authorized configuration Admin to register a source with credentials atomically or replace credentials for the explicitly selected existing source. Never prefill stored secrets.

Acceptance: browser registration and replacement work without CLI; required/length/type validation; authorized routes/services; encrypted storage; no username/password in HTML, old input, JSON, logs or audit; source version increments and previous test readiness clears on rotation; registration rolls back if credentials/audit fail; no automatic SAP network call or business writes. Test isolated MySQL contracts, CSRF/guest/permission/validation/source isolation and desktop/mobile forms. Preserve whitespace in passwords. Capture screenshots with empty credential fields only. No live SAP claim.

Preflight: git unavailable on PATH (consistent with repository handover); record scoped file hashes and source backup before edits. Runtime migrate:status inspected: migrations through 000010 applied; existing Phase09 000011 pending locally. Do not run/apply/edit that migration for this request. No schema change is required; existing encrypted sap_data_sources.credentials and audit relations are reused.

Rollback: restore only this amendment's owned file deltas from the scoped pre-edit backup after checking for intervening work; preserve all existing records, credentials and audit history. No down migration, deleting sources/snapshots/audit, reset/seed or key change. Existing hidden CLI remains an alternative. Deliver changed-file inventory, test evidence, manual and limitations.

Documentation ownership extension before its edit: docs/ui/UI_07_SAP.md duplicates the SAP manual and must receive the same credential-entry correction. Its original is added to the scoped backup and hash inventory. Screenshot capture uses normal viewport for desktop and full page for mobile; retain initial captures separately if the browser's full-page rendering produces misleading desktop geometry.
