> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# AP outstanding and due KPI correction — authorized 22 November 2026

Scope: investigate SMA Testing cached SAP invoice/down-payment evidence and AP native balance, due-date and aggregate presentation. Change AP calculation only when independently supported by captured SAP evidence; keep strict historical settlement, approval, bank and Working Capital amounts unchanged. Show known subtotals explicitly when final totals cannot be proved. No SAP business writes, production deployment or schema deletion.

Ownership: ApPortfolio.php, ApWorkspace.php and AP workspace/basis/portfolio partials as required; focused new tests and diagnostic/verification helpers. Shared algorithms require explicit impact evidence before modification. Evidence is separate from the signed prior AP parity delivery, under docs/evidence/ap-outstanding/2026-11-22. Preserve source preimages and hashes before runtime edits. Git is unavailable and the workspace has no .git; do not claim a commit.

Acceptance: explain the 45 DP unknown balances using authenticated raw source shapes/aggregates without supplier PII; outstanding/overdue available as proven full totals or clearly labeled partial subtotals, never unknown=zero; due/aging/drill-down agree; canceled/FX/cutoff/duplicate/approval guards preserved; focused unit/feature tests and actual desktop/mobile browser evidence; signed older history retained. No claim of full AP ledger/historical certification without source completeness.

Rollback: stop only idle owned workers if monetary classes change, restore only task-owned current-hash-checked deltas from preimages, reload workers, retain all populated signed analysis/source/finance/audit history. No migrations planned. Record changed files, actual tests, unresolved external evidence and user guide in final handover.
