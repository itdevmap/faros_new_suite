# Intake recovery — 11 December 2026

## Authorized scope, ownership and acceptance (before changes)

User reports Parsing / Validasi stuck at 0% for Production CSV imports beginning 90a5e2a8 and fc2ce206. Actual local health reports INTAKE_SCANNER_DEFINITIONS_STALE and intake/parsing worker stopped. Repair the official scanner definitions and restart only the managed local intake/parsing worker; trace these two documents through existing scan, parser and validation guards. Do not disable security, change signature freshness, auto-approve statements, run SAP synchronization or change bank/AR/AP/WC financial calculations.

Owned files: this report, a sanitized recovery evidence helper under scripts, evidence under docs/evidence/intake-recovery/2026-12-11, and focused handover/manual additions if needed. Runtime antivirus database under ignored .runtime/clamav is updated through official FreshClam. No application code change unless a concrete failure is found. Existing dirty SAP/source files belong to previous tasks and must be preserved.

Acceptance: official definitions healthy; managed worker alive on database/intake,parsing; both original uploads retained and scanned; existing automatic parsing executes or exact remaining validation/mapping blocker is documented. Test scanner fail-closed, retry/idempotency, quarantined-parser denial and related parsing/validation guards. No fabricated complete/approval claims. Capture safe status evidence without bank transaction payloads/customer PII.

## Impact and relationships

Rekening Koran upload history → StatementImport → ScanStatement → signed clean evidence → StatementParseRun → BankStatement → validation/review. Bank reconciliation and Working Capital can consume statements only through their existing eligibility rules; do not force approval or matching. SAP/AR/AP and other queues are outside this maintenance scope. Existing schema/migrations only; no DDL.

## Rollback

Stop only the worker started by this repair using the existing environment-bound graceful stop command if required. Preserve original uploads, all scan/parse attempts, signed audits and validated snapshots. Never restore stale virus definitions, clear queues or reset database. Revert only newly owned documentation/helper deltas if necessary; retain older concurrent work.

## Evidence and outcome

Migration status inspected before repair; all listed migrations are Ran. Initial CLI health: database queue, retry_after 900, configuration uncached, scanner stale, worker stopped. Two original Production imports were pending, with two existing intake jobs and no parser run. No job recreation or direct database state override was required.

Official installed FreshClam 1.5.5 updated daily definitions from 28190 to 28208 (18 patches); database self-test passed. Scanner health is ready. Started only environment-bound managed intake/parsing worker PID 27048, hidden, through existing faros:intake:work. Worker remains running for subsequent uploads; web/SAP/reconciliation processes and queues retained. Existing two intake jobs executed, both real ClamAV scans returned clean, and automatic parser handoff executed once for each original import. All intake/parsing jobs drained; 16 unrelated reconciliation_batches jobs retained.

### Actual source outcomes — not full business completion

* Import 90a5e2a8, account 4: scan clean; parser run e75841bc completed; UI Parsing 100%, Validasi 38% (5/13). Draft statement 281a8c4c contains an 11-record inventory including unresolved rows. This does NOT certify 11 valid bank transactions. Sanitized source structure shows seven apostrophe-prefixed date cells and four English summary rows; existing adapter does not normalize that export fully. Account/currency/period/opening/closing, row values/running balance/equation checks remain false. Explicit period labels are absent. No source period, balance or date convention was invented.
* Import fc2ce206, account 3: scan clean; parser run bfc427d6 failed with PARSER_DATE_AMBIGUOUS. Explicit source period is 01/12/2026–10/12/2026. Both d/m/Y and m/d/Y interpretations are valid under the existing generic adapter's rules, which rejects ambiguity before publishing. The source DOES contain account/currency/period/opening/closing labels after CSV extraction; raw quoted-CSV regex alone originally missed them. Use extracted-text diagnostic as final provenance. No false claim that these metadata are absent. Date convention must be evidenced/configured before safe parsing; do not weaken the generic ambiguity test.

The runtime blockage is repaired. These separate source-format/evidence blockers remain open and were reported explicitly; neither statement was submitted, reviewed or approved by this maintenance. No parser/security/application runtime code was changed, and historical failed/incomplete attempts were retained. No SAP request, SAP write-back, new sync, company/source edit or financial approval was performed. Original checksums/files verified unchanged, 16 related per-document audit events authenticated. No table or migration change; existing relationship diagram above remains valid.

## Focused verification

Ran existing IntakeScanRuntimeTest, ParseProgressAutoSubmitTest and ParserPhase05Test against guarded Testing database: **23 passed / 128 assertions, 3 skipped**, 60.13 seconds. The skips are explicitly opt-in real-ClamAV fixture cases (including EICAR); they are not passes. Real scans of the two user documents succeeded separately on the local managed worker. Negatives include quarantine/parser denial, timeout/retry, duplicate/late attempts, infected-contract denial, validation completeness, source tampering, revoked company rights, pending reparses and approval policy. No unrelated full-suite run or canonical business-UAT update.

Normal authorized browser login in isolated own profile: **7 checks passed**, source2 Production retained, both originals visible, clean scan states and actual completed/failed parser outcomes visible. Desktop 1672×941/mobile 390×844 screenshots visually inspected; no page overflow or JS exceptions. History table/tabs retain existing inner horizontal scrolling. Browser closed; user browser session untouched. Existing UI displays a 100% parsing inventory for account4 despite invalid rows, and an indeterminate 0% bar on failed account3; parser status/error gives the actual outcome. No visual redesign was authorized by this maintenance.

Evidence: docs/evidence/intake-recovery/2026-12-11/{baseline,after-start,after-processing,source-profile,final-status}.json, freshclam.log, worker-start.json, worker.log, worker-errors.log, tests.txt and browser/{results.json,desktop.png,mobile.png}. Tests contain ANSI/PowerShell text encoding from original execution; numerical summary above is the actual command result. PHP evidence helper lint, Python compile and git diff --check passed (pre-existing CRLF notices only).

## Changed files and user guide

New review, read-only scripts/intake-recovery-status.php (sanitized metadata/structure only) and scripts/intake-recovery-browser.py (credentials only via ephemeral environment), plus evidence/manual/handover entries. Runtime change is ignored official antivirus database plus started worker; previous dirty SAP/source work preserved. No migration impact.

User: refresh Rekening Koran → Riwayat to see clean scans and separate parser outcomes. Open Lihat Hasil / Preview to inspect unresolved records. Account4 needs support for its English equals-separated export and explicit period evidence; account3 needs unambiguous source date convention. Uploading again does not resolve either condition. Maintain official definitions and start FAROS with root START_FAROS_APP.ps1 so intake/parsing worker is included. Closing that launcher can stop workers it owns; php artisan serve alone only starts HTTP.
