# Bank movement display speed — 13 December 2026

Authorized maintenance within current phase. Scope: Rekonsiliasi Bank all-account movement card; directly related Bank-to-GL daily display evidence and polling. Existing matching, approvals, financial evidence and SAP remain unchanged.

Ownership: BankWorkspaceSummary initial cache probe; BankWorkspaceProjection cold daily-only branch; bank-summary-refresh incremental rendering and versioned early control-v3 bootstrap; focused tests and this report/evidence. Preserve prior dirty changes. No migrations; existing relationships account → authenticated SAP snapshot → signed journal rows → daily movement → approved statement comparison retained.

Acceptance: daily-only builds authenticate original source and compute identical Decimal totals without building candidate partners/documents; unknown remains null; cached evidence still rejects revoked permission/source/window/tampering. Already available accounts appear while other accounts prepare. Record focused tests and local timings without claiming an unmeasured SLA.

Rollback: revert only this task's added daily branch and polling hunk against preimages in docs/evidence/bank-movement-speed/2026-12-13, never restore shared files wholesale. Display-only cache naturally invalidates with original code binding; no finance rollback necessary.

Initial finding: cold daily requests currently build full partner/document/payment catalog before reducing to daily totals; every account repeats this work. Pending poll response also discards usable partial HTML. No evidence or financial policy bypass is authorized.

Implementation: initial navigation now probes all active scoped accounts using deferBuild=true, so cached verified amounts appear immediately and only genuinely cold evidence queues a job. Daily cold builds skip candidate partner/document/payment catalog construction after the same complete source authentication and original journal-line validation. Polling renders partial verified rows immediately, uses delegated retry after replacement, checks source revision and stays bounded at120attempts/2seconds with30second request timeout. All calls remain GET.

Measured actual SMA/source2/Production, original published snapshot through12December and approved statements1?10December: four accounts complete; total movement difference?5000.0000; sum absolute600005000.0000;90finalized/17review/2unmatched unchanged. Warm whole-summary samples2.049s and1.696s (CLI read model, not browser navigation SLA). Isolated code-bound cold benchmark same account/source/window: old65.858s, new62.032s during concurrent local work; source authentication remains the dominant cold cost, so no claim of instant cold preparation. Existing worker continues, no purge/force termination or policy/TTL relaxation. One direct manual warm attempt encountered an active display build lock; final complete read succeeded. This is retained evidence, not hidden as a pass.

Browser:7/7 isolated Chromium checks passed (partial visibility, completion, GET only, explicit failure/retry, delegated retry, source-change cancellation, bootstrap syntax; duplicate mount also guarded). Actual authorized static Blade screenshots1366?900 and390?1000 show4account links, net?5000 and no overflow. No visual redesign; original Green Premium cards/account panels retained. These are engineering checks, not logged-in business UAT.

No schema/migration/ERD relationship change, SAP request/write, finance approval/matching mutation, tenant/master/grant change or phase advance. Code binding invalidates dependent Dashboard display caches normally; existing Dashboard recovery remains intact. Only original cold proofs may need preparation again; missing evidence is never zero. Canonical UAT checklist unchanged.

Dependent Dashboard1 check: conservative shared-service code digest invalidates its old display as designed; authorized read returned PREPARING and queued the original unique warmer, without finance/SAP writes. Existing status/retry recovery retained. The rerunnable prior dashboard-empty diagnostic helper also refreshed its actual.json output (previous signed manifest/rendered HTML/screenshots retained); current diagnostic copied to this task's dashboard-dependent-read.json. Do not misread the old delivery's actual.json as immutable original capture. No fabricated restoration of its prior measured timing.


Existing relationship (unchanged):
```mermaid
flowchart LR
  A[Authorized company/source accounts] --> P[Original authenticated SAP publication]
  P --> J[Validated account journal lines]
  J --> D[Encrypted daily totals: original scope and 900s age]
  S[Approved statement: original evidence] --> C[Original comparison calculator]
  D --> C
  C --> I[Initial warm card or incremental partial display]
```
Full candidate/document views retain their own asynchronous preparation. Daily display data is never used as approval/capacity input.


Final verification: 32/32 unique focused backend cases, 192 assertions using latest case provenance (test-summary.json). Initial suite32cases/185assertions retained with one cold-tab failure and one prior-trend error, both original statement file-integrity checks. Recheck with isolated TEST_TOKEN fake storage:3cases/35assertions PASS, including latest initial-navigation probe assertion. No production statement integrity check was changed or bypassed; initial intermittent file issue is not claimed to be an arithmetic regression or proven external cause. Browser7/7 PASS. Latest dependent Dashboard1 READY again at15:03:24UTC: bank?5000, AR2533420577.67, AP715351074 (dashboard.json). Partial real cache-expiry capture1.761s shows3/4 without losing ready accounts; final all-ready earlier samples1.696?2.049s. Screenshot full and partial states retained separately. Engineering fixture checks do not certify business UAT.

Changed runtime files: faros-app/app/Services/Reconciliation/BankWorkspaceSummary.php; BankWorkspaceProjection.php in the same directory; faros-app/public/js/bank-summary-refresh.js; control-v3.js. Focused test changes: BankGlAsyncDisplayTest.php and BankWorkspaceSummaryTest.php. Audit delivery records hashes, test counts and local scope only; original per-job bank.display_evidence_prepared audit remains. Guides, architecture note, handover and local diagnostic/visual scripts included; no unrelated feature implementation.

Final live read after normal worker preparation:1.740s,4/4complete,pending=false, net?5000.0000 (read.json). Full screenshots regenerated from this exact read; partial screenshots retained. No forced worker stop/restart.
