> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard period filter repair — scope 23 November 2026

Authorized by the user's screenshot/report of HTTP500 after changing period; continuation of existing phase, no phase or Production deployment gate crossed.

Audit: financial Dashboard routes ManagementReportController -> ManagementReports -> per-transaction CashEvidence.matched. Log 2026-11-23 01:18:25 UTC reports fatal 30-second PHP timeout. Actual bank source has259 October transactions/223 immutable allocations/five snapshots; November has no transactions. Original matched repeats canonical statement parsing, allocation snapshot decryption, source extraction and GL projection per transaction. Preserve after-cutoff match rejection: an allocation finalized18November must not count at31October.

Ownership before coding: add bounded call-local batch proof reuse in faros-app/app/Services/WorkingCapital/CashEvidence.php, invoke only in faros-app/app/Services/Reporting/ManagementReports.php. Add focused regression tests and own diagnostic/browser scripts/docs. Do not change Bank matching state, SAP/source/approval/permission, global context, AR/AP calculations, WC weekly workspace, migrations or unrelated menus. CashEvidence single-row behavior must remain equivalent, so focused WC evidence regressions also apply. Save preimages and hashes; Git executable/repository absent.33migration files; existing migrate:status inspected, no migration planned.

Acceptance: native Dashboard GET period submits October/November/empty/invalid ranges without500; actual totals retain exact dates and cutoff; report parity with strict single-row proof, tamper/current-source/after-cutoff negatives; no cross-company/environment/currency leak; no external HTTP; no financial mutations; elapsed request below original30-second failure in retained actual data. Capture actual browser result, limits not P95 certification. Existing signed reports.viewed/document_portfolio_viewed audit retained, engineering handover records code evidence.

Rollback: restore only owned deltas after current-hash comparison, preserve concurrent files and all immutable finance/audit histories. No DB rollback needed. Preimages docs/evidence/dashboard-period-filter/2026-11-23/preimages.

Relations unchanged: Dashboard period GET -> scoped ManagementReports transaction -> call-local bank/statement/allocation/source proof batch -> same strict CashEvidence result -> existing Dashboard. No table/ERD change. Manual: apply October1–31 to view October; November1–18 remains empty; later-approved allocations remain excluded at historical cutoff.
