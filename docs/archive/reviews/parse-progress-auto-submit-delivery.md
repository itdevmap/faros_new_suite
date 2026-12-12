> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Persentase parsing/validasi dan Submit Review otomatis — 17 November 2026

Status: implemented and tested, ready for user review. Authority: latest explicit user request, approval keuangan tetap terpisah. Scope/rollback/ownership written before coding in [plan](parse-progress-auto-submit-plan.md). Standing focused-impact instruction from AGENTS applied; no new phase/module or SAP action.

## Hasil aktual

Existing CSV import1cf8ae3b: **Parsing100%,259/259transaksi; Validasi100%,13/13pemeriksaan wajib; Validasi Sistem Lulus; submitted / Diajukan review otomatis**. Checksum unchanged. Catchup called twice: one submitted event, zero approved snapshots before/after, audit valid. Original file, previous parse runs and approval history retained. No reparse, re-upload, approval, reconciliation or SAP posting. [Actual sanitized evidence](../../evidence/parse-progress-submit/2026-11-17/existing-submit.json), [repeat/idempotence](../../evidence/parse-progress-submit/2026-11-17/existing-submit-repeat.json).

User now refreshes the page, then **Rekening Koran → Riwayat → Lihat Hasil / Preview**. No Submit Review click needed for this file. Independent reviewer and approver continue the existing workflow.

## Definisi persentase dan automation

Parsing telemetry uses actual processed/known row counts for CSV/XLSX, or available page progress for PDF/OCR. While preparing/extracting a spreadsheet with unknown row count, bar is indeterminate and says denominator unknown; no fake timer or forced delays. Structured rows update every25rows and on the last row. Live percentage floors and caps at99until authentic completed result is committed;100comes only from encrypted persisted result plus signed parse/scan evidence and current source checks. CSV progress is not derived from file size or assumed pages=transactions.

Validation percentage is **strict true checks / all mandatory checks**, floored. Current13mandatory checks: account identity, currency, period/cutoff, opening/closing balances, unambiguous headers, source environment, all rows read, pages complete, valid row values, running balance, closing equation, unique transactions. Missing/false/null/string-true does not pass.12/13=92%, not100. Additional future checks count too. This is coverage of required checks, not an accuracy/confidence probability. Unknown validation displays0%/Belum dinilai until evaluated.

UI shows separate bars/percentages/counts and safe state in history, selected document and parse-run history. Scoped JSON endpoints expose the same values, private/no-store. Polling continues briefly between parse commit and automatic submit; bounded60second wait prevents infinite polling if a worker crashes in that gap. Status reads never mutate financial state. Cached progress is ephemeral, environment/database/run-isolated and display-only; cache failure cannot authorize a submission or fabricate completion.

Queue ParseStatement completion calls StatementAutoSubmit. It reauthenticates signed persisted evidence, recalculates checks, locks current actor/import/statement, requires initial maker-owned draft without corrections, checks100/100, and calls **existing StatementWorkflow.submit**. That method still enforces current company permission, expected version, pending reparse exclusion and ApprovalPolicy binding. Returned, superseded, reviewed or approved documents are not automatically resubmitted. Repeated/concurrent attempts do not duplicate submission. No direct state update to submitted bypasses the workflow.

Successful auto action adds statement.auto_submitted after the existing submitted/policy audit; blocked action records safe statement.auto_submit_blocked and preserves completed parsing. Incomplete validation stays draft. UI explains holds; full percentages never override missing authorization or policy requirements. Source/checksum/metadata/normalized-row tampering fails closed. Financial review/approval methods, matching engine, snapshots and bank transaction creation are unchanged.

## Focused tests and limits

Impact scope: Rekening Koran upload/history, parsing/mapping, review/approval; direct Bank Reconciliation approved-source consumers. Shared PDF/XLSX parsing progress compatibility checked because parser facade is shared. No unrelated AR/AP/WorkingCapital/Report/Admin sweep and no full application suite claim.

**52selectedtests/458assertions PASS**,0fail/error/skip: new automatic submission tests plus ParserPhase05, ParsingHttpPhase05, StatementWorkflowPhase05, BankHttpPhase06 and IntakePhase04. After closing a commit-to-submit polling race, **10focusedtests/40assertions PASS**; overlaps previous set, not62unique. Covers actual job auto-submit once, no bank posting/snapshot, maker cannot review, honest0/25/99/100, strict mandatory checks, incomplete source despite forged mutable flags/live cache, checksum tampering, revoked scope, pending reparse, restrictive ApprovalPolicy denial, polling until submission, immutable completed-result source checksums and rejection of mismatched in-memory source linkage. Earlier fixture-helper name conflict and an incorrect expected HTTP redirect were corrected;403was the correct preserved permission denial. Final artifacts report only final results.

[Selected JUnit](../../evidence/parse-progress-submit/2026-11-17/final-tests.xml), [poll/auto tests](../../evidence/parse-progress-submit/2026-11-17/progress-tests.xml), [browser evidence](../../evidence/parse-progress-submit/2026-11-17/browser/results.json), [gallery](../../evidence/parse-progress-submit/2026-11-17/index.html). Browser **25PASS/0FAIL,7PNG** uses synthetic data with real ClamAV and database worker on private Testing transport; no user financial values in screenshots. Old Testing jobs retained, owned QA transport drained/dropped and synthetic identities/grants/company retired. Desktop/mobile percentages and automatically submitted state checked; financial approval remains pending. Capture geometry is checked separately from no-body-overflow.

## Files/data/audit/rollback

New: app/Services/Parsing/ParsingProgress.php, StatementAutoSubmit.php, tests/Feature/ParseProgressAutoSubmitTest.php, existing-document guard scripts/submit-existing-csv-validated.php, browser runner, parse-progress Blade partial. Updated: ParseStatement job, StatementParsing callback, structured StatementParser row telemetry, StatementValidation mandatory-name contract (same financial checks), ParsingController status, IntakeRuntime status presentation, parsing config, statement-review/history Blade, operations-v3.js and scoped CSS. Source-before archive/hash and preservation.json document ownership; source outside owned files and all historical migrations retained.

No migration/table/relationship changes:18historical migrations unchanged. Live counters are20minute cache telemetry; completed results and workflow remain on existing tables. Existing relationships:

```mermaid
flowchart LR
    I[Immutable clean StatementImport] --> P[StatementParseRun]
    P --> D[BankStatement draft + encrypted result]
    D --> G[Fresh signed proof + all required checks + current policy]
    G --> S[Existing Submit Review]
    S --> R[Independent Review]
    R --> A[Independent Approval + existing snapshot/transactions]
```

Source and financial proof are separate from progress counters. New response/telemetry fields: parsing_percent, processed, total(nullable), unit, validation_percent, checks_passed, checks_total, validation_state, submission_state, statement_status and poll_submission. No PII/credentials in telemetry/audit. statement.submitted continues to identify original maker, with a separate automation marker; it is not recorded as human review/approval.

Rollback: disable FAROS_AUTO_SUBMIT_ON_VALID and restart owned worker; restore only owned source deltas after checking current hashes. Keep submitted status/version and audit history; do not manually turn submitted back to draft or delete evidence. Current web8871 retained; worker restarted onto latest code. Default enable flag needs no credential/env reset. Scheduler/scanner maintenance remains per Windows guide.

Limitations: an intermediate percentage may not be visible for a small/fast file between5second polls; no artificial delay added. Validation becomes meaningful after the full evidence check;0/Belum dinilai is not a failed result. Incomplete/ambiguous sources, missing rights, corrections or restrictive policies can hold submission; independent financial approval never automated. Prior EICAR/Production/SAP-live limitations are unchanged and not claimed fixed here.
