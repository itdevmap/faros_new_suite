# Jatim import6f42fb5c validation investigation — 11 December 2026

User corrected the bank identity from Panin to Jatim and explicitly confirmed DD/MM/YYYY. Existing master is JATIM, so no source/account master edit is required. Path retains the original investigation name for continuity.

Before changes: inspect only the reported Panin import, its original-file integrity, scan/parser history, actual failed checks and sanitized source structure. Related menu is Rekening Koran parsing/review; Bank/WC eligibility is indirectly dependent and must retain existing approval/coverage rules. Initial ownership is this review, a read-only exact-prefix diagnostic helper, and docs/evidence/panin-validation/2026-12-11. Do not alter runtime code, source mapping, original file, finance state, period/date convention or approval until a concrete parser defect is established. Preserve dirty previous work.

Acceptance: identify actual rather than assumed38% blockers, separate bank layout support from genuine missing metadata, and provide actionable verified result. Any required adapter change needs a written scoped extension, focused tests/negatives and authorized new parse attempt with original history retained. No SAP calls/writes, migration or unrelated queue processing. Rollback initial helper/docs only; never delete original files/history/audits.

## Controlled implementation scope before runtime changes

Actual CSV is clean, parser completed22candidate rows with all22invalid_date. Posting Date has DD/MM/YYYY HH:mm:ss; source also includes explicit English Period and Starting/Ending Balance, Account:number/name(currency), and original header typo Crrency. Current master matches user-corrected Jatim. Extend only CsvAutoMapper.php and StatementParser.php for source-grounded metadata aliases, strict date+time reading (preserve original time in raw inventory), explicit source currency column and exact account-token extraction. No default currency/period/identity from master, no date guessing, no bank alias/master changes. All conflict, invalid-time, wrong-account/currency/amount/balance/period/duplicate gates remain. Original-period presence to be evaluated after correct extraction, not assumed absent.

Ownership adds new focused adapter tests and scoped reparse/browser evidence helpers; no schema/migration. Reuse signed explicit dmy mapping and existing queue workflow; a new attempt preserves the completed incomplete one. Acceptance: actual22 rows normalize or exact remaining row errors retained, metadata follows original labels, all required checks calculated honestly, no financial approval or SAP write. Test existing BCA/CSV export and date-order/approval evidence negatives; directly related shared parser/workflow tests only. Rollback only owned preimages/deltas; retain all populated attempts/original hashes/audits.

Further concrete finding before footer change: the22nd candidate is a final undated totals row containing only debit/credit/balance. Its debit/credit equal the sums of the21real records, and balance equals last transaction/explicit closing; no identity/date/currency/reference cells. Extend adapter to recognize this exact Posting Date/No/currency/debit/credit/balance layout only after exact decimal reconciliation. Preserve original footer cells as a signed derived CONTEXT annotation for RowInventory.php (one directly related added ownership); mismatched/other undated rows remain rejected, never dropped. No metadata/range inference from footer.

## Implemented result and impact

Actual original import `6f42fb5c-9ca0-4925-b5da-8f17fdfd2f96`, company1/account5/Production/JATIM, was reprocessed through the existing authorized queue. New attempt `c889e525-df1a-4bfd-814b-a259935108f2` completed: **21 transactions, Parsing100%, Validasi100%, 13/13 required checks**, submitted for review by the existing policy. Original checksum still matches; all18 document-related audit events authenticate. Old run `c6bdba60-66df-4bc7-8dbe-31544cc7dbc9` and original bytes remain. Inventory has30 source records,21 accepted transactions,0 rejected/duplicate/unresolved; the verified final totals row remains signed context, not a transaction. This is system validation/review submission, not financial approval or SAP posting.

| Component / ownership | Change | Impact / verification |
|---|---|---|
| `faros-app/app/Services/Parsing/CsvAutoMapper.php` | Strict source-grounded Account/Period/Starting-Ending Balance and Crrency/Reference No aliases; confirmed date+time; exact reconciled footer | Shared CSV formats tested; no metadata supplied from master |
| `faros-app/app/Services/Parsing/StatementParser.php` | Explicit source currency support and malformed-currency rejection | Existing currency-less layouts retained; mixed currency not silently replaced |
| `faros-app/app/Services/Parsing/RowInventory.php` | Preserve verified original totals row as CONTEXT/NON_TRANSACTION | Signed inventory integrity and original raw cells retained |
| `faros-app/tests/Feature/JatimCsvMappingTest.php` (new) | Nine adapter scenarios including invalid time, missing period, account/currency conflicts, mismatched totals | Synthetic only |
| `faros-app/tests/Feature/CsvDateOrderWorkflowTest.php` | Add Jatim signed-inventory workflow case; retain previous seven cases | Normal request/execute/evidence flow; no HTTP SAP request |
| `faros-app/resources/fixtures/parsing/statement-jatim-layout-synthetic.csv` (new) | Explicit synthetic two-transaction export fixture | Guarded test database only, never actual finance |
| `scripts/panin-validation-status.php` (new) | Exact-import read-only redacted integrity/structure diagnostics | No raw bank identity/narrative/amount logging |
| `scripts/jatim-csv-reparse.php` (new) | Exact-import/source/permission/scan guarded idempotent dmy request | Existing queue API; no direct source-check or approval override |
| `scripts/jatim-csv-browser.py` (new) | Isolated normal-login browser verification | Existing browser transport reused; credentials environment-only |
| This review, guide, decision/handover, `docs/evidence/panin-validation/2026-12-11/` | Scope, provenance, screenshots and results | Earlier task evidence/dirty work preserved |

No schema/migration changes, no ERD/data dictionary delta. Existing migration status inspected; no migration executed. Relationship flow remains:

```text
StatementImport (original private file + signed clean scan)
  -> StatementParseRun (signed explicit dmy mapping + new attempt)
  -> original source records -> RowInventory (accepted transactions / verified context)
  -> BankStatement draft -> 13 required checks -> submitted review
  -> separate existing approval -> eligible bank/cut-off workflows
AuditEvent authenticates transitions and source evidence.
```

Only Rekening Koran parsing/review runtime is affected. Bank Reconciliation and Working Capital consume approved evidence via unchanged gates; they are not approved or recalculated by this repair. No SAP client, business document, source/master/role/permission policy, reconciliation or budgeting runtime changed. Tests assert Http::assertNothingSent in the added workflow; actual repair invokes only FAROS parsing and existing review submission. This is not a full business UAT or all-bank format certification.

## Executed focused verification

| Evidence | Result |
|---|---|
| `adapter-footer-tests.txt`: JatimCsvMapping, CsvAutoMapping, CsvExportValidation, BankCsvContentValidation, CsvRecordKindV2 | 36 PASS /146 assertions |
| `integration-tests.txt`: CsvDateOrderWorkflow | 8 PASS /32 assertions |
| `related-tests.txt`: ParserPhase05, StatementWorkflowPhase05, ParseProgressAutoSubmit, ImportInventoryV2 | 38 PASS /247 assertions |
| Total unique final automated tests | **82 PASS /425 assertions**, no skips in these runs |
| PHP lint, three owned runtime files, two tests and two PHP helpers; git diff --check | PASS; only pre-existing line-ending normalization warnings |
| `browser/results.json` | **10 actual browser checks PASS**, no JavaScript errors, isolated browser closed |
| `browser/history-details.png`, `desktop.png`, `mobile.png` | Desktop1672x941/mobile390x844 visually inspected; correct100%/21 rows, no page overflow, existing scrollable mobile tabs retained |
| `final-status.json` | Original integrity, all signed audit events, current completed attempt and inventory verified |
| `runtime-final.json` | Scanner ready, managed intake/parsing worker healthy, own queues drained;16 unrelated reconciliation_batches jobs retained |

Focused negatives cover ambiguous dates without explicit confirmation, impossible time, source account/currency conflict, missing period, out-of-period rows, mismatched totals/footer with a nonempty reference, inventory/evidence integrity, permission/source isolation and approval gates in related suites. No repeated/full application sweep. Earlier intermediate adapter run is provenance only and is not added to the unique count.

Read-only regression on original BCA files: source3 remains109transactions/100%/submitted review; source4 remains7transactions/92% because original report period is absent. Both original hashes and their audits remain valid. Do not invent a period to raise source4 to100%.

## User guide, limitations and rollback

Refresh **Rekening Koran -> Riwayat**, select the appropriate Production company scope, then open import `#6f42fb5c` through **Lihat Hasil / Preview**. It now shows21/21 transactions,13/13 checks and Diajukan review otomatis. Review and financial approval remain separate. For similar ambiguous CSVs, select confirmed DD/MM/YYYY in Spreadsheet Mapping before requesting a new parse; timestamps may include HH:mm:ss but source time remains in raw evidence. Do not edit the bank original or convert the final total into a transaction.

Automatic footer treatment is intentionally narrow: only the recognized export structure with blank non-money footer cells and exactly reconciled debit, credit and last balance. Other/mismatched undated rows stay visible as rejected/unresolved evidence. No period is derived from first/last transaction or the footer. This file's explicit Period label is present and read correctly.

Rollback is scoped to the three owned runtime deltas and added test/helpers/docs; preimages under the evidence directory preserve the starting dirty state. Never restore whole repository files across previous CSV changes or independent commit a4f6739. Reload the managed intake worker if rolling back runtime; retain source bytes, all attempts/inventory/audits and submitted statement. Any later financial correction must use existing authorized review/revision workflows, never delete history or change approval flags directly. No production deployment performed; change verified in the existing local FAROS instance reading the selected Production source.
