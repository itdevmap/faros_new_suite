> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# CSV automatic mapping — delivery 17 November 2026

Authorized scope: automatic mapping and reprocessing the existing CSV, with focused testing on changed/related menus only. Standing instruction persisted in AGENTS.md; apply on every future request. No new phase/module, schema, SAP write or approval workflow.

## Actual result and cause

Existing CSV import prefix1cf8ae3b is now **completed,259rows,draft**, all13 source/row/running-balance/closing/duplicate validation checks true. Original checksum unchanged, original upload and failed parse history retained, audit valid. User can open **Rekening Koran → Riwayat → Lihat Hasil / Preview**, or Spreadsheet Mapping and select the same document. No re-upload/manual mapping needed. Review and independent approval remain mandatory; draft rows are not posted/matched bank transactions.

Cause: original auto-alias parser required separate debit/credit and complete dates. The actual file uses header row7, Tanggal Transaksi/Keterangan/Cabang/Jumlah/Saldo, combined amount with DB/CR, day/month without year, Periode range, Kode Mata Uang: Rp, and bank summary footers. Adapter now recognizes this explicit structure, using only source evidence. It does not substitute today's year or account currency for missing information.

First v2 reprocess produced correct rows/balances but currency remained incomplete because the initial source adapter supported Tipe Mata Uang and not Kode Mata Uang. Added the verified alias and targeted currency-negative tests, then retried only the owned incomplete draft using v2.1. Existing workflow superseded that incomplete draft with append-only audit; no completed result was overwritten, no financial approval or original file deleted. Final all checks true. [Actual sanitized evidence](../../evidence/csv-auto-mapping/2026-11-17/reprocess-result.json).

## Implementation

- New deterministic CsvAutoMapper detects comma/semicolon/tab, known header aliases, header row, number locale and transaction order. Exact Decimal normalization, no floats. DB/CR is required for combined unsigned amounts; conflicting directions, duplicate headers, ambiguous dates/numbers and ragged/unrecognized rows fail safely.
- Partial dates take a year only when the source period gives one unique interpretation. Period-year expansion bounded to366days. Known original summary footers contribute source metadata and are not treated as transactions. Original source-row numbers remain attached.
- Explicit Rp source unit normalizes to IDR, including Kode/Tipe Mata Uang labels; foreign unit remains foreign and fails account-currency validation. Missing source metadata remains incomplete. No account-default proof, fabricated opening/closing balance or automatic approval.
- Existing clean/current authorization/checksum/namespace/approved-import guards remain. CSV default request now auto mode; advanced manual mode remains, PDF/XLSX unchanged. Versioned new runs use faros-csv-auto-v2.1. Old signed/encrypted results are retained, never rewritten. Existing deterministic request/idempotency controls remain.
- Existing page has one primary **Baca CSV Otomatis & Tampilkan Preview** action; technical manual fields collapsed. Explains source year/DB-CR decisions and displays existing preview/validation. History links directly to the document; live status polling reveals preview after clean. Existing submit loading/double-submission guards reused.
- Existing signed parse.completed includes the entire encrypted result/hash; additional parse.mapping_detected records only safe field names/header row/count/checksum, no PII. Existing supersede/retry/source-view/approval events retained.

## Focused impact testing

Changed/related menus: Rekening Koran Upload/History, Spreadsheet Mapping, Review & Approval; direct Bank Reconciliation approved-source consumers. Shared parser compatibility PDF/XLSX checked because the facade is shared. AR/AP/Working Capital/Reports/Administration broad sweeps excluded. No unrelated full-suite PASS claim.

Selected **53 tests/444 assertions PASS**, no skips/errors/failures: CsvAutoMappingTest, ParserPhase05Test, ParsingHttpPhase05Test, StatementWorkflowPhase05Test, BankHttpPhase06Test, IntakePhase04Test. After the final currency alias/bounded-period change, **13 focused tests/40 assertions PASS** (overlaps previous selection, not66unique tests). Covers normal separate/combined columns, semicolon/Indonesian numbers, source year, date/number/direction ambiguity, duplicate columns, unknown footer/ragged row, foreign/missing currency, missing year, overlong period, HTTP idempotence, no ledger rows before approval, current company rights, clean proof, checksum, cutoff, separate approval and bank consumers.

Real browser/worker: **23 PASS/0 FAIL**,7screenshots at desktop1672/mobile390, no body overflow. Uses synthetic source in isolated Testing, real ClamAV and database intake/parsing worker; auto preview and valid draft verified, advanced settings collapsed, approvals unchanged. No real user transactions photographed. Temporary QA transport empty/dropped; synthetic identities/grants/company retired; original18Testing jobs retained. [JUnit](../../evidence/csv-auto-mapping/2026-11-17/related-tests.xml), [final currency checks](../../evidence/csv-auto-mapping/2026-11-17/currency-checks.xml), [browser results](../../evidence/csv-auto-mapping/2026-11-17/browser/results.json), [screenshots](../../evidence/csv-auto-mapping/2026-11-17/index.html).

## Files, data model, rollback

Source: new app/Services/Parsing/CsvAutoMapper.php; StatementParser CSV-only integration; StatementParsing mode/version/audit; OperationMessage safe errors; statement-review/import-scan-history Blade; operations-v3.js preview-link polling. New synthetic fixture and CsvAutoMappingTest; one new HTTP integration test appended to ParsingHttpPhase05Test. Scripts: csv-auto-mapping-browser.py and exact-guard reprocess-existing-csv-auto.php. AGENTS persistent impact rule; canonical docs/manual/handover and this delivery/plan/evidence updated. Source hash inventory: preservation.json.

No migration/schema/relationship changes;18migrations still, all historical migration source hashes unchanged. Existing relationships:

```mermaid
flowchart LR
    I[Immutable clean StatementImport] --> R[StatementParseRun auto v2.1]
    R --> D[BankStatement draft + encrypted rows]
    D --> V[Independent review and approval]
    V --> T[Existing BankTransactions]
    R --> A[Signed parse.completed + mapping_detected]
```

New result JSON fields auto_mapping/source_headers are within encrypted parser results; normalized headers are not source proof by themselves. Original headers retained in encrypted result, source bytes/row references remain immutable. No financial table changes.

Rollback only owned deltas after fresh source review; selected before-source archive/hashes available in evidence. Keep new drafts/runs/audit, source and signatures, never mark clean manually or delete evidence. Remove appended HTTP test alone if rolling back tests; do not restore shared tests wholesale. Restart only owned intake worker after parser/config code deployment; existing web8871 kept running. Local worker is active at final health check.

## Remaining limits and user steps

Supported automatic structures are explicit recognized headers/separate debit-credit or combined amount+DB/CR. Unknown layouts, missing periods/units, ambiguous numeric/date values and multiline/mixed transaction formats still need source clarification or advanced support; no claim of universal bank coverage or saved bank-profile learning. PDF/OCR and SAP live verification unchanged. Earlier scanner EICAR host limitation remains recorded in scanner delivery.

User now opens Riwayat → Lihat Hasil / Preview for document1cf8ae3b, checks259rows/validation, then uses existing Submit Review only after their own source review. No automatic approval was performed. Next phase/module remains gated. Manual: [CSV otomatis](../guides/csv-auto-mapping-user-guide.md). Plan and scope adjustment: [execution](csv-auto-mapping-plan.md).
