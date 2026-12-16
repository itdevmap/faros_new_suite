## Explicit headerless MAYBANK mapping - 13 December 2026

Existing parsing queue accepts additive layout/accepted confirmation in immutable mapping. MaybankCsvLayout strictly adapts confirmed23-column CSV and preserves original encrypted source-row inventory; signed parse.layout_confirmed binds import/checksum/canonical mapping and is rechecked in execute and downstream StatementEvidence. Original ClamAV/13checks/automatic submit/independent finance approval remain mandatory. CSV BOM is consumed before quoted-field tokenization in extractor and delimiter probe. No schema or worker transport changes. docs/reviews/MAYBANK_48780D22_20261213.md.

# Intake/parsing worker lifecycle

Maintenance of existing intake and statement parsing. No schema, relationship, financial permission or approval-policy change. Existing34 migrations remain applied. See [delivery](../reviews/INTAKE_WORKER_RECURRENCE_20261212.md) and [manual](../guides/INTAKE_WORKER_AUTOMATIC_RECOVERY.md).

```mermaid
flowchart LR
    Admin[Admin with admin.companies] --> POST[CSRF activation endpoint]
    POST --> Control[IntakeWorkerControl]
    CLI[START_FAROS_APP / intake:ensure CLI] --> Control
    Control --> Audit[Signed sanitized audit]
    Control --> Launch[Detached fixed-command launcher]
    Launch --> Supervisor[Exclusive supervisor per app environment/database]
    Supervisor --> Worker[Exclusive intake,parsing worker]
    Worker --> Scan[Actual ClamAV scan and checksum evidence]
    Scan --> Parse[Scoped parser and row inventory]
    Parse --> Validate[13 mandatory source checks]
    Validate --> Review[Existing submission, independent review and approval]
    Worker -- memory/time recycle or bounded crash recovery --> Supervisor
```

Two private lock/heartbeat namespaces use the same environment/database prefix: worker `.lock/.json`, supervisor `.supervisor.lock/.supervisor.json`. These files are infrastructure state, never financial evidence. Runtime identity also binds configured database/queue transport and fixed queue names. Cached configuration or a mismatched identity refuses child startup before job consumption. Neither an unlocked heartbeat nor a stale locked process is treated as healthy. A stop sentinel produces `stopping`, not a claim of automatic recovery.

The managed child establishes a finite PHP memory limit >=512MiB, retains higher explicit finite limits, recycles at384MiB/1hour, and renews busy heartbeat on real DB activity. Project GD configuration is forwarded to fresh child PHP processes while retaining the default ini scan directory. No global php.ini change. Existing timeout600/retry_after900 and scan lease240/actual scanner process timeout90 remain.

Supervisor retains one child; it waits for an existing exclusively locked worker rather than duplicating it. Normal recycle starts a fresh child; nonzero exits back off and stop after5failures within10minutes. It never deletes/resets/retries reserved jobs or kills an unresponsive worker. Explicit stop is cooperative and remains in force until authorized activation. A maintenance reload must wait for both locks to release before requesting a fresh start. No OS boot service, machine-wide scheduler or third-party supervisor is installed.

Authenticated users with active bank.statement.view company scope may read sanitized status; admin.companies may activate. Authorization precedes payload validation and is rechecked with actor/role locks before the signed start request. HTTP-provided commands, queues, binary paths, connections, environments and runtime keys are prohibited. The launcher uses server-owned fixed arguments, trusted deployment environment only, hidden Windows startup and private logs. CLI-only system startup is separately guarded. Start request auditing happens before process launch; actual running state requires lock and heartbeat. Start/skip/observed/failure and supervisor restart/exhaustion events are signed; no file contents, credentials or PII are included.

Typed CSV report support recognizes the complete named repeated-metadata schema before preferring Posting Date over Date/Value Date. Required metadata must remain constant on all source rows; month-name dates are exact rather than locale guesses. Unknown duplicate headers, missing positional semantics and conflicting metadata fail closed. Source inventory and original file checksums remain authoritative. BCA date-order confirmation uses the existing attributed/signed mapping workflow; Danamon leading zeros are not silently normalized. No table/data dictionary changes are needed.


<!-- PARSING_RECURRENCE_20261214 -->
## Date policy and named Excel recovery ? 14 December 2026

Finance explicitly confirms DD/MM/YYYY for all companies. StatementParsing applies parsing.default_date_order only to newly requested automatic CSV/XLS/XLSX mappings without an explicit override. Each non-auto normalized date-order choice is bound to the existing signed mapping checksum and actor/company/source. Existing attempts are immutable and are not rewritten. ISO and native Excel dates retain existing handling. No schema/relationship change;38 migrations retained.

CimbExcelLayout adapts only the exact six-column signed export. Original records/source positions are retained in RowInventory; strict footer totals, exact Decimal sums, chronological balance chain, currency/account source and signed direction are mandatory. All four named totals required; unknown rows, unsupported exchange rate, missing signs, duplicate header/footer and ambiguous same-second order fail closed. Explicit printed month constrains both transaction dates and supplemental confirmed period. Month-only metadata never creates an export end date.

CsvPeriodConfirmation remains the compatibility service name and now applies the same signed attributed download-period contract to XLS/XLSX. Original source-present, date, future, checksum, actor/company, signature and mapping guards remain. StatementEvidence/13 required checks and independent approval remain unchanged. ParsingProgress provides actionable failure text through both Blade and the existing private status response. Existing polling updates that text without replaying POST.

```mermaid
flowchart LR
  Request[Scoped authorized parse request] --> Policy[DD/MM/YYYY default or explicit override]
  Policy --> Audit[Signed normalized mapping]
  Audit --> Queue[Existing parsing queue]
  Queue --> Reader[Original extractor / exact CIMB adapter]
  Reader --> Inventory[Original encrypted row inventory]
  Reader --> Period[Source period or signed download confirmation]
  Period --> Checks[Original 13 source and balance checks]
  Inventory --> Checks
  Checks --> Review[Existing submit / independent review / approval]
```

Definitions freshness remains72hours. During maintenance, definitions crossed the configured age boundary; normal startup correctly refused stale definitions. Actual FreshClam update to version28211 restored readiness, without changing source scan attestations or freshness thresholds. New limited current-user task FAROS-Local-Intake-Signatures-3307 updates daily06:00WIB and at login, StartWhenAvailable, bounded retries/15minutes, no saved password, no worker activation or finance/SAP action. Vendor validates updates before replacement; dedicated mutex prevents overlapping updater invocations. Cooperative worker reload waits for actual locks to release and never kills active jobs; helper now checks scanner readiness before requesting stop.

Manual guide docs/guides/PARSING_RECURRENCE_RECOVERY.md; evidence/review docs/evidence/parsing-recurrence/2026-12-14 and docs/reviews/PARSING_RECURRENCE_20261214.md. Rollback only owned hunks; retain all source/attempt/inventory/audit evidence and decoder compatibility. Disable only the named updater task if rolling back infrastructure. No schema downgrade or job deletion.
<!-- /PARSING_RECURRENCE_20261214 -->

Upload-period extension: existing signed audit_events rows (module intake/action import.period_selected, entity_type statement_import) hold source checksum, namespace, ISO date range label and monotonically increasing selection version. No new table. StatementUploadPeriod validates/current-scope locks and appends; every new parse mapping pins event_id/start/end/version. Reads verify the pinned event, preserving old proof across later selection revisions. Result.upload_period retains original source_period and conflict flag; absent source range is supplemented, differing source range remains intact and fails the required period check. StatementEvidence revalidates signed selection/result; original row/source hashes and approval rules remain. Direct multipart upload stores selection before queue dispatch; duplicate upload with changed period reuses private file and queues a new scoped attempt only after clean evidence. Queued/running and approved sources reject period changes. Both upload views share upload-period.blade.php; history and review show selected range prominently. API compatibility permits omitted fields; new manual form requires both. No source/permission/schema changes.
