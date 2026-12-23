# Local bank workspace recovery

Scope: restore missing approved statement files for the currently configured database from checksum-identical local originals; distinguish absent files from changed files; verify and repair matching table geometry using the current CSS cascade.

Observed: local app uses `faros_new_suite_dummy`; its three approved statement source files are absent in that database's private storage namespace. All three originals in the previous local namespace match the recorded checksum. Current state/result/candidate evidence and latest run verification passed for three populated accounts (257 states, 254 results). No source documents, matching outcomes, approvals, or audit history may be rewritten.

Ownership: StatementIntake missing-file guard, operation message, bank workspace stylesheet, focused regression checks and operational documentation. Preserve all unrelated existing dirty work.

Acceptance: original files pass privatePath/check and canonical statement verification; missing/changed files both remain blocked with distinct messages; long matching tables use the panel to its footer, final rows remain reachable, adjacent panels align, mobile remains scrollable. No operational rematch, queue execution, or financial writes.

Verification: read-only database transaction with exact connection allowlist; file restoration uses exclusive creation, original signed scan proof and source/destination checksum verification; isolated QA for source-file guard; native Chromium with synthetic rows, real local stylesheet order and no application JavaScript/business requests.

Rollback: remove only this change's missing-file branch/message and geometry declarations if necessary. Restored files are unchanged originals in a private database-specific namespace; keep old originals. No schema or environment changes.
