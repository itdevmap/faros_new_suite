> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

<!-- V2_CURRENT -->
> **Status 19 November 2026:** Ledger per-record encrypted/immutable aktif untuk parse baru; sumber historis tidak ditulis ulang. [Penyerahan aktual](delivery-v2.md), [panduan](user-guide-v2.md), [ERD](implemented-data-model.md). Isi di bawah dipertahankan sebagai audit/rancangan PHASE A bertanggal 18 November, bukan status runtime terbaru atau permintaan approval ulang.
<!-- /V2_CURRENT -->

# 04 — CSV import completeness

Priority P0. Existing reusable path: `FileValidator` → `StatementIntake::upload/scan` → `StatementParsing::execute` → `CsvAutoMapper/SourceExtractor/StatementParser` → `StatementValidation` → existing statement approval → canonical transactions/links. No parser or business data was changed by PHASE A.

## Observed behavior

[Diagnostic](../../faros-v2/evidence/parser-diagnostic.json), [reproduction utility](../../faros-v2/evidence/parser_diagnostic.php): synthetic inputs only, frozen date within that process, zero observed DB queries, no HTTP/queue/model saves.

| Input | Existing result | V2 interpretation |
|---|---|---|
| 1.000 valid rows, manual | 1.000 returned, source validation true | Parser-level success only; does not prove 1.000 canonical/current matching states |
| 1.000 valid rows, auto | 1.000 returned, source validation true | Same limited evidence |
| 990 valid + 10 invalid dates, manual | 1.000 returned, 10 row errors, validation false | Errors retain nulls; no fake zero for invalid date. Durable row dispositions/UI totals still missing |
| Same input, auto | `PARSER_DATE_AMBIGUOUS`, whole parse stops | Target 990 accepted + 10 rejected row inventory not delivered |

`CsvAutoMapper` can also stop on row shape/amount/date/direction ambiguity before returning row results. It filters blank and recognized summary/comment rows; `StatementParser` filters header/comment lines. Those exclusions lack durable per-record classification. `SourceExtractor::csv` counts CSV logical records with fgetcsv; multiline quoted descriptions mean source record ordinal differs from physical line number. FileValidator admits UTF-8 (BOM supported later), not arbitrary encodings; `.xls` unsupported, `.xlsx` supported. Running balance/opening/closing are currently mandatory for a fully validated source; V2 support for statements without them cannot relax financial proof silently.

## Target invariant and provenance

For each parse attempt, preserve all recognized source records with record_kind TRANSACTION / HEADER / SUMMARY / BLANK / UNRESOLVED. A structurally unreadable record is UNRESOLVED with raw byte/line span, not silently outside the denominator. Display transaction denominator separately from non-transaction records.

`identified_transaction_records = accepted + rejected + duplicate + unresolved`.

Use one exclusive disposition per identified record. Fatal file-level decoding/quarantine failure still retains immutable original file/hash and an explicit failed/incomplete inventory status; never declare 100% inventory before classification completes. Unresolved transaction-like input counts in the denominator until classified with versioned evidence. Counters derive stored rows, not progress telemetry.

Each accepted staged row has one visible pipeline status. Only approved eligible source rows become canonical bank transactions; accepted-before-approval is visible as waiting for source approval, not available cash/matching authority. In B3, canonical publication atomically attaches one initial durable current reconciliation state; B1 exposes intake/approval pipeline status without pretending the later matching sidecars already exist. Failed/rejected rows remain inspectable in Rekening Koran and through Bank's import-issues link, but never become a zero-value transaction. If any row is rejected/unresolved, whole-source financial approval remains blocked under existing evidence rules; recording 990 accepted rows does not authorize partial release of an invalid statement.

Preserve source checksum/import id/parse-run version/source row ordinal/physical line span. Encrypt raw cells/reference/description; audit counts/hashes/reason codes only. Reparse appends a new interpretation/run, preserving earlier failed inventory; one explicit active run pointer chooses the current view. Do not double-count rows across attempts.

## Duplicate and overlap rules

Reuse file checksum per account for exact repeated file transport and retain each origin. Native bank transaction id, when source-authenticated and stable, is strongest dedupe identity. Date+amount alone never suffices. Existing fingerprint also includes reference, direction, balance/currency/account, but identical occurrences can still be ambiguous without native id; do not arbitrarily collapse them. Preserve record occurrences and a duplicate-candidate relation; require overlap/balance/source proof before canonical reuse. Daily/monthly statement overlap must link the same evidenced canonical transaction once; conflicting detail remains unresolved, not deleted. Reversal/refund is a separate signed transaction, not a duplicate of its base payment.

## Acceptance and negatives for B1

1. Import 1.000 valid records → 1.000 inventoried with visible intake/approval pipeline status; after existing approval, 1.000 canonical links. Demonstrate counts at every boundary and explain scoped Bank filtering. Exactly one durable current matching state per canonical transaction is an additional B3 acceptance gate, not a B1 table already delivered.
2. 990+10 invalid date/amount/direction/encoding/row shape cases → denominator 1.000, exclusive dispositions, original trace available, no false 100%/zero/final approval.
3. UTF-8 BOM, supported delimiter/locale/negative representation, quoted multiline, repeated headers/summary, EOF truncation and unsupported encoding have deterministic evidence/error outcomes.
4. Exact reupload/retry/concurrent parse stays idempotent; different same-date/same-amount transactions retained; daily/monthly overlap neither double-counts nor destroys provenance.
5. Source/revision/company/permission/scan checksum negatives reject at service/query boundaries; no canonical publication from unclean/incomplete/unapproved source.
6. Missing optional value date/balance remains null; missing required cut-off proof remains unverified. A separate source-profile contract is needed before accepting no-running-balance financial statements.
