> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../README.md) untuk kondisi implementasi terkini.

# Final Premium UI delivery checkpoint - 18 November 2026

Overall result: **PARTIAL acceptance; do not label COMPLETED**. Available-source canonical UI verification passed. Some requested functionality and actual financial/runtime verification remain blocked or absent. No phase/deployment approval is implied.

Read [implementation matrix](../legacy/ui-implementation-matrix.md), [functional action mapping/results](../legacy/ui-functional-test-report.md), [visual comparison](../legacy/ui-visual-comparison-report.md), [gallery](../../evidence/final-premium/2026-11-18/index.html), [machine-readable verification](../../evidence/final-premium/2026-11-18/verification-summary.json), [changed files](final-premium-changed-files.md) and [manual/rollback](../guides/final-premium-user-guide.md).

## Result and evidence

The real existing Laravel pages were corrected sequentially across all ten menus. The primary fold, Dashboard chart/KPI links, Inbox selection/filtering, Bank table/allocation editor, AR/AP payment/aging presentation, WC baseline/actual/forecast chart and SAP/Admin forms now use the shared Premium components. Master-bank status was connected to a real guarded backend action. An actual account-catalog truncation defect was fixed by applying finance grants before bounding the selector and paginating admin metadata independently.

Actual logged-in audit:224page/tab records /1459checks /0fail across Fixture, FAROS Testing, FAROS Production local data and SAP SMA Testing. It verifies root/contract, KPI labels, tabs, table headers, card titles, panel frames and overflow. Synthetic final:1865checks /0fail /296screenshots, including two separate Testing CompanyDBs, source binding, loading/error/retry/restricted/mobile. All11canonical roots and42reachable dependencies were mapped to71runtime routes; no reachable Legacy UI root or literal empty href/action/onclick was found. [174declared controls](../../evidence/final-premium/2026-11-18/runtime-controls.json) are mapped to routes/controllers/service/permission/test families; this static inventory is not an individual PASS for every conditional branch.

Native workflow gates: Dashboard76, Statements35, Bank editor33/workflow26, AR29, AP29, WC49, SAP credentials34, Admin/Reports64, verified GL master24 and status/upload40 checks, each in its named accepted run. Shared runs are not counted twice. See final summary for the additional final Bank long-content correction run and dependency regression results.

Full PHPUnit invocation was447tests/5915assertions with2obsolete presentation assertions failing and3real ClamAV tests skipped. Failures were corrected to canonical/403 assertions without weakening auth, source, Production, cutoff, capacity or business negatives. Post-fix25tests/236assertions passed, including new catalog/status/chart/read-budget tests. Dependency regression and merged latest per-case results are recorded in verification-summary.json; the original full invocation remains a failed run. No fabricated clean full-suite claim.

Final Bank screenshot inspection found that long descriptions could hide the amount column inside the table although global page overflow passed. Scoped fixed table layout/wrapping was applied and a dedicated per-source/desktop/mobile long-content browser gate was added. **The224actual captures and296synthetic full-matrix captures precede this last Bank-only CSS correction.** Their routing/DOM-contract proof remains valid; the final wrapping pixels are proved by the separate focused synthetic run. Do not call these freshly recaptured actual Bank pixels or full pixel acceptance.

## Actual-source failure and safe correction

The first actual audit stopped on a real runtime failure:10706snapshot rows contain133988312bytes of encrypted payload while web PHP is128MiB. The prior SnapshotEvidence.get() tried to load the complete encrypted input, exhausting memory before an error UI could render. Secondary exception rendering also failed. This was not treated as a successful source screenshot.

SnapshotEvidence now checks the input budget before loading and uses bounded raw-row batches. It preserves row namespace/version hashes, canonical whole-content hash, source/current version/cutoff, coverage and signed audit checks. Oversized evidence refuses processing with an explicit canonical error and no partial result. A read-only actual128MiB probe records25MiB peak and RECON_SNAPSHOT_MEMORY_BUDGET. This is **error containment**, not successful analysis of the large snapshot. Bank/AR/AP actual financial results remain BLOCKED until the analysis read model/runtime is capacity-profiled. The UI does not substitute fixture totals or zero values.

No SAP sync worker/financial workflow was started in the actual user session. Actual audit records only readonly GETs plus global context POSTs. Temporary audit Chrome used normal user login, restored the accepted run's starting context, logged out and closed; its exact temporary profile was removed after path-boundary/process verification. Main user browser was untouched. The first failed run could not restore its original initial context; later restoration is not misrepresented as recovery of that unknown original value.

## Relationships, schema and audit

No new migration, table, index, foreign key or column;18existing migrations retained. Existing bank_accounts.is_active is reused. No SAP business document write or direct HANA DML. Financial calculation services, approval policy and snapshot immutability remain in force.

```mermaid
flowchart LR
  Company --> Source[SAP data source: company/env/CompanyDB]
  Company --> Account[Bank account: masked identity/currency/is_active]
  Source --> Account
  Source --> Snapshot[Immutable SAP snapshot + encrypted rows]
  Account --> Import[Private quarantined statement import]
  Import --> Scan[Scan + parsing + independent approval]
  Scan --> Statement[Approved statement snapshot / transactions]
  Statement --> Review[FAROS reconciliation draft/review/approval]
  Snapshot --> Review
  Account --> Status[Admin status change + expected state]
  Status --> Audit[Signed sanitized audit event]
  Review --> Audit
```

accountActive locks company/source/account and rechecks admin.companies plus expected state; activation refuses inactive/wrong source/company and duplicate active source GL. Audit bank_account.status_changed records before/afteris_active/environment/source_id without bank number or credentials. Deactivation preserves uploads, quarantine and immutable approvals. Security negatives include unauthorized finance, malformed boolean/stale state, preview409, wrong environment404, stale revision409 and duplicate GL. Intake/finance/company/source query scopes remain authoritative.

Read-only view/filter changes use existing imports.viewed / statement.viewed / bank.workspace_viewed and existing report/audit events. Client preview/plot geometry is not accounting authority. BigInt is used for local allocation preview; backend Decimal/capacity remains authoritative. WC display floats are only SVG geometry; exact values remain in services/tables.

## Outstanding acceptance

| Item | Status | Concrete next requirement |
|---|---|---|
| Process actual large snapshot | BLOCKED | Capacity-profiled bounded analysis/read model and runtime; preserve complete integrity/evidence, no partial finance totals |
| Incremental SAP sync | PARTIAL / explicitly disabled | Verified per-object historical modification/deletion contract and tests; period sync must not be relabeled incremental |
| Gmail pre-import attachment selection | PARTIAL | Add separate authorized server-backed selection/import workflow; existing fetch imports allowed attachments, Inbox currently selects imported evidence |
| Editable local AR/AP monetary allocation proposal | PARTIAL if required as a separate editor | Distinguish local proposal from official SAP allocations; current official evidence and FAROS review remain functional |
| Live scanner/OAuth/OCR/ERP financial UAT | NOT TESTED | Real external runtime evidence, separate from mocked transport/synthetic approvals;3ClamAV tests remain skipped |
| SAP Production/Staging / unavailable companies | NOT TESTED | Explicit allowed runtime/source availability; no Production source activated for screenshots |
| Full current actual pixel/reference acceptance | PARTIAL | Owner visual review; final Bank wrapping lacks a refreshed actual screenshot after audit browser cleanup; no dedicated approved UI09/10PNG |

These are not hidden behind a green UI completion status. Further work remains; the full Definition of Done has not been met. Persistent business UAT JSON/history was not rewritten or inferred from technical results.

## Provenance and rollback

No Git executable/repository metadata was available. [Baseline hashes/archive](../../evidence/final-premium/2026-11-18/source-before.json), owned diff and after hashes make the changes reviewable without overwriting concurrent work.36owned application/test files:27modified,9new. Documentation and audit scripts are listed separately. Restore only owned hunks after comparing current hashes; never reset/rollback databases, permissions, credentials, user imports or approved evidence. Existing SAP sync memory changes were preserved.

Some copied audit script labels/PNG filenames retain historical AR/Phase names; actual route/title/checks and final output directory identify the executed module. One preliminary AP harness inherited the older phase output directory; its final rerun is isolated under final-premium/ap-workflow-final. Do not use that inherited directory as new final evidence or assume its17November path establishes capture date. Failed/interrupted new-run evidence is retained and excluded from accepted totals.

Final health/audit, evidence link validation and exact latest regression counts are recorded beside verification-summary.json. This checkpoint requests owner review of the concrete artifacts; it is not business phase advancement, deployment or acceptance of the listed outstanding items.
