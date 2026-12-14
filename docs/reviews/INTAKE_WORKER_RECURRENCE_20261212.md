# Recurrent scan/parsing queue stoppage — 12 December 2026

## Scope and ownership before implementation

User reports repeated Parsing/Validasi 0% for imports48780d22,4a9bb439,4a1dd181,111444e0, accounts10/9/8/7 Production. Current read-only health confirms scanner ready (ClamAV1.5.5, signatures28208), database queue/retry_after900 and no managed intake worker. Existing SAP/reconciliation workers and web must be preserved. Existing phase maintenance, no new approval or SAP business writes.

Impact: Rekening Koran upload/history/scan/parsing/progress and mapping/review handoff. Direct guards: scanner quarantine/evidence, company/source/environment permissions, parse idempotency and independent approval. No finance reconciliation/holding scope changes or unrelated full sweep.

Ownership planned: IntakeRuntime and intake runtime commands; new intake worker launcher/control/controller/partial; intake controller/routes/view hooks only if needed; startup intake branch and focused tests/helpers/docs. Shared dirty parsing/UI/startup files receive owned hunks only. Take scoped preimages before modifications; preserve parallel automation and banking work.

Acceptance: recover existing pending scan jobs without duplicate upload or queue reset; bounded CLI memory, correct extension/runtime identity; exclusive worker plus supervised bounded restart after normal recycle/crash, explicit stop honored; authorized UI activation/status with sanitized audit and no request-supplied commands/queues/runtime; actual scan/parse outcomes shown honestly, with format/period/approval blockers preserved. No automatic financial review/approval or scanner bypass.

Rollback: stop only this task's managed supervisor cooperatively after its current job; restore owned hunks from preimages after merging latest shared edits. Keep originals, attempts, queue/evidence/audit history and approved data. Do not kill another worker or delete reserved jobs. No schema change intended; review ERD/dictionary only if that changes.

## Diagnosis and evidence

Initial investigation recorded below; completed verification and limitations follow. Evidence directory: docs/evidence/intake-worker-recurrence/2026-12-12/.

21:17 actual recovery exposed downstream format blockers: BCA/account8 DATE_AMBIGUOUS (user confirmation requested; never assume order); Danamon/account9 AMBIGUOUS_COLUMNS from Date + Posting Date, with repeated account/currency/period/opening/closing metadata and explicit English month names; Maybank/account10 MAPPING_REQUIRED from headerless23-column/one-record export. Account7 parsed successfully. Scope expansion before parser changes: CsvAutoMapper only for a strictly identified repeated-metadata bank statement schema with explicit Posting Date, named period fields and unambiguous month-name dates; retain generic duplicate-header rejection and all metadata/identity/balance validation. Capture preimage and add synthetic positive/conflicting metadata/unknown header negatives. Do not guess positional Maybank semantics or BCA date order.

## Delivered behavior and root cause

The actual intake/parsing worker was absent while ClamAV1.5.5/signatures28208 was ready. Its last old heartbeat was11:31:46WIB; no retained fatal/OOM log establishes the exact historical exit cause. The lifecycle had no automatic restart after normal Laravel memory recycling or a crash, and the launcher cleanup forcibly stopped its owned intake process when the console exited. The managed path also inherited Laravel's default128MiB recycle threshold without an explicit PHP memory guard. These verified lifecycle weaknesses have been addressed; an unobserved historical OOM is not claimed.

Detached exclusive supervisor, fixed512MiB PHP child,384MiB/1hour recycling, renewed busy heartbeat, identity/config guards, bounded retry/backoff and signed start/restart audits now protect intake/parsing. Explicit stop remains cooperative. START_FAROS_APP calls intake:ensure and retains this supervisor after console closure. Authorized Admin activation/status is available in the mint Scan & Parsing panel on Rekening Koran. Route/service authorization, CSRF, throttle, sanitized failures and server-owned fixed arguments remain enforced. Preview fixtures expose no live controls.

During an owned idle maintenance reload, a fixed3second pause requested start while the previous supervisor was still stopping; the mutex correctly skipped duplicate startup, then the old process finished stopping. The queued Danamon reparse waited until this was detected and the worker was started once both locks were free. No job was killed/reset. A distinct stopping state and the documented wait-for-both-locks procedure prevent reporting an intentional stop as automatic recovery. This was a maintenance sequencing correction, not an observed new runtime crash.

## Actual document results

| Import | Latest parse run | Verified result |
|---|---|---|
|111444e0 / BCA account7 |184a1e9d-b839-4496-bdb1-ce83b94c9fd4 |97transactions;100% parsing;13/13 validation; user confirmed DD/MM/YYYY and1–10December2026 |
|4a1dd181 / BCA account8 |d3217e36-9255-4e64-b438-5b14a55186b3 |51transactions;100% parsing;13/13 validation; user confirmed DD/MM/YYYY |
|4a9bb439 / Danamon account9 |c20665e9-0101-4516-99bb-eda51b4dc3d0 |24transactions;100% parsing;12/13 validation; account_identity still fails |
|48780d22 / Maybank account10 |c339c098-3fbb-4eec-9117-2ab37c27acf4 |Clean scan; PARSER_MAPPING_REQUIRED for a headerless23column single-record export |

Both BCA documents passed normal automatic submission, followed by separately recorded reviews during ongoing user activity; final observed status reviewed, approved_at NULL. The repair helper requested parsing only and did not review or approve. Authenticated statement.submitted/auto_submitted/reviewed events are in workflow-proof.json. Danamon retains its complete source account number:12digits versus10in the master, differing by two leading zeros. User explicitly answered that bank verification is needed. No normalization/master edit or approval was performed. Maybank requires an export with headers or a verified official positional layout; guessing transaction semantics is unsafe.

All four original checksums and signed scan events authenticate. Both BCA normalized evidence sets authenticate with validated=true; Danamon authenticates with validated=false. Latest intake/parsing queue is empty and supervised worker is active. Old failed attempts remain as history; no duplicate upload was required.

## Changed files, schema and relationships

The exact20 owned runtime/test/helper paths and hashes are in manifest.json; eight modified paths have task-start preimages and the combined scoped owned.patch. Runtime ownership: IntakeRuntime, intake-runtime routes, START_FAROS_APP, IntakeController return data, web routes, canonical/fallback statement view includes, CsvAutoMapper, and new IntakeWorkerLauncher/Supervisor/Control/Controller/partial. Four focused test classes and three task helpers are new. Shared dirty files were edited by scoped hunks; unrelated SAP, bank automation, holding and reconciliation changes were preserved.

No new migration/table/column/relationship.34existing migrations all Ran, including the earlier holding designation migration. The [lifecycle relationship diagram](../architecture/INTAKE_WORKER_LIFECYCLE.md) documents infrastructure relationships; no ERD/data dictionary schema change is needed. The [manual](../guides/INTAKE_WORKER_AUTOMATIC_RECOVERY.md) and WINDOWS_INTAKE_RUNTIME introduction describe activation, stop, recovery bounds and document outcomes.

## Focused verification and evidence

- Latest result per class/test:84unique cases,83PASS/1SKIP,493assertions,0failures. Raw earlier failed test assumptions and corrected reruns remain; test-verification.json identifies the final evidence source for every case. Scope: worker lifecycle/launcher/memory/identity, permissions/injection/audit failure, scan quarantine/integrity, CSV metadata/date ambiguity/identity and existing submission-review-approval negatives. No unrelated full sweep.
- Actual ClamAV integration: clean PDF/XLSX/CSV and real timeout fail-closed tests PASS with opt-in enabled. EICAR fixture test SKIP because host antivirus removed the official fixture; no protection exclusion or bypass. This is not an EICAR pass claim.
- Eight synthetic Testing browser checks PASS through normal login/CSRF forms and GET/status: Admin control present, no runtime command fields, sanitized status, desktop1672/1366 and mobile390 no page overflow/JS exceptions. Screenshots visually inspected. Own QA retired and own browser/server stopped. No actual browser worker activation or business UAT claim; positive detached activation was exercised locally through the authorized control service, and HTTP activation through feature tests.
-14owned PHP files lint PASS; Blade compiled successfully; PowerShell AST has zero errors; migration status retained. Supervisor unit tests use real tiny child processes to verify recycling, crash circuit and cooperative stop without consuming finance jobs.
- Source/finance preservation: sap_data_sources4, sap_snapshots12, cash_workflows7, cash_snapshots0 and bank_transactions435 retain exact fingerprints. Global reconciliation cases/snapshots5→7 reflect concurrent workflows; the original five cases and five snapshots retain exact subset fingerprints. preservation.json lists the two concurrent additions and timestamps. No claim that global reconciliation counts stayed unchanged.

Evidence: [latest source checks](../evidence/intake-worker-recurrence/2026-12-12/source-verification.json), [tests](../evidence/intake-worker-recurrence/2026-12-12/test-verification.json), [runtime audits](../evidence/intake-worker-recurrence/2026-12-12/runtime-proof.json), [workflow proof](../evidence/intake-worker-recurrence/2026-12-12/workflow-proof.json), [browser](../evidence/intake-worker-recurrence/2026-12-12/browser/results.json). Engineering delivery audit binds the scoped manifest; see delivery-audit.json after final recording. No SAP business document write, queue reset or approval-policy change.

## Limits, user action and rollback

Refresh Rekening Koran/Riwayat with Ctrl+F5. Both BCA files are ready for the existing approver. Keep Danamon held until verified bank identity; obtain a supported Maybank export/layout. No reupload is needed for the two BCA files.

Automatic retry stops after five failures in10minutes; an unresponsive locked process is reported for inspection and is not killed automatically. The supervisor itself is detached infrastructure, not an installed Windows boot service. After machine restart, launch FAROS normally or use the authorized activation button. No promise that all infrastructure failures can never recur. Technical results do not mark canonical business UAT or advance a phase; this is already authorized maintenance.

Rollback only this task's scoped hunks/new files after merging current shared work. Request cooperative stop and wait for worker AND supervisor locks to release; never force-kill an active job. Restore owned deltas with reference to preimages, not entire shared files. Keep original uploads, signed audits, parse attempts, reviewed statements, source snapshots, reserved queue jobs and all concurrent finance history. No database rollback/reset or SAP write is part of this repair.
