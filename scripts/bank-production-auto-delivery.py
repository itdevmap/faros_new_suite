from pathlib import Path
import json,hashlib,difflib
R=Path(__file__).resolve().parent.parent;E=R/'docs/evidence/bank-production-auto-approval/2026-12-12'
v=json.loads((E/'verify.json').read_text());tests=json.loads((E/'tests-summary.json').read_text())
assert v['automation']['status']=='completed' and v['final_allocations']==90 and v['matching_counts']['pending_approval']==0 and v['matching_counts']['finalized']==90 and v['same_original_run'] and v['allocations_equal_bank_amounts'] and v['state_signatures_valid']
assert len(v['automatic_snapshots'])==2 and all(s['authenticated'] and s['report_readable'] for s in v['automatic_snapshots'])
assert tests['tests']==tests['passed']==30 and tests['assertions']==236
files=json.loads((E/'owned-existing-files.json').read_text())+['faros-app/resources/views/workspace/pages/bank-summary.blade.php'];manifest=[];diff=[]
for f in files:
 old=E/'preimages'/f
 if not old.exists():old=E/'preimages'/Path(f).name
 a=old.read_bytes();b=(R/f).read_bytes();manifest.append({'path':f,'before_sha256':hashlib.sha256(a).hexdigest(),'after_sha256':hashlib.sha256(b).hexdigest()})
 diff.extend(difflib.unified_diff(a.decode('utf-8-sig').splitlines(True),b.decode('utf-8-sig').splitlines(True),fromfile='preimage/'+f,tofile=f))
f='faros-app/tests/Feature/BankProductionAutomaticApprovalTest.php';manifest.append({'path':f,'new':True,'after_sha256':hashlib.sha256((R/f).read_bytes()).hexdigest()})
(E/'file-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8');(E/'owned-contextual.patch').write_text(''.join(diff),encoding='utf8')
note='''<!-- BANK_PRODUCTION_AUTO_APPROVED_20261212 -->
12December2026 latest user explicitly authorizes completing matched Bank transactions automatically, superseding earlier Testing-only automatic financial boundary. Delivered signed production_exact_approval opt-in (legacy default false); machine-only guarded Bank exact matching stage entry, original publisher/permissions/company grants/role and amount policy/evidence/hold/source/capacity checks retained. Manual self review/approval, statement/AR/AP/transfers and TestingWorkflowAccess unchanged. Each system stage signs its own machine decision proof; historical reports verify original policy and three stages even after disabling new automation. No SAP write, new role or table/migration.

Actual SMA/company1/source2/Production/account3: adopted original completed run98f25234-97b7-4279-9c41-5a7135eb188e (no duplicate matching/reservations), signed directive1b5f2711-a32f-4b22-9c9a-228c13b8bccd, executor4 existing full bank rights. All90previously provisional Matched now FINALIZED with90final allocations and2approved snapshots (82+8), all signed source/state/stage proofs authenticated and report-readable.17review (11hard/6ambiguous) and2unmatched unchanged. pending_approval0; actual repeat request reused same run, no duplicate queue/allocations. Bank-to-GL final90/open19, GL final90/open40; original150m account balance difference unchanged—approval matching does not invent a balanced ledger.

30unique latest focused tests/236assertions PASS; initial Hold test lacked CommandCenter fixture and was corrected without runtime bypass; full original XML retained. Current Production opt-in, manual independence, ambiguous/hold/switch/policy/revocation/idempotency/history/report and existing Testing automation regressions covered. Two redacted static actual-component captures1672/390 inspected; no overflow, visible90selesai/approved FAROS and Disetujui otomatis, no accept-draft control for finalized selection. Not logged-in browser/businessUAT. Managed idle reconciliation worker cooperatively15848->3384, normal jobs257/259completed, queue idle; unrelated services retained, no purge/forced termination. Real finance history intentionally expanded by authorized Bank approvals only; source statements/SAP unchanged.5runtimefiles+newProductiontest/helpers/docs. Review/evidence/rollback: docs/reviews/BANK_PRODUCTION_AUTO_APPROVAL_20261212.md and docs/evidence/bank-production-auto-approval/2026-12-12. Manual/architecture updated. User Ctrl+F5 Matching; no per-item draft/review/approve. No phase advance/canonical UAT change.
<!-- /BANK_PRODUCTION_AUTO_APPROVED_20261212 -->

'''
for f in ['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
 p=R/f;s=p.read_text(encoding='utf-8-sig')
 if '<!-- BANK_PRODUCTION_AUTO_APPROVED_20261212 -->' not in s:p.write_text(note+s,encoding='utf8')
p=R/'docs/reviews/BANK_PRODUCTION_AUTO_APPROVAL_20261212.md';s=p.read_text(encoding='utf8')
if '## Delivered result' not in s:
 s+='''

## Delivered result

'''+note+'''
## Exact changed runtime files

'''+ '\n'.join('- `'+f+'`' for f in files)+'''

New test Feature/BankProductionAutomaticApprovalTest extends existing isolated Production contract (five inherited default-off/manual protections plus six new positive/negative cases). Helpers: bank-auto-production-preimages.py, bank-production-auto.php, bank-production-auto-worker-reload.ps1, bank-production-auto-preview.php, bank-production-auto-screenshot.py, bank-production-auto-delivery.py and bank-production-auto-audit.php. Documentation: review, architecture/BANK_WORKBENCH_AUTOMATION, guides/BANK_APPROVAL_WORKFLOW, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG. Earlier plan's separate authority service was implemented as guarded methods in existing BankMatchingAutomation to minimize changes. Five runtime files, no frontend framework/CSS/JS changes or new endpoints. Shared dirty files preserved contextually.

## Cause and policy boundary

Old policy enabled automatic approval but executor required TestingWorkflowAccess for every source. SourceProduction therefore correctly fell back to candidate-only Matched/READY_FOR_REVIEW and manual handoff. User now explicitly authorizes final automatic decisions. New signed boolean enables Production exact only, without changing ordinary Production independence or giving a role general self approval. Legacy policies remain default-off for Production. Executor must retain all five Bank stage rights, company approval access, active source and central Production switch. Existing published ApprovalPolicy role/amount authority is still enforced; insufficient roles stop automation rather than silently relax workflow.

The separate transitionAutomatic entry verifies the signed current directive/run/case/results, full source namespace and case maker/executor; exact selected candidate hashes, every hard constraint, amount cap, exact allocation values/current state and human holds before every submit/review/approve stage. No public request flag routes manual cases to it. Original ReconciliationWorkflow still validates source/canonical proof, optimistic version, reservations, capacity, audit chain and publishes normal immutable snapshots. All three stages have signed matching.automatic_stage evidence distinguishing automated decisions from independent human reviews. No SAP posting or AR/AP settlement is inferred.

## Data model / relationships

Physical ERD unchanged; existing audit_events/reconciliation_cases/reconciliation_snapshots/bank_allocations/reservations used. Dictionary: signed automation definition production_exact_approval boolean; matching.automation_case entity_ids.results binds exact source result UUIDs; matching.automatic_stage binds case content hash, executor/company/environment, run/policy UUID, stage status and resulting version. Read-only ManagementReports accepts a same-executor Production Bank snapshot only with original enabled exact directive and all three authenticated stage proofs. Later policy disable/revision does not corrupt completed history. No Testing exception broadening.

```mermaid
flowchart LR
 P[Explicit signed Production exact directive] --> G[Current namespace and all hard gates]
 R[Existing completed candidate run and reservations] --> G
 G --> A[Original accept creates Bank case]
 A --> S[Guarded machine submit / review / approve]
 S --> E[Three signed automatic-stage records]
 S --> F[Original publisher: snapshots and final allocations]
 E --> H[Historical report validation]
 F --> H
 G -->|ambiguous / hold / incomplete| M[Keep human review]
```

## Actual verification

Original snapshot3841020c-a775-4abe-8b85-5a780a12f9fe/sourceversion4/cutoff12Dec and original candidate run retained. 90finalized/90allocations/2snapshots; pending0, review17, unmatched2. Snapshotd0b57c59-8472-4310-b7ad-3704e1681338 has82allocations; snapshot433f99f4-08e0-4976-8a1e-93dda45244db has8. Full bank amount equals final sum for every finalized transaction; current-state signatures and each snapshot's original case/stages authenticate; original report reader accepts both. Read-only Bank-to-GL shows90bank and90GL fully allocated,19bank/40GL open, historical closing difference150m unchanged. Repeat real request reuses original run and leaves queue empty/90allocations.

Normal managed worker executed financial requests (not direct DB state edits or transient financial impersonation). Existing worker verified idle and exact command, cooperatively stopped15848 and replaced3384hidden, no duplicate worker. First100results yielded82eligible transactions, final9results yielded8; normal Finalize jobs257/259 finished. Remaining review/unmatched not auto accepted. No new synchronization or SAP HTTP was needed. No source/account/role settings mutation except explicit signed automation directive; financial snapshot/allocation/state/audit changes are the requested business action and must not be described as untouched finance.

## Tests / screenshots / limitations

tests-summary.json merges latest per class/name: full automation.xml30cases had one fixture error (Hold task absent because new fixture did not enable CommandCenter), corrected test-only setup; production-final.xml6/42 passes; final-display.xml1/17 supersedes original positive case, total30unique/236assertions allpass. Initial first.xml2/18 and failing full evidence retained. Existing19Testing automation cases and five inherited Production default-off/manual cases remain covered. Checks include negative manual self-review/automatic entry, changed source/policy/kill switch, revoked Testing role/company authority, no amount-only/ambiguous/missing-reference approval, holds, returned decisions, capacity/idempotency, historical report compatibility, source revisions and global company grants. No unrelated full application sweep or live external SAP/browser UAT claim.

actual-view.json proves actual controller automatic flag/finalized selected label and90final header; source-sensitive descriptions redacted before saved static component capture, selected detail pane omitted for privacy. Screenshots1672/390 both no page overflow;12visible actual Disetujui otomatis labels, no Terima Saran ke Draft button for finalized selection. No form submitted by screenshot tool. User refreshes Ctrl+F5 to see90selesai/approved FAROS. Future eligible matches use existing publication/workbench POST queue; unresolved or manually held/rejected/drafted decisions stay protected. An account's closing balance can still differ after matching all90 eligible flows; this action does not record missing transfers/fees or force GL/bank equality.

## Operations and rollback

Status: php scripts/bank-production-auto.php status. Local exact-scoped enable preserves existing amount limit; disable revokes Production exact flag while retaining prior general enabled/Testing setting. These helpers require original local DB and authorized existing actor; no public configuration endpoint. Long-lived reconciliation worker must load orchestration code cooperatively; no SAP/intake restart needed. Production automatic settings remain separate from Testing single-actor mode.

To rollback future execution, disable explicit Production directive first, then reverse only owned contextual hunks after checking manifest/preimages. Retain historical automatic proof reader for already-issued Production snapshots even if orchestration is rolled back; old readers without compatibility should fail closed rather than rewrite evidence. Never delete/reverse approved snapshots, allocations, audit or source records as a code rollback. Any financial reversal requires its normal separately-authorized process. Existing earlier six-digit account displays, GL date bounds/latency, roles, other modules and canonical UAT untouched; no phase gate opened.
'''
 p.write_text(s,encoding='utf8')
print(json.dumps({'runtime_files':len(files),'tests':tests['tests'],'assertions':tests['assertions'],'actual_finalized':90,'actual_approved_snapshots':2,'remaining_review':17,'unmatched':2}))
