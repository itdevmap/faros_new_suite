> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Bank-to-GL company balance overview ? scope before coding

2026-11-22. Authorized by user: company totals and bank/linked COA detail above existing Bank-to-GL metrics. Active phase unchanged.

Ownership: new BankBalanceOverview read model, its focused tests, scoped Blade partial/CSS, additive controller variable/audit counts and Bank-to-GL include, documentation and evidence. Shared controller/view edits only owned hunks; preserve Matching async work and BankGlAnalysis. No schema/migration, finance mutations, SAP calls, source/config/permission changes.

Acceptance: all active accounts belonging to selected company/source/environment visible (not selected-account only); currency-separated totals and per-account mapped COA; approved statement closing at one explicit comparison date; authenticated complete-history GL only; unknown balances never zero; explicit known subtotal and coverage when incomplete; duplicate COA counted once; source/permissions enforced; no unbounded synchronous source rebuild for other accounts. Existing comparison and workflow unchanged.

Impact checks: Bank-to-GL overview, original comparison, approved-statement evidence, source/account authorization, daily display projection only. No unrelated module sweep. Technical fixture results do not update business UAT.

Rollback: inspect current hashes and revert only new files/owned controller/include hunks using preimages.zip and recorded diff. Never restore entire shared controller/docs over newer work. No data rollback necessary. No database or business ERD change; read relationships documented at delivery.
