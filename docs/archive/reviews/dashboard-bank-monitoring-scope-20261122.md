> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Dashboard Bank monitoring correction — 22 November 2026

Authorized scope: Dashboard Monitoring Rekonsiliasi and its shared Bank Command Center read model. Direct dependencies: statement evidence, signed matching projection, Dashboard AR/AP portfolio. No phase change, SAP access, finance/approval/role/configuration change or migration.

Root observations: Dashboard controller overwrites default bank period with latest SAP month; October statements/matches therefore disappear behind November zero counts. StatementCoverage intentionally returns unknown obligations when receipt calendars are absent; UI incorrectly uses those obligation counts as actual document receipts and renders question marks.

Ownership: BankMatchingController::center, BankCommandCenter read model, bank-command-center Blade, focused Dashboard/Bank tests, new evidence/helper/manual files and additive current-phase/decision/handover entries. Preserve independent Working Capital, Bank GL and matching code. Git unavailable; preimages and SHA manifest replace git diff. Existing 33 migration files/status inspected; no migration needed.

Acceptance: default bank monitoring follows latest approved statement while AR/AP independently follows authenticated source cutoff; explicit dates keep their exact zero/unknown semantics. Actual validated document receipts remain visible without a calendar; missing scheduled obligations remain unknown with actionable explanation. Correct account/source/environment/company isolation, signed matching counts and original workflow retained. No duplicate document count or finance writes from GET. Focused regression tests and actual retained Testing read evidence; screenshots distinguished from business UAT. Canonical UAT unchanged.

Rollback: restore only owned hunks from timestamped preimages after comparing current hashes. Never restore whole shared files over concurrent changes, reset data, delete migrations or remove signed audit history.
