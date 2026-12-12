> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Parsing/validation percentages + automatic Submit Review — 17 November 2026

Authority: latest user explicitly requests both percentages and automatic Submit Review only at100/100, keeping financial approval separate. Scope is existing statement intake/parsing UI and queue completion; no new phase/module/ERP action. Standing focused-impact rule in AGENTS applies.

Ownership: new ParsingProgress + StatementAutoSubmit services; minimal parser progress telemetry hooks and parsing callback, ParseStatement handle automatic handoff after completed evidence, validation required-key contract, existing status controller/history presentation/Blade/polling, parsing config enable flag, targeted tests/existing-user exact catchup script and docs. No changes to review/approval methods, matching engine, roles, authentication, scanner or financial tables. Before-source archive/hashes captured. Git unavailable/no.git; current18migration history previously audited, recheck before mutations.

Acceptance: honest progress with unknown denominator indeterminate/never fake100, completed parsing100 only for authentic persisted result. Validation score strict true mandatory checks; missing/false/unknown cannot reach100, no rounding99.x to100. Auto-submit only completed100+validation100, signed clean/current checksum, original maker active/current upload scope, current non-superseded initial draft/no correction/pending parser, existing policy/version/lock/audit submit method. One submission under retries/races; no auto review, approval, snapshot or bank transaction creation. Safe reason/status when held. Apply to existing authorized Testing CSV draft1cf8ae3b without reparse/reupload/original mutation.

Implementation boundary: auto action is triggered by queue job completion, not legacy direct parse service fixtures. Catchup calls same guarded service; callbacks/caches are display telemetry only, never authorization/evidence. Raw transactions/PII not in logs/screenshots. No schema change; use ephemeral cache for live row/page progress and recomputed signed result for completed percentages.

Impact tests: RekeningKoran history/mapping/review/approval; direct BankReconciliation approved-source consumers; shared CSV/XLSX/PDF progress compatibility. Focus tests for0/partial/100, incomplete/missing checks, tamper/quarantine/permissions/cutoff/duplicate/policy, submitted once/no financial posting, independent approval. Exclude unrelated AR/AP/WorkingCapital/report/admin broad sweeps. Synthetic screenshots + sanitized existing-file status, actual runtime audit/worker retained.

Rollback: disable only FAROS_AUTO_SUBMIT_ON_VALID, stop owned worker/restart onto source rollback as needed; keep existing submitted status/versions/audit/originals; never undo a financial workflow by editing state manually. Restore owned delta only after current source review, keep concurrent work. No migrations/down/reset or mass catchup of old statements.

Presentation addition: scoped data-parse-progress CSS for stacked percent/labels/bars in existing cards and tables; prior CSS source backed up before edit. No other menu styles changed.
