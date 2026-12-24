# Closing follow-up scope — 17 December 2026

Authority: user confirms provisional AA_LB_PROFIT=Y => revenue, AA_LB_COST=Y => COGS, direct SAP Cash Flow, with adjustable settings later. This supersedes the earlier unresolved-semantics note only. No official template reconciliation or phase approval inferred.

Ownership: Closing-only config, definition resolver, source/report/detail/cache integration, read-only rule summary, focused Closing tests, guide/architecture, follow-up evidence. Preserve all concurrent Working Capital files and all sealed initial delivery evidence.

Impact: Closing P&L classification and its drill-down; Cash Flow method/assignment validation; Tren COA basis and cache invalidation when definitions change. Existing source/permission enforcement remains in force. No new route, grant, table, migration, SAP HTTP or business write.

Acceptance: provisional defaults actually classify UDF Y flags; N/missing flags never imply another financial group; configurable source-specific rules and account overrides; conflicting flags fail closed, no double counting; exact source-version validation retained; direct method is separate from allocation evidence; unsupported methods fail closed; report/detail equal with signed reversals; provisional rules visible; changes invalidate prepared cache. Settings are deployment configuration in config/closing.php, with a documented procedure and revision/reference, not financial approval. All remaining unmapped posted P&L accounts and unverified native cash assignments remain explicitly incomplete.

Rollback: restore only follow-up-owned Closing paths from follow-up preimages, remove only new resolver/test/doc paths and this follow-up's marked blocks. Retain original Closing delivery, audit/snapshots, all finance and concurrent work. No DB or queue reset.
