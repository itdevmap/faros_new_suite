# Closing COA catalog repair ? 24 December 2026

Scope: Closing / Tren COA picker and directly related applied company/source/currency/period, selected tags and existing graph/detail contracts. Preserve theme and CF/P&L arithmetic.

Ownership: ClosingController pending-Trend branch; ClosingSource account resolver extraction; new ClosingCoaCatalog; a catalog-specific caption in Closing index; focused ClosingReportTest cases; task-specific diagnostic helpers and docs. Do not overwrite unrelated dirty work.

Acceptance: authenticated master COA selectable while report PREPARING, including November-only scope and all active companies with SAP sources; selected code/name survives reload; no fabricated series or readiness; fresh ACL/source/environment/currency/master proof; invalid/missing master produces explicit blocker; parent roll-up and CF/P&L regression preserved. Measure actual HTTP picker response and disclose cold limits.

Rollback: reverse only owned deltas using these preimages after checking shared hunks. Remove new service only after controller rollback/worker cooperative refresh. Retain SAP snapshots, queue, audit and all earlier evidence. No migration or schema relation change. No SAP calls/writes, finance/source configuration, guard/resource change, unrelated sweep or phase advance.
