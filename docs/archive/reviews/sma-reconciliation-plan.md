> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SMA Testing reconciliation readiness - 18 November 2026

Authority: user requests actual SMA bank/AR/AP audit and necessary fixes. No new phase.

Scope/ownership: SnapshotEvidence bounded integrity read and a separate explicit financial field projection; Bank/AR/AP controllers and their evidence readers; real SAP AcctCurrency compatibility; period selection; focused tests, operational guide and evidence. Preserve existing full-payload read API and shared premium layouts. Read newest files before editing; no Git/.git available, baseline ZIP/SHA stored in evidence/sma-reconciliation/2026-11-18. Eighteen applied migrations, no schema changes planned.

Acceptance: actual October approved CSV259 rows can be selected with the September-November SAP snapshot; full snapshot content/row/source/coverage integrity verified before compact evidence returned; bank candidates and AR/AP analysis execute under128MiB when source-local currency is confirmed/configured; missing historical/application evidence stays unknown. No partial false totals, no artificial approvals, no SAP writes or guessed currency. Test missing/wrong namespace, tamper in discarded fields, cutoff/stale, overapplication/doublecount, permissions and Production exception denial.

Direct impacts: Rekening Koran approved evidence -> Bank, SAP snapshots -> Bank/AR/AP; dependent Holding/read report/WC callers retain raw contract and regression coverage where shared fields/currency affect them. No unrelated sweep. No external SAP calls required for existing snapshots. Do not change the persistent business UAT checklist based on technical tests.

Rollback: compare current hashes then restore only owned hunks from baseline; remove new projection helper/tests only if unused. Never roll back DB, imports, approvals, roles, source versions, sync jobs or other agent work. Keep web8871/SAP worker and separate audit Chrome active. Configuration change requires verified currency, preserve credentials and audit only changed non-secret field.

Relationship: Company -> source(env/CompanyDB) -> immutable SAP snapshot/rows -> full integrity hash -> financial projection -> Bank/AR/AP; approved imported statement -> canonical transactions -> Bank; existing review/approval -> immutable FAROS reconciliation. No ERD/data dictionary changes.
