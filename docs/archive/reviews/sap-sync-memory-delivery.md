> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# SAP sync memory fix — 18 November2026

Root cause: actual fatal128MiB in DecimalJson.json_decode while SapSync accumulated3completedobjects/2693records and fetched the next page. Generic worker inherited PHP128M; --timeout does not increase memory. Dead process left run running with reserved job and no published snapshot.

Ownership/rollback/scope defined before code in SAP_SYNC_MEMORY_PLAN.md. Source baseline SHA/ZIP and changed-files.json under evidence/sap-sync-memory/2026-11-18. No Git available.18local migrations checked applied. No schema/model/migration/financial-engine/approval/role/credential changes.

## Changes

- SapClient.pages validates each page and preserves existing ordering/filter/key/date/record/page/source controls; rows remains a compatibility collector for existing bounded callers. Prefer page size20. Raw download and decompressed body capped20MiB; body read in bounded chunks before exact decimal decode. Memory headroom checked before allocation, oversized response not retried needlessly.
- New SapSnapshotBuffer writes only authenticated-encrypted rows to auto-unlinked temp file, maximum256MiB. Incremental hash exactly reproduces prior json_encode(objects) representation including order and empty collections. Consumer iterates one row at a time. Finally closes buffer on success/failure; crash cleanup relies on OS/PHP temporary-file close.
- SapSync uses pages/buffer, preserves first-journal coverage and exact atomic snapshot transaction/immutability/source+permission recheck. No full-object array or full-snapshot json copy retained. No incomplete snapshot published.
- DecimalJson preserves exact decimal/exponent lexemes, adds conservative memory guard. Source numerical semantics unchanged. New safe failure messages rendered in SAP history and poll JSON; raw provider response never exposed.
- Runtime manual uses512M process headroom and384M worker recycling, existing900slease/600sjob unchanged. Startup/autonomous worker supervision not changed.

## Relationships

```mermaid
flowchart LR
  SL[SAP Testing GET only] --> Pages[Validated pages]
  Pages --> Buffer[Encrypted temporary rows + incremental hash]
  Buffer --> Coverage[Existing journal coverage checks]
  Coverage --> Tx[Atomic source and permission recheck]
  Buffer --> Tx
  Tx --> Snapshot[Existing immutable SAP snapshot and encrypted rows]
  Snapshot --> Consumers[Bank AR AP Working Capital]
```

No ERD/data dictionary change. No SAP business write. Actual SAP retry not performed by this correction. Live source reachability/data compatibility remains for user retry; old counters do not imply complete snapshot.

## Tests and evidence

First gate32tests377assertionsPASS. Main focused87tests854assertionsPASS. After safe body-decode and message refinements,46SAP/exact-decimal tests569assertionsPASS. Latest-per-case summary is87unique cases, not133unique. Direct consumers Bank/AR/AP/WC tested because they read the same snapshot shape; unrelated modules not swept. Includes readonly/permission/source/namespace/Production/duplicate/window/coverage/atomicity/immutability/decimal negative tests and new exact multi-object hash, encrypted-buffer refusal/no partial snapshot, memory probe and safe poll error.

Separate128M process writes/reads4000synthetic~12KBrows, encrypted disk content, temp deletion, exact19digitdecimal and pre-allocation guard PASS; incremental allocated peak remained below24MiB (observed0additional allocated heap pages vs bootstrap baseline, not zero RAM usage). Probe does not claim real SAP dataset success. No new layout screenshot: layout unchanged, safe history/poll text asserted; current real-source status screenshot remains user verification. Raw test XML/log/JSON retained.

Operational steps: ../guides/SAP_SYNC_MEMORY_RECOVERY.md. Exact dead-run recovery outcome is recorded separately in local-recovery.json when safely eligible; initial attempt refused while900slease/idle threshold had not expired and changed nothing. Never reset/delete old job or publish partial evidence. Do not mark existing UAT cases passed from synthetic tests. Rollback owned files only; all records/audits/history retained.


Recorded outcome14:11:10WIB: expired900slease and no worker; exact old Testing run audited failed SAP_WORKER_MEMORY_EXHAUSTED.2693/3of8 retained,0snapshots,job5preserved. Both audit chains valid,18migrations each, PHP lint clean,web8871HTTP200.87unique latest cases857assertionsPASS. User must issue a new sync with the512M worker; live SAP retry not performed.
