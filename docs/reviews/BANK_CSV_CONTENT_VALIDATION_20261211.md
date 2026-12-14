# Bank CSV content versus period validation — 11 December 2026

## Scope, ownership and acceptance before code

User clarifies import90a5e2a8 is an original bank download, not a malformed user-created CSV. Previous verified reading has seven normalized transactions, exact running/closing balances and confirmed DD/MM/YYYY, but no report-period label. Current StatementValidation makes row_values false solely because period is false, conflating intrinsic row validity with unavailable coverage metadata and counting one cause twice.

Extend only StatementValidation.php and ParsingProgress.php to separate intrinsic row checks from known-period membership and explain the missing-period state. Source-period check remains required; no fabricated report dates, no full/closing coverage claim and no financial approval bypass. Ownership also includes focused tests, scoped existing reparse/browser helper adjustments, evidence/docs/handover. Preserve dirty previous work and independent a4f6739 commit. No schema/migration, SAP operation, bank/AR/AP/WC calculation or permission change.

Acceptance: missing report period alone does not mark otherwise valid transaction values invalid; known-period outliers, invalid/future/unordered dates, row amount errors/currency/duplicates and balance failures retain proper failures. Overall validation remains false when period is unknown. UI says transaction content is valid but export-period evidence is absent. Reprocess only original account4 via existing authorization/audit/queue, retaining old attempts and original bytes. Account3 and approved statements with complete period retain current results.

Impact: shared validation feeds original statement review/approval and derived Bank/WC eligibility. Exercise period, amount, duplicate, source/permission/approval negatives in directly related tests; do not run unrelated modules. Existing import→parse→statement→snapshot relationships unchanged. No data dictionary/DDL delta. Rollback only owned code deltas/preimages; retain all populated attempts/audits and original private files. Do not force approval or revert shared work.

## Outcome

Actual new run **4fe7e229-b0d3-4e18-b1f5-ac36bbf27221** completed for the same account4 original, with signed dmy and revised validation semantics. Seven transactions normalize without errors; intrinsic row values, identity, currency, running balances and closing equation pass. Required period alone remains unresolved: **12/13,92%(floor), not100%**. UI now explicitly says **Isi transaksi valid; periode ekspor belum tercatat**, and draft submission state explains unconfirmed coverage. Original bytes, previous incomplete/failed attempts and signed audits retained. Source3 remains109transactions/100%/submitted for review; no change to its data/status. Account4 remains draft, no auto submission or approval. Do not infer period from min/max transaction dates or user confirmation of bank origin.

The validator now checks row chronology/future dates and, when a valid period exists, date membership independently. Overall validation still requires all13checks, so missing/invalid period cannot be submitted. ParsingProgress describes the period-only cause; other failures keep their original generic review state, blocked workflow policy remains authoritative. Approved sources with complete period retain their behavior. No Bank/WC eligibility, financial balances, immutable snapshots, role/source namespace, SAP code or migration changes.

## Changed files and impact matrix

| Component | Classification | Change / direct effect |
|---|---|---|
| StatementValidation.php | EXTEND SAFELY | Intrinsic row validity independent of missing report period; known-period outliers/future/chronology/financial negatives retained |
| ParsingProgress.php | EXTEND SAFELY | Explain content-valid/period-unavailable independently; retain overall score/approval gates |
| StatementWorkflow / StatementAutoSubmit | NO CHANGE | Required period still denies submission/approval |
| SourceExtractor / CSV adapter / inventory | NO CHANGE | Previous seven-row parsing and original source preservation retained |
| Bank / Working Capital / SAP | NO CHANGE | Existing eligibility/source-read-only and financial calculations retained |
| Schema / existing relationships | NO CHANGE | Existing import→parse→statement→snapshot/audit graph reused |

New BankCsvContentValidationTest.php and one case added to existing ParseProgressAutoSubmitTest.php. Existing scoped reparse helper supports explicit account4-only content-recheck idempotency namespace; browser helper supports separate bank-csv-content capture directory. New evidence/report plus manual/handover/decision entry. Preimages of the two runtime files and modified test retained. Only those deltas are rollback candidates; retain prior CSV/source/SAP work and independent commit.

## Verification evidence

**45 unique tests /232assertions PASS**: content-tests-corrected20/81 plus workflow-tests25/151. No skips in these focused runs. Includes new missing-period single-failure checks, known-period outliers, future/unordered dates, amount/currency/duplicate negatives, valid complete sources, signed explicit mapping/idempotency, immutable completed mapping, source tampering, company/permissions, approval separation and no-auto-submit/publish on missing period. New HTTP case verifies period-only explanation with92% and direct submit rejection; real existing financial review/approval tests retained. Initial runner aborted before tests because new helper name result collided with PHPUnit final method; renamed parsedFixture, preserved original failure log. No unrelated full-suite or business-UAT claim; canonical UAT unchanged.

**14 actual normal-login browser checks PASS**, original source2 Production history/current attempts visible, seven-row12/13+period-specific explanation, source3 still100%, confirmed dmy persists for both originals, inventory links/options preserved, desktop1672×941/mobile390×844 no page overflow/JSexceptions. History and mobile screenshots visually inspected. Captures isolated under docs/evidence/bank-csv-content/2026-12-11/browser; earlier84%/69% artifacts not overwritten. Own browser closed. Managed local intake/parsing worker gracefully reloaded and retained; own queues drained, unrelated16batch jobs untouched; original web/SAP/reconciliation processes preserved. Original files/checksums/all per-document audit events authenticate. New attempt alone supersedes previous draft, no edits to completed parse results or source documents.

PHP syntax checks, Python compile and git diff --check passed (pre-existing line-ending notices only). Evidence directory holds baseline.json, dry-run.json, request.json, final-status.json, worker-reload.json, content/workflow logs, browser results/screenshots, owned.patch and verification.json. No credentials, transaction narratives or raw bank numbers printed in evidence. Source-period evidence remains a distinct data requirement; user confirmation of bank origin is recorded context rather than fabricated cryptographic origin/coverage proof.

## User guide and limitations

Refresh Rekening Koran → Riwayat for the new explanation. Original downloaded bank CSV can remain unchanged; valid file content is shown separately from absent report-period metadata. Current account4 Parsing100% and overall Validasi92% indicate one coverage check missing, not rejected transaction values. Report period must still be established before existing complete-statement approval/cut-off workflows can proceed. Choosing a date order confirms transcription convention only and cannot create source coverage. No automatic period min/max inference and no migration/production deployment. Documentation describes the current code; supplemental-period recording from download metadata is not implemented by this repair.
