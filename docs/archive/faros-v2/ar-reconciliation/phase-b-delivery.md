> **Arsip historis.** Lihat [indeks dokumentasi aktif](../../../README.md) untuk kondisi implementasi terkini.

# FAROS V2 AR - Phase B local delivery

**Implemented and enabled locally, 19 November 2026.** Authority: user `lanjutkan phase B`. This completes the authorized implementation increments B1-B7 for the safe local scope. Financial acceptance remains conditional on the external evidence/configuration limits below. Existing FAROS, SAP read-only and Bank financial policies are preserved. Production was not deployed.

The AR workspace now provides nine journeys, six calculated KPIs, source-aware invoice/payment pagination and filters, separate SAP/matching/workflow statuses, explainable single/group recommendations, many-to-many FAROS attribution with locked capacity, existing independent approval/snapshots, signed exceptions/notes/assignment/private evidence, aging, authenticated Bank traces and guarded weekly receipt planning. Current open balances are never invented from image numbers or current paid status.

Existing premium logo/sidebar/lighthouse/skyline/fonts remain. Scoped AR styling prevents overlap with legacy CSS. [Desktop](../../../faros-v2/ar-reconciliation/evidence/phase-b/browser-12/ar-1672.png), [full page](../../../faros-v2/ar-reconciliation/evidence/phase-b/browser-12/ar-1672-full.png), [mobile](../../../faros-v2/ar-reconciliation/evidence/phase-b/browser-12/ar-390.png). This follows the reference composition; it is not a pixel-identity claim. The three statuses and evidence notices need more space than the static reference.

Validation: **130 unique backend tests/1084 assertions PASS; 35 native browser checks PASS; real two-process reservation race PASS.** [Full results and limitations](15-test-results.md). Full local/Testing audit chains valid. Original migrations/UAT hashes unchanged. Source delta and syntax evidence are machine-readable; no Git/commit claim is made.

Actual SMA Testing has 1 matched /919 need review /6 discrepancies among 926 invoices; 925 open amounts cannot yet be established. No actual financial case, claim, approval or SAP allocation was created by this implementation. The local analysis cache was built through the existing queue, then pages read indexed FAROS evidence without per-row SAP calls. Recorded cached CLI profiles range about0.54-1.31 seconds (ordinary view audit included); ten concurrent CLI processes succeeded, not a 15k/13-company HTTP capacity certification.

Migration: `2026_11_19_000026_create_ar_workspace_tables.php`, four additive tables; both guarded loopback schemas now 29 migrations/68 tables. No original migration/table was removed. The four empty new Testing sidecars were rebuilt once during development before use; actual migration used final schema. Data dictionary/ERD in document12.

Local setting `FAROS_AR_WORKSPACE=true`; default config remains false for environments without explicit activation. Existing owned reconciliation worker cooperatively reloaded 10804 -> 19504; web/SAP/intake retained. An authorized queued AR run completed. No role/grant/source-version/Bank-policy change. No .env, credential or private runtime file is included in archives.

Limits: full historical opening/IR proof, drawn DP and unsupported complex credit/tax/FX contracts, thirteen real-source configuration/business UAT and 15k-invoice/native ten-session load testing remain unverified. Unknown/blocked values are shown explicitly. Gmail remains pending configuration by user instruction. These limits cannot be solved by bypassing source checks or posting to SAP.

Rollback: set the local AR flag false, stop new AR analysis dispatch and let owned in-flight work settle safely; restore only owned hunks after hash comparison. Keep populated sidecars, signed claims/tasks/audit and approved snapshots. Do not down/reset original tables or overwrite later shared-file work. No SAP rollback is needed. Detailed [implementation scope](14-implementation-plan.md), [manual](07-ar-green-premium-ui.md) and [scores](05-ar-recommendation-engine.md).

## Exact source ownership

The additive files and minimal shared edits below were compared to the before archive. The obsolete Bank DOM assertion changed only its expected marker; financial negatives remain.

| Change | File |
|---|---|
| ADDED | `faros-app/app/Http/Controllers/ArWorkspaceController.php` |
| MODIFIED | `faros-app/app/Http/Controllers/BankReconciliationController.php` |
| MODIFIED | `faros-app/app/Http/Controllers/DocumentReconciliationController.php` |
| MODIFIED | `faros-app/app/Http/Controllers/WorkspaceController.php` |
| ADDED | `faros-app/app/Jobs/AnalyzeReceivables.php` |
| ADDED | `faros-app/app/Models/ArAllocationClaim.php` |
| ADDED | `faros-app/app/Models/ArAnalysisRun.php` |
| ADDED | `faros-app/app/Models/ArDocumentResult.php` |
| ADDED | `faros-app/app/Models/ArExceptionTask.php` |
| MODIFIED | `faros-app/app/Services/GlobalSourceContext.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArAnalysis.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArExceptions.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArProposals.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArReceiptPlanning.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArRecommendations.php` |
| ADDED | `faros-app/app/Services/Reconciliation/ArWorkspace.php` |
| MODIFIED | `faros-app/app/Services/Reconciliation/DocumentSettlement.php` |
| MODIFIED | `faros-app/app/Services/Reconciliation/FinancialEvidenceProjection.php` |
| ADDED | `faros-app/app/Services/Reconciliation/PaymentInstruments.php` |
| MODIFIED | `faros-app/app/Services/Reconciliation/ReconciliationWorkflow.php` |
| MODIFIED | `faros-app/app/Services/WorkingCapital/CashEvidence.php` |
| MODIFIED | `faros-app/app/Support/OperationMessage.php` |
| MODIFIED | `faros-app/config/v2.php` |
| ADDED | `faros-app/database/migrations/2026_11_19_000026_create_ar_workspace_tables.php` |
| ADDED | `faros-app/public/css/ar-workspace.css` |
| MODIFIED | `faros-app/public/js/bank-multiple-allocation.js` |
| MODIFIED | `faros-app/resources/views/layouts/dashboard-v3.blade.php` |
| ADDED | `faros-app/resources/views/workspace/pages/ar-activity.blade.php` |
| ADDED | `faros-app/resources/views/workspace/pages/ar-detail.blade.php` |
| ADDED | `faros-app/resources/views/workspace/pages/ar-exceptions.blade.php` |
| ADDED | `faros-app/resources/views/workspace/pages/ar-workspace.blade.php` |
| MODIFIED | `faros-app/routes/web.php` |
| ADDED | `faros-app/tests/Feature/ArWorkspaceV2Test.php` |
| MODIFIED | `faros-app/tests/Feature/GlobalSourceTest.php` |
| ADDED | `faros-app/tests/Unit/ArRecommendationsTest.php` |
| ADDED | `faros-app/tests/Unit/PaymentInstrumentsTest.php` |
| ADDED | `scripts/ar-allocation-race.py` |
| ADDED | `scripts/ar-workspace-activation.php` |
| ADDED | `scripts/ar-workspace-browser.py` |
| ADDED | `scripts/ar-workspace-concurrent.py` |
| ADDED | `scripts/ar-workspace-delivery.py` |
| ADDED | `scripts/ar-workspace-final-audit.php` |
| ADDED | `scripts/ar-workspace-js-check.py` |
| ADDED | `scripts/ar-workspace-reload.ps1` |
| ADDED | `scripts/ar-workspace-runtime.php` |
| ADDED | `scripts/qa-ar-workspace.php` |
