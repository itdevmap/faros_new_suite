# Recurrent parsing diagnosis - 12 December 2026

Scope before editing: Rekening Koran history/progress and shared review guidance only. Ownership: ParsingProgress.php, OperationMessage.php, shared parse-progress Blade, focused tests. Preserve concurrent dirty parser/intake code. No schema, SAP, bank matching, account master or financial approval changes.

Acceptance: distinguish a running worker from terminal file parsing failures; show actionable date/header recovery and account identity validation blocker. Never assume ambiguous dates, positional column semantics or leading-zero account equivalence. No auto approval/bypass.

Rollback: reverse only owned additions using preimages under docs/evidence/statement-parse-recurrence/2026-12-12. No phase advancement.

Read-only actual diagnosis: worker healthy/supervised, intake+parsing queues. PANIN PMI XLS date ambiguous; explicit DMY dry read has 8 rows/13 valid checks, pending confirmation for this different company file. MAYBANK headerless single-record23-column CSV cannot be mapped without documented layout or header export. DANAMON24rows/12of13checks passes; source account12digits/master10digits, two leading zeros differ. Earlier handover says user requested bank verification; retain that block pending explicit confirmation. No source overwritten or finance mutation.

## Delivered guidance and verification

Shared parse-progress now links directly to the selected import Spreadsheet Mapping actions, including failed XLS/CSV and incomplete validation. Headerless-file guidance explains that retries cannot repair absent headers. Date ambiguity message names the exact UI control and requires source confirmation. Authenticated progress identifies a sole account identity failure without exposing full account numbers. Existing datetime parsing, strict account comparison and auto-submit guards are unchanged.

Changed runtime files: faros-app/app/Services/Parsing/ParsingProgress.php; faros-app/app/Support/OperationMessage.php; faros-app/resources/views/workspace/operations/parse-progress.blade.php. Read-only diagnostic script: scripts/statement-parse-recurrence.php.

Verification: CsvDateOrderWorkflowTest + StatementWorkflowViewTest PASS, 18 tests/84 assertions, 38.489s; focused-tests.xml retained. Two PHP lint checks PASS. No browser screenshot or business UAT pass claimed. Unrelated menus not exercised. No worker restart needed for view/message changes; observed managed intake/parsing worker remains running.

User guide: Riwayat Import > Buka hasil & tindakan parsing. For PANIN PMI confirm source date order before retry; do not automatically reuse confirmation scoped to SMA. For MAYBANK obtain header-bearing export or official verified23-column layout. For DANAMON verify complete bank account identity; do not strip leading zeros or edit master based only on matching suffix. Original uploads, checksums and failed attempts retained. Current actual progress unchanged until evidence/confirmation is supplied; no manual CLEAN, validation100 or approval mutation.

Pending: user confirmation of PANIN PMI date order and DANAMON identity, and MAYBANK headers/layout. Earlier Danamon verification-needed decision preserved.
