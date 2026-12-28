# Closing preparation performance

28 December 2026, Asia/Jakarta. Application: `faros_new_suite_pak_vian`; database: `faros_new_suite`. This follows the user's request to accelerate Closing and remove elapsed waiting limits.

## Findings and resulting behavior

Closing previously shared `reconciliation_display` with queued AR/AP analyses. An active invoice analysis and three other pending analyses were ahead of Closing. Display supervisors also refused to start below 512 MiB host free RAM; this workstation had about 402 MiB free out of 3946 MiB. Repeated worker recycling after each job added startup overhead. The new checkout had no previously prepared source/report file caches.

Closing now uses `closing.queue` / `FAROS_CLOSING_QUEUE`, default `closing_display`, and a separate `ClosingRuntime`. Its supervisor starts a sequential read worker without the host-free-memory admission threshold. Existing display, dashboard, matching, reconciliation and SAP admission rules are unchanged. Closing report and publication preparation use this dedicated queue. Durable successful-access/context audit receipts retain their existing queue and implementation.

Two unreserved Closing jobs were moved with unchanged payload hashes; active invoice jobs were retained. Fresh preparation requests were dispatched only for the exact actor/input/source scopes already requested, after fresh Closing authorization. The routing action was appended to the existing signed audit stream. No financial or SAP source records were changed.

Closing jobs no longer have the 540-second job timeout or 480-second application preparation deadline. `ClosingWorkLock` holds an OS-owned local file lock throughout a build instead of letting a build outlive a fixed cache-lock TTL. Queue reservation renewal, current version/source/permission checks and superseded-result rejection remain. The dedicated worker processes sequentially, keeps its existing finite PHP memory budget, and recycles between jobs for memory/process maintenance. Batch sizes and byte checks control memory rather than truncating the report's data.

Closing metadata HTTP requests no longer inherit PHP's 30-second execution cutoff. The browser keeps observing active preparation without a total elapsed-time or poll-count ceiling. It still pauses hidden tabs, stops after navigation or terminal context/worker failures, and uses bounded individual network requests. The exact prepared filters are retained on automatic reload.

## Database read optimization

An observed snapshot size query exceeded 90 seconds. `ClosingPayloadSizes` replaces Closing's point-by-point payload-size join with bounded, primary-key-sorted metadata batches. It still reads actual ciphertext lengths, preserves every row's contribution, keeps missing references fail-closed and produces the same SUM/MAX size guards as the original reader. It does not trust declared plaintext size in place of the actual ciphertext length. The canonical payload decryption, namespace checks, row hashes, complete publication hash and signed coverage checks remain. The alternate path is selected only for a financial read that explicitly includes Closing publications.

The helper is included in Closing's report, preparation and integrity cache dependency hashes. This change can invalidate existing derived caches once; it does not rewrite source data. Actual source rows remain streamed. No schema migration, index, entity relationship or global database setting changed.

The database reported an InnoDB buffer pool of 128 MiB, with approximately 2.69 GB of payload-version data plus other tables/indexes. This measurement is a cold-read constraint, not an application error or permission failure. No global server memory setting was changed without knowing the database host's RAM budget.

## Verification and limitations

- PHP unit checks: Closing runtime queue isolation and actual supervisor startup under a rejecting host-capacity probe; exclusive non-expiring build ownership; unlimited elapsed job timeout; original Windows temp forwarding; missing/malformed pointer guards; duplicate contributions across batches and actual ciphertext-size guards.
- Browser-module replay: the actual Closing module continues after 200 polls / more than 30 minutes simulated elapsed time, reloads exact filters on READY, pauses hidden tabs, stops on navigation, and surfaces terminal FAILED status.
- Read-only actual snapshot comparison, 2993 rows / eight object families: old joined size aggregation **121.029 s**, batched aggregation **92.656 s**, exact aggregate equality, 28 MiB PHP peak in that probe. These sequential observations include database/cache contention and do not establish an end-to-end SLA.
- The dedicated Closing supervisor was observed running with zero failures. Prepared-report status reads were observed around 0.225-0.867 s in one later probe. Cold report generation was still PREPARING at that observation; an earlier Production request required preparation of 80 retained publications. No claim of completed Finance reconciliation or universal subsecond report generation.
- The isolated test MySQL service expected by the repository guard (`127.0.0.1:3307`) was unavailable. Existing DB-dependent Closing feature tests were not run against operational data. The elapsed-time regression expectation was updated for the new behavior, with source/version supersession assertions retained.

Task-local preimages, queue routing receipt, requested scopes and measurements: `.git/closing-performance/`.

## Operator guide and rollback

The web path starts the dedicated Closing supervisor automatically. From `faros-app`, an operator can also run:

```powershell
& "$env:LOCALAPPDATA\FAROS\runtime\php-8.5.12-x64\php.exe" artisan faros:queue:ensure closing
```

Refresh Closing once to load the updated browser observer. A first cold verification can still take minutes; later reads reuse encrypted, freshly scope/version-checked server file caches. No browser financial-data cache was added. `FAROS_CLOSING_QUEUE` is optional and documented in `.env.example`; the actual `.env` was retained.

Rollback only this task's owned deltas and restart the Closing supervisor cooperatively. Move only unreserved Closing jobs back to their previous queue if needed. Retain all source/audit history, completed results, current `.env`, other workers and the prior Windows TEMP/TMP repair. ERD unchanged: authorized report -> dedicated Closing queue -> original publication/ledger readers -> encrypted derived cache -> report.
