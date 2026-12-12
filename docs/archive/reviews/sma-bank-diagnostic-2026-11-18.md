> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SMA Bank diagnosis - 18 November 2026

Request: explain missing bank mutations/candidates under company SMA / SAP SMA Testing. Scope: Bank Matching and its direct Statement/SAP snapshot dependencies only. Read-only local database/code probes; no financial approval/import/sync/source/account change, no code/schema change. No unrelated regression sweep needed for this diagnosis. Existing18 migrations retained; Git unavailable.

Verified state:

- SMA and Testing source1 active. Two active BCA accounts mapped to the same source; account1 GL1.1.1.14.12.01 has259 released transactions dated2026-10-01 through2026-10-31 and an approved statement. Account2 GL1.1.1.14.12.08 has no released transactions.
- Latest capture is a completed2026-06-01 through2026-08-31 snapshot. Older capture covers2026-09-01 through2026-11-18. BankReconciliationController defaults to captured_at descending and uses selected snapshot.period_end as cutoff. Without explicit filters the June-August snapshot selects0October bank transactions. Selecting the September-November snapshot makes259eligible, before additional query/permission filters.
- Both snapshots fail the current SnapshotEvidence read with RECON_SNAPSHOT_MEMORY_BUDGET. Encrypted input sizes are107274600 and133988312bytes; default snapshot input cap is33554432bytes and is further restricted by available web memory.128MiB read probes peak at25MiB and refuse before payload loading. This is the previously documented safe failure containment; large actual financial analysis has not been implemented successfully. Changing filters alone cannot produce matching candidates while this refusal remains.

Immediate user navigation: Rekonsiliasi Bank -> Matching -> Filter mutasi & bukti. Choose the first BCA account (mapped GL ending12.01), snapshot2026-09-01 through2026-11-18 and the intended October cutoff, e.g.2026-10-31, then Terapkan. Clear an old ID-bank filter if present. Do not use June-August SAP evidence to match October movements. Candidate generation still requires a capacity-profiled bounded snapshot reader/runtime; do not disable the integrity/memory guard, inflate balances or substitute fixture candidates.

Evidence: [state metadata](../../evidence/sma-bank-diagnostic/2026-11-18/read-only-state.json), [actual filter/read probe](../../evidence/sma-bank-diagnostic/2026-11-18/filter-and-read-probe.json). No account numbers, transaction descriptions, amounts, credentials or raw payloads captured. Actual browser-session filters were not inspected; the zero-row conclusion applies to the verified default path, not an assertion about an unknown current session URL.

Next engineering scope: improve explicit snapshot-period visibility/default selection policy without silently overriding user cutoff, and implement a bounded fully authenticated financial read model for large snapshots. Existing source/version/cutoff/coverage/row/content hashes and approval/capacity negatives must remain. No actual financial mutation authorized or needed to diagnose this issue.
