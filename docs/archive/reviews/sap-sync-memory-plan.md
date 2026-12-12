> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP sync memory correction — 18 November2026

User pasted actual128MiB fatal error DecimalJson.php51 while sync Testing. Scope: SAP sync fetch/temporary buffering/runtime guide only. Read start/architecture SAP setup/performance/security; git unavailable/no.git,18local migrations applied before work. Ownership SapClient/SapSync, new encrypted temporary buffer, exact JSON memory guard, sap page-size config, focused tests and docs. No matching/approval/schema/role changes. Do not touch parallel UAT statuses.

Observed exactrun d929b049:running,2693records,3/8objects,lastprogress13:55:36WIB;no snapshot,job5reserved attempts1;no PHP worker left. Fatal bypassed normal exception failure handler. Existing all-object arrays + per-page decode peak exhaust128M. worker retry_after900 >job600 already correct.

Acceptance: SAP sync does not accumulate all objects in RAM; encrypted temporary row spool automatically closed; exact existing snapshot content hash representation and atomic publication; decimal lexemes retained; stable pagination/filter/source,limits,permissions and duplicate checks; guard oversized/low-memory response with safe failure; failure cleanup/no partial snapshot.128M isolated synthetic memory probe plus focused SAP/read-consumer tests. No live retry automatically; do not delete/reset job/run evidence. Recover exactdead run with existing audited failed service only after code tests, preserving previous snapshots and queue evidence. User may request new sync normally afterward.

Rollback: only owned file deltas from SHA/ZIP evidence; remove confirmed new buffer/test/launcher files; preserve snapshots/audit/uploads/migrations and concurrent changes. No database rollback. Manual operational512M PHP and worker--memory384 with retry_after900 is bounded headroom, not substitute for streaming. No new phase.
