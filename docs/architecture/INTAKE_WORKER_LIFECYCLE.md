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
