# CSV missing-period repair — 12 December 2026

## Scope before implementation

User asks to fix remaining92% on original90a5e2a8. Current verified seven transactions pass12/13 checks, only absent explicit statement period. Existing system has no supported way to record a bank download selection as supplemental, attributed evidence. Bank original is not defective solely because its export omits that header. Never invent dates from min/max transaction or conflate data accuracy with check completeness.

Implement within existing Rekening Koran CSV reparse form/request/queue/evidence. Reuse encrypted immutable mapping/result and signed AuditEvent; no new table/migration. User confirmation of exact export period is required before applying it to the real file; question pending, no guessed date or auto financial approval. Actual account verified BCA masked2133/company1/Production/account4. Initial source/current history unchanged until confirmation supplied.

Ownership: StatementParsing.php (input and signed supplemental confirmation), new CsvPeriodConfirmation.php (source-bound supplement/replay integrity), StatementEvidence.php (verify supplement), ParsingProgress.php and parse-progress.blade.php (separate content and period explanation/action), statement-review.blade.php (existing style form/provenance), OperationMessage.php (specific failures), new focused test and task evidence/helpers/docs. Preserve previous dirty work and independent commits; preimages in docs/evidence/csv-period/2026-12-12. No other menus/runtime ownership.

Acceptance: confirmed strict ISO ordered nonfuture period<=366days, explicit checkbox; no missing-half/unknown keys/no confirmation; CSV auto only; permission/clean-scan/immutable-source checks retained; signed actor/company/source mapping prevents tampering; explicit source period cannot be overridden; actual row membership still required. A correct confirmation can complete13/13 and existing policy auto-submits review only; any other validation failure remains blocked. Raw original and old versions remain immutable. UI gives direct action plus clear period provenance, desktop/mobile no overflow. Legacy BCA/Jatim complete/partial histories and shared approval/permission/inventory gates tested. No SAP calls/writes or actual source4 mutation without supplied period.

Related impact: Rekening Koran Mapping/Preview/Riwayat/Review directly; approved bank evidence consumed by Bank/WC indirectly, unchanged approval/SoD/cut-off gates. No AR/AP/Dashboard change; focused parser/evidence/workflow tests only. Existing import->run(mapping/result)->statement->separate approval/snapshot graph and AuditEvent reused; no schema/ERD delta.

Rollback: owned hunks/new class/view/test/helpers only, never whole-file reset over preceding CSV work. Retain original, signed parse attempts/confirmation events and any subsequent submitted versions. Reload managed worker after runtime change; keep other services/queues. Do not delete immutable evidence or force financial flags. Existing migrations inspected; no DDL executed. Implementation already authorized, no repeat phase gate.

Before final UI change, extend ownership to existing public/js/operations-v3.js polling fields only: newly separated content/period states must follow server responses while the parser finishes, without stale displayed metadata. Preimage saved; no other polling/job flows changed. User explicitly confirmed account4 export period1–10December2026 during implementation; real reparse is now authorized with that exact supplemental evidence. Read-only trial confirms all13checks including row membership.

Visual inspection adds one scoped ownership: public/css/operations-v3.css for the period-confirmation checkbox only, using inherited font/colors and existing layout tokens. Existing generic form input rule gives a checkbox inappropriate full-row sizing. Fix within #csv-period-confirmation only; preimage retained, other form styling unchanged.

## Delivered behavior and actual result

Original source4 CSV intentionally remains unchanged. Its explicit export period is absent; user confirmed1–10December2026 for BCA masked2133. New signed mapping supplements only missing CSV period, with basis `user_confirmed_bank_download`, source checksum, exact dates and signed actor/company-bound `parse.period_confirmed` audit. Source period already present cannot be overridden. All original row/identity/currency/balance/duplicate checks and actual period membership run normally; confirmation does not grant financial approval.

Existing authorized request created run **b3ab0b2b-badc-4f4e-b777-9d68737f0471**, completed12December2026 09:39:34WIB: **7transactions, Parsing100%, Validasi100%,13/13**, automatically submitted for review by existing policy. Original incomplete92% versions remain immutable and superseded; old scores stay historical. Both original BCA file checksums and all document-related audits verify; source3 remains109/100%. Jatim remains21/100%, original checksum/audits valid. No SAP call/write, master/source/role/schema/approval-policy change or public production deployment. Local instance with selected Production business source only.

The UI separates **Isi transaksi** and **Periode laporan**. For missing periods, it explains percentage is check completeness rather than CSV accuracy and links directly to the existing Spreadsheet Mapping section. Empty date fields never default to transaction bounds. Checkbox requires explicit confirmation. The completed view identifies supplemental download-period provenance, while source-derived periods retain their own label. Re-reading via the main auto form preserves an existing confirmed period in a new audited attempt. Polling updates these labels from the same server response. Existing green UI/cards/navigation retained; checkbox sizing corrected only within the new section.

## Changed files and relationships

Eight existing runtime files: `app/Services/Parsing/StatementParsing.php`, `StatementEvidence.php`, `ParsingProgress.php`; `app/Support/OperationMessage.php`; `resources/views/workspace/operations/statement-review.blade.php`, `parse-progress.blade.php`; `public/js/operations-v3.js`, `public/css/operations-v3.css`, all under `faros-app/`. New runtime class: `faros-app/app/Services/Parsing/CsvPeriodConfirmation.php`.

New test `faros-app/tests/Feature/CsvPeriodConfirmationTest.php`; new exact-import scoped helper `scripts/csv-period-confirmation.php` (read-only by default, explicit --request queues the exact confirmed range), isolated browser helper `scripts/csv-period-browser.py`; this review, existing manual/decision/handover entries and task evidence. No changes to original import, migrations, table relationships or data dictionary. Independent modifications to composer and earlier CSV files observed during work are preserved and outside ownership.

```text
Original StatementImport + signed clean scan
  -> normal permission-checked reparse request
  -> immutable StatementParseRun.mapping.period + signed AuditEvent
  -> parser reads original unchanged
  -> source-bound period supplement only when original period absent
  -> immutable encrypted result + signed hash -> inventory + new BankStatement
  -> all13 checks, including row dates inside confirmed range
  -> existing review submission -> independent review/approval -> snapshot eligibility
```

No migration required; existing schema already supports encrypted mapping/result and append-only audits. Review/approval still authenticates mapping, source, result and period confirmation; forged/removed confirmation fails closed. Existing approved-source locks, cut-off, currency/source isolation, overlap/duplicate and snapshot rules remain.

## Focused verification and provenance

| Evidence | Result |
|---|---|
| `confirmation-tests-final.txt`: CsvPeriodConfirmationTest | **9 PASS /55 assertions** |
| `confirmation-tests-corrected.txt`: CsvDateOrderWorkflowTest subset | **8 PASS /32 assertions**; combined run also had original8confirmation cases, not counted twice |
| `related-tests.txt`: ParseProgressAutoSubmit, StatementWorkflowPhase05, ImportInventoryV2, BankCsvContentValidation | **36 PASS /206 assertions** |
| Unique final automated total | **53 PASS /293 assertions**, no skips |
| `browser/results.json`, desktop/mobile/history/form captures | **12 actual browser checks PASS**, no JS exceptions; own browser closed |
| `actual-dry-run.json`, `actual-request.json`, `actual-final-status.json`, `jatim-final-status.json` | Exact period, all13checks, current result, original hashes and authenticated audits |
| PHP lint of owned PHP, git diff --check | PASS, pre-existing line-ending warnings only |

New negatives include missing/empty/half/unconfirmed/invalid/reversed/future/>366day/unknown-key periods, out-of-period transactions, incorrect closing balance, original source-period override, pending mapping tamper, removed confirmation/forged result, denied company permission and unsupported manual mapping. HTTP form submission normalizes checkbox1 to boolean true, persists provenance and submits review without approval or bank posting. Existing date-order/Jatim inventory, malformed source, SoD/permissions/source namespace/immutability/approval negatives retained. No unrelated full-suite or business-UAT claim; canonical checklist untouched.

Initial test run failed6cases because Laravel accepted validation implicitly required the checkbox even when no period was supplied; corrected conditional exclusion for absent period and reran successfully. Preserve initial failure log. A later own confirmation rerun overlapped the shared test database with the related suite; stopped only that owned rerun and ran the final9cases sequentially after the related suite completed. Interrupted run is not a pass; shared-test-DB overlap is not recommended. Node CLI was unavailable, so no node --check pass is claimed; actual browser loaded the JS module without exceptions. Responsive screenshots inspected at1672x941 and390x844; no page overflow, existing internal tab/table scroll retained. Form-only captures exclude raw transaction narratives.

Managed local intake worker gracefully stopped idle and restarted to load runtime, healthy afterwards; scanner ready, own intake/parsing queues drained and unrelated16reconciliation_batches jobs retained. Other services retained. Source3/Jatim result unchanged. Final evidence/patch/preimages/hashes under `docs/evidence/csv-period/2026-12-12/`.

Final read-only queue observation also contains one unrelated SAP job; it was not requested or processed by this task. Additional independent edits to intake/extractor/view files appeared during verification and are preserved outside ownership. Evidence manifest handles PowerShell UTF16 Tee logs and UTF8 JSON explicitly; initial manifest decode retry did not change application or financial data.

## User guide and limits

Refresh **Rekening Koran -> Riwayat** and open original `#90a5e2a8`: current run `#b3ab0b2b` shows100% and Diajukan review otomatis. Old92% records are historical. No re-upload is needed. For another original bank CSV without a period, open **Lihat Hasil / Preview -> Konfirmasi periode unduhan bank**, enter the actual bank download selection, check the confirmation and choose **Simpan Periode & Validasi Ulang**. All checks execute on a new attempt; any wrong date range or other defect keeps validation incomplete. Review and approval remain separate.

This supplement records the authorized user's statement, not independent cryptographic bank-origin proof. Independent source review remains required. It does not change raw CSV, invent no-transaction days, authenticate bank ownership or automatically grant SAP/Bank/WC financial status. Initial support is automatic CSV with readable complete transaction dates; other file types/short dates requiring absent year metadata still need appropriate source/parser support. No blanket bulk confirmations. Rollback as scoped above; preserve all now-populated confirmation/run/result/audit records. No further input needed for this exact document.
