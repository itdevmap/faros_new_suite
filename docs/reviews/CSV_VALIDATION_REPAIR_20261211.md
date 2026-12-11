# CSV parsing and validation repair — 11 December 2026

## Scope and ownership before coding

User reports that account4 remains at 38% validation and account3 at 0% after scanner maintenance. User explicitly confirms account3's source period is 1–10 December 2026, d/m/Y. Extend only the existing CSV adapter, known context-row recognition, parsing mapping validation and existing review form. Preserve original bytes, signed scan evidence, failed/incomplete history, source isolation, immutable approvals and strict validation. New parser runs use existing authorized request/queue path. No financial approval, matching, SAP request/write or source-master changes.

Owned runtime candidates: CsvAutoMapper.php, CsvRecordKind.php, StatementParsing.php, statement-review.blade.php; related progress/history presentation only if a concrete failed-state display defect is verified. New focused tests and sanitized evidence/reparse/browser helpers allowed. Do not modify unrelated dirty SAP/source files. No schema or migrations.

Acceptance: support source-grounded equals-separated English metadata/summary labels and spreadsheet apostrophe dates without rewriting raw evidence; footer summaries are not counted as transactions; explicit recorded date order can resolve account3 while unspecified/invalid/contradictory formats remain fail-closed; missing period/balance evidence is never silently invented. Reparse original two uploads using existing permissions, idempotency and signed audit. Record actual percentages and precise remaining checks rather than promise 100% without evidence.

Relationships: existing import → immutable parse attempt/mapping → original-row inventory → derived bank statement →13validation checks→existing review/approval. Inventory retains original source row coordinates and raw payloads; source summaries remain context. Bank/WC eligibility continues to require existing valid approved evidence, unchanged.

Tests: CSV auto-mapping/record kind/inventory plus parser/progress/quarantine/permission/idempotency/approval negatives. Actual browser history/review, desktop/mobile. No unrelated suite sweep. Rollback only owned code deltas/preimages, stop/reload only owned intake worker as needed; preserve populated new attempts, old histories, source documents and audits. Do not rollback database or overwrite signed source results.

## Results

Pending implementation.
