> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Phase05 implemented data and security contract

Plan/ownership: PHASE_05_PLAN.md. No Git available; source hash inventory and secret-free precode archive supply exact delta. Original migrations/accepted financial preview fixtures remain untouched. Additive000007 only; dedicated migrator runtime remains CRUD-only. Empty partial testing DDL recovery and down/up executed; initial overlength FK failure/incorrect first rollback message retained honestly in migration-initial.json. Short explicit FK fixes it. No populated source/audit removed.

```mermaid
erDiagram
 statement_imports ||--o{ statement_parse_runs : extracts
 statement_parse_runs ||--o| bank_statements : interpretation
 bank_statements ||--o{ statement_corrections : replay
 bank_statements ||--o{ statement_approvals : transitions
 bank_statements ||--o| approved_statement_snapshots : freezes
 approved_statement_snapshots ||--o{ statement_transaction_links : contains
 bank_transactions ||--o{ statement_transaction_links : deduplicates
 bank_accounts ||--o{ bank_transactions : isolates
```

Seven new tables: parse run UUID/import/actor/request hash/mapping/status/engine/version/progress/encrypted result/result hash; statement UUID/unique run/import/company/account/environment/source hash/period/currency/exact opening+closing/encrypted rows/checks/maker-reviewer-approver/status/version; corrections UUID/statement/actor/version/reason/encrypted before+after/hash; approvals UUID/statement/actor/action/version/source hash; approved snapshot UUID/unique statement/request version/namespace/period/source+content hashes/encrypted payload/distinct actors; canonical transactions UUID/account/date/currency/exact debit-credit-balance/encrypted reference-description/native-ID/reference hashes/fingerprint/first snapshot; links snapshot+source row PK/transaction FK and unique snapshot+transaction. Nullable unique approved_import_id prevents multiple approved interpretations. Thirteen triggers protect completed parse and approved statements and append-only snapshots/transactions/links/corrections/approval history. Restrictive FKs retain actors/source. DEC20,4 strings/BCMath, no float money. SAP numeric decimal/exponent JSON lexemes preserved before decoding.

Every transition locks fresh actor/roles/company, source import and statement; approval additionally locks account and source evidence, checks version/reviewer permissions/signed review/full audit chain, recomputes validations and overlap/boundary agreement. Parse result hash + signed completed event + append-only corrections replay must reproduce current rows. Raw mutable draft edits cannot pass. Atomic audit failure rolls back state/snapshot/publication. Canonical key account+nativeID or date/ref/debit/credit/balance/currency fingerprint; ambiguous duplicate within statement blocks rather than guessing.

Routes under existing auth/active/CSRF: POST parsing/imports/{UUID}/request, GET parsing/runs/{UUID}, GET parsing/imports/{UUID}/pages/{1..50}; POST statements/{UUID}/correct|submit|review|return|approve. Company-scoped existence queries and service authorization; Admin configuration not finance bypass. Status excludes result, private path and PII. Download/preview/source view audited, no public PDF. Private PNG cache binds source UUID+SHA+page and schema root; shortened hashed cache/native temporary paths avoid Windows MAX_PATH (browser discovered original292-character temporary path). Source hash rechecked, bounded rendering, no iframe policy relaxation. Native temp cleaned.

Audit actions parse.queued/started/completed/failed, statement.viewed/page_viewed/corrected/submitted/reviewed/changes_requested/approved/snapshot_completed/superseded/action_denied, preview.blocked and operation.rejected. Hashes/IDs/counts/status only; source rows encrypted. No original statements, credentials or token logged.

Parser actual capability limited to supported CSV/XLSX header or PDF line grammar. Unknown metadata/rows/pages/currencies remain incomplete. Corrections PDF text/OCR only; no new native IDs. OCR reference ambiguity and null confidence require human inspection. No automatic confidence/financial verification inferred. New dependency smalot/pdfparser2.13.1, explicit ext-bcmath/ext-zip; Laravel unchanged. Composer platform check executed. Synthetic 1k/10k extraction+validation baseline ~72ms/~519ms, peaks24/44MiB, not end-to-end DB throughput or100k certification.
