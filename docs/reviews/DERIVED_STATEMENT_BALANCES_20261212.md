# Source-backed calculated bank statement balances ? scope before coding

User explicitly authorizes derived opening/closing so validation can complete when evidence supports it. Existing actual Panin importf7283b98/signeddmy b6e60ab4 has39valid rows and10/13checks; original statement draft, no approval/snapshot. Raw source carries explicit period, account,currency, Total Mutasi Debet/Kredit and Frekuensi Debet/Kredit. These independent source totals/counts must reconcile before completeness is accepted; last transaction date alone is not proof of full report coverage.

Ownership: new DerivedStatementBalances pure service; StatementParser post-normalization hook; StatementValidation proof recheck; StatementParsing XLSauto parser version; review Blade provenance notice; new focused tests/helpers/docs. Preserve pre-existing dirty CSV/date/period/role/public UI work; preimages/SHA, contextual rollback only. No migration/drop/source rewrite/phase advancement/SAP write or approval engine change. Financial numbers Decimal strings only.

Acceptance: opening=first running balance+first debit-first credit; closing=last chronological running balance; require native explicit valid period/account/currency, nonempty clean rows, exact source totals and counts, chronology/period membership, all-row running balances and unique IDs. Do not overwrite printed balances, derive from incomplete/ambiguous/duplicate/unknown rows, or infer arbitrary cutoff. Preserve original source and store derived-fields/basis/proof in signed encrypted parse result. Recompute proof at validation, display Dihitung dari mutasi. Reparse exact authorized existing Panin with dmy through current queue;13/13only if actual checks pass; auto-submit review is existing policy, never financial approval.

Impact: Rekening Koran upload/parsing/inventory/review and downstream approved Bank/WC source consumers. Test parser, source completeness/security/provenance, workflow/immutable snapshot boundaries; no unrelated AR/AP sweep. Relation Import?ParseRun(signed result+proof)?Statement?ApprovedSnapshot(parse_run_id) unchanged. No ERD table change; add result dictionary to delivery docs. Original pending/draft evidence remains and only new attempt supplies revised interpretation.


## Delivery and actual result

Root cause: Panin report has running balances and independent totals/counts, but no labelled opening/closing values. Earlier parser left those NULL, correctly holding three checks. New exact calculation does not equate first posttransaction balance with opening. Source period remains explicit bank report period; transaction dates never manufacture coverage.

Actual authorized local import f7283b98, bank account6/Panin, company1/SMA, persisted namespace **Production** retained (APP_ENV local). New run **1da98e64-514e-48aa-be56-a42ea032e1ff**, parser faros-xls-auto-v2.2; statement **79a0fb47-0694-492a-8e53-29958535ee8b**. User-confirmed dmy unchanged. Completed39/39 parsing100%;13/13 validation100%; automatically submitted for review exactly once. Approved snapshots0; canonical transactions from this new statement0. Original checksum unchanged, failed48f29735 and completedb6e60ab4 retained; former draft marked superseded by existing audited workflow. No manual approval, source/environment remapping or SAP HTTP/write. Empty intake/parsing queues and managed healthy worker25260 ->9384 after cooperative reload; unrelated reconciliation queue retained.

Signed parse.completed hash authenticates the encrypted result including derivation proof. Date confirmation and auto-submission signatures authenticated. StatementEvidence recomputes derivation during validation. Source totals and counts, chronology, row completeness, all-row balance checks, currency, identity, duplication guards and printed-balance conflicts remain fail-closed. Existing posted/approved records are not reinterpreted. Only this import reparsed through normal authorization and queue.

## Owned files

Runtime:
- faros-app/app/Services/Parsing/DerivedStatementBalances.php (new pure proof/calculation)
- faros-app/app/Services/Parsing/StatementParser.php (post-normalization hook)
- faros-app/app/Services/Parsing/StatementValidation.php (proof recheck)
- faros-app/app/Services/Parsing/StatementParsing.php (Excel auto parser version2.2)
- faros-app/resources/views/workspace/operations/statement-review.blade.php (provenance include)
- faros-app/resources/views/workspace/operations/derived-balances.blade.php (escaped basis/formula/row range)

Tests: DerivedStatementBalancesTest new; focused additions to ExcelAutoMappingTest and ExcelImportWorkflowTest. Helpers: scripts/derived-balances-{dry-check,reparse,status,worker-state,worker-reload,verify,preview,screenshot}, appropriate php/ps1/py extensions. Evidence/preimages/contextual patch and manifests in docs/evidence/derived-statement-balances/2026-12-12. Documentation: this review, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG, guides/BANK_EXCEL_IMPORT and USER_MANUAL_BANK_STATEMENT.

## Validation evidence and scope

69 unique latest focused tests /313 assertions PASS (test-summary.json + three XML files, per-test latest result). Covers exact debit-first/credit-first opening; source missing/conflicting totals/counts; incomplete rows/unknown lines; broken balances; wrong order/period/currency; duplicate native IDs; printed balance preservation; proof/metadata/row tampering; XLS and XLSX extraction; scan/permission barriers; source inventory; CSV/date confirmation regressions; 100% progress, one automatic submission and no financial approval. First integration fixture mistakenly put summary footer into date column and stayed draft as designed; fixture now models actual numbered Panin layout. One shared test database deadlock in setup was isolated and rerun successfully. Original failed/error XML retained, not relabelled pass. No full application sweep or unrelated AR/AP/WC engine edits.

Dry-check uses original read-only private copy (hash guarded) and real ClamAV scan. Actual verification.json and status-completed.json record no financial amounts/PII. Screenshot derived-balances-actual-blade.png shows authorized actual persisted progress and runtime provenance components in static Chromium; **not an authenticated whole-page browser test or business UAT**. Viewed screenshot:39/39,13/13,100%,Diajukan review otomatis,source rows8-46. Runtime HTTP fixture also verifies notice appears in full workspace. Canonical UAT checklist unchanged.

## Payload dictionary and relationships

No table/migration/ERD changes. Unchanged chain: StatementImport -> StatementParseRun -> BankStatement -> ApprovedStatementSnapshot -> BankTransaction. No snapshot/transaction until normal approval.

Additive encrypted parse result key balance_derivation:
- version=1; method=running_balance_with_printed_totals_and_counts.
- fields: missing metadata fields actually supplied (opening and/or closing).
- opening,closing,total_debit,total_credit: exact DECIMAL(20,4) strings, never floats.
- transaction_count,first_source_row,last_source_row,counts.debit/credit: source coverage identifiers/counters.
- period_start,period_end,currency: explicit report scope, not inferred transaction range.
The original report text remains in signed result; proof is recomputed against text+normalized rows, signed hash and existing source integrity. Approved snapshot already points to parse_run_id, so no separate balance mutation or detached proof table.

## Operations, limitations, rollback

User refreshes Rekening Koran -> Riwayat Import -> Lihat Hasil/Preview for documentf7283b98; no re-upload needed. Both percentages100%, review auto-submitted. Continue Review Bukti then financial approval using authorized independent actors; this document's Production namespace is not eligible for Testing one-account exception. No approval performed by this task.

Derivation currently requires the supported Total Mutasi Debet/Kredit plus Frekuensi Debet/Kredit report footer and nonempty valid rows; other layouts/empty reports remain incomplete when opening evidence absent. No arbitrary cutoff, zero fallback, legacy approved recalculation or broad Production deployment. Rollback only owned.patch hunks/new files after checking concurrent edits, revert parser version hook/proof together and reload intake worker cooperatively. Retain real new attempt, signed proof, auto-submission, source file, queue/audit history; do not restore entire dirty files or delete financial history. No new phase or renewed implementation approval gate.
