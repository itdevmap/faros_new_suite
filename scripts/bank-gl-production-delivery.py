"""Document this scoped repair; compare preservation hashes, never mutate finance."""
from pathlib import Path
import hashlib,json,difflib
R=Path(__file__).resolve().parent.parent
E=R/'docs/evidence/bank-gl-production/2026-12-12'
files=[
'faros-app/app/Services/Reconciliation/BankGlOpeningEvidence.php',
'faros-app/app/Services/Reconciliation/SnapshotEvidence.php',
'faros-app/app/Services/Reconciliation/BankBalanceOverview.php',
'faros-app/app/Services/Sap/SapBankOpeningCollector.php',
'faros-app/app/Http/Controllers/BankReconciliationController.php',
'faros-app/resources/views/workspace/pages/bank-gl-opening.blade.php',
'faros-app/app/Jobs/PrepareBankGlOpening.php',
'faros-app/tests/Feature/BankGlOpeningEvidenceTest.php',
'faros-app/tests/Feature/BankBalanceOverviewTest.php']
manifest=[];diff=[]
for f in files:
    new=(R/f).read_bytes();old=(E/'preimages'/Path(f).name).read_bytes()
    manifest.append({'path':f,'before_sha256':hashlib.sha256(old).hexdigest(),'after_sha256':hashlib.sha256(new).hexdigest()})
    diff.extend(difflib.unified_diff(old.decode('utf-8-sig').splitlines(True),new.decode('utf-8-sig').splitlines(True),fromfile='preimage/'+f,tofile=f))
(E/'owned-contextual.patch').write_text(''.join(diff),encoding='utf8')
(E/'file-manifest.json').write_text(json.dumps(manifest,indent=2),encoding='utf8')
a=json.loads((E/'state-before.json').read_text())['preservation'];b=json.loads((E/'state-final.json').read_text())['preservation']
preservation={k:{'unchanged':a[k]==b[k],'before_count':a[k]['count'],'after_count':b[k]['count']} for k in a}
(E/'preservation-comparison.json').write_text(json.dumps(preservation,indent=2),encoding='utf8')
tests=json.loads((E/'tests-summary.json').read_text());verify=json.loads((E/'verify.json').read_text())
assert tests['tests']==30 and tests['passed']==30 and tests['assertions']==211
assert verify['all_four_gl_available'] and verify['proof_audit_authenticated'] and all(verify['later_date_blocked'])
note='''<!-- BANK_GL_PRODUCTION_PROVEN_20261212 -->
12 December 2026: repaired missing SMA/source2/Production GL balances for comparison date 10 December. Reused explicitly enabled central Production read-only policy; removed stale Testing-only sidecar gate without relaxing bank.match.view/sap.sync.execute or execution/publication checks. Full authenticated streaming snapshot verification avoids annual payload retention. Signed explicit historical target verifies unchanged original journal prefix; all later journals remain included in native reverse opening calculation. Full 12 December remains unproven: 4 new SAP journals dated 12 December, no changed/missing old rows. Never bypassed full-period drift rejection.

Actual final run 00cf0f54-b0fd-45dd-91d0-b72f8c0e95b2 completed: 21,232 source journals examined, 4/4 accounts have GL and same-date differences at 10 December; authenticated signed audit and unchanged snapshot hash. Bank Rp572,578,808.41; GL Rp572,583,808.41; bank minus GL -Rp5,000. Individual differences remain visible and are not a completed reconciliation. Proof cutoff=10 December, snapshot_cutoff=12 December; later date blocked for all four, old readers fail closed. Retry uniqueness is per signed run; snapshot request/execution locks and stale-run guard retained.

30 unique latest focused tests / 211 assertions PASS; evidence XML and latest-case merge retained, no business UAT claim. Screenshot is an actual authorized rendered component captured statically, not a logged-in browser. Scope: Bank-to-GL, opening sidecar, snapshot authentication and SAP collector; no unrelated menu sweep. No migration/schema/phase/role/settings/financial approval/SAP business writes. Existing unrelated SAP worker sync continued independently; no forced stop, duplicate general worker or queue purge. 13 financial/source/security table fingerprints unchanged; independent sap_sync_runs changed. Review files, operations, precise ownership/rollback and evidence: docs/reviews/BANK_GL_PRODUCTION_20261212.md. Canonical UAT unchanged. Refresh Bank-to-GL with SMA/source2 and comparison date10Dec; no upload needed. For12Dec refresh SAP snapshot first and prepare evidence for that date.
<!-- /BANK_GL_PRODUCTION_PROVEN_20261212 -->

'''
for f in ['docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md']:
    p=R/f;s=p.read_text(encoding='utf-8-sig')
    if '<!-- BANK_GL_PRODUCTION_PROVEN_20261212 -->' not in s:p.write_text(note+s,encoding='utf8')
p=R/'docs/reviews/BANK_GL_PRODUCTION_20261212.md'
s=p.read_text(encoding='utf-8-sig')
if '## Delivered result' not in s:
    s+='''
## Delivered result

'''+note+'''
## Exact owned implementation files

'''+ '\n'.join('- `'+f+'`' for f in files)+'''

Supporting CLI-only helpers: scripts/bank-gl-production.php, bank-gl-production-execute.php, bank-gl-production-drift.php, bank-gl-production-state.php, bank-gl-production-screenshot.py and bank-gl-production-delivery.py. They target the authorized local source/snapshot and do not expose a public endpoint. Documentation: this review, CURRENT_PHASE, DECISION_LOG, HANDOVER_LOG, architecture/BANK_GL_OPENING_EVIDENCE and guides/BANK_GL_ANALYSIS. No table changes: physical ERD unchanged.

## Evidence and focused tests

`../evidence/bank-gl-production/2026-12-12/`: final verify.json, request.json, execution-progress.json, drift-diagnostic.json, tests-summary.json and original six JUnit runs, preservation-comparison.json, file-manifest.json, owned-contextual.patch, actual-gl-balances.png and screenshot-provenance.json. Failed first memory attempt and full-period drift attempt remain separately preserved. Final signed run replaces neither old snapshot nor audit history.

Tests cover Production enabled/default-off/rechecked gates, real authorization, immutable namespace/hash, streaming versus regular financial memory budget, native/future journals and checkpoint integrity, source drift/duplicates, explicit target and signed-date tampering, unavailable/progress/failed NULL states, older-date proof blocking later dates, retry uniqueness and stale job protection. 30 latest unique cases pass, 211 assertions. This does not certify live multiuser browser or unrelated AR/AP/Working Capital workflows.

## Source relationship and provenance

```mermaid
flowchart LR
 A[Authorized company and SAP source] --> S[Immutable authenticated snapshot]
 S --> Q[Signed exact-date request and unique run]
 Q --> C[GET native balance and journal archive]
 C --> P[Encrypted signed historical proof]
 S --> P
 P --> G[Opening plus authenticated movements through 10 Dec]
 B[Approved same-date statement] --> V[Bank-to-GL overview]
 G --> V
```

Snapshot3841020c-a775-4abe-8b85-5a780a12f9fe hash26a23c77bdedd9ce65153d4fafa6c4b05e07a0dca08c6656ada88286a3b970c6 unchanged. No replacing GL with statement balances. Reconciliation worker15848 healthy; unrelated SAP worker6412 active. Exact authorized GL service executed via transient bounded CLI under original snapshot lock because ordinary SAP worker was processing another sync. Ordinary stale GL queue item225 retained for idempotent normal handling; no queue deletion or unrelated sync retry. Current normal worker need not be stopped to see already-published10Dec proof.

## User operation and limitations

Open Rekonsiliasi Bank > Bank-to-GL, select SMA / SAP SMA Production, compare10December, refresh Ctrl+F5. All four GL rows and difference should be present. No statement re-upload/approval needed. For12December sync a new snapshot containing the four added12Dec journals, then request GL evidence for12Dec. A historical proof is never widened automatically. Net -Rp5,000 does not conceal individual account differences of +150m,0,-300.005m,+150m; investigate through existing daily Bank-to-GL source detail. No balancing journal was created.

## Rollback

Use owned-contextual.patch and preimages as review aids; reverse only this task's hunks and preserve concurrent edits. Never whole-file restore dirty shared services/controller, delete snapshot/audit/archive/queued jobs or rewrite balances. Preserve partial-proof date bound; final cutoff10/snapshot_cutoff12 deliberately causes older readers to reject this proof rather than certify12Dec. Keep signed historical artifacts immutable. Any worker code reload must use existing cooperative lifecycle after its active unrelated job, not a forced kill. User request is a repair within current gate, not a new phase approval.
'''
    p.write_text(s,encoding='utf8')
p=R/'docs/architecture/BANK_GL_OPENING_EVIDENCE.md';s=p.read_text(encoding='utf-8-sig')
s=s.replace('| activity_start / cutoff | Actual activity window, not dependency bound 1900 |','| activity_start / cutoff / snapshot_cutoff | Activity start / exact proven-through date / original immutable snapshot end; not dependency bound 1900 |')
if 'Historical proof rollback safety' not in s:s+='''

### Historical proof rollback safety

Final historical proof `cutoff` equals the proven comparison date (10 December in this case); `snapshot_cutoff` separately binds original immutable publication end (12 December). `period_verified_through` agrees with cutoff. New readers validate both identities and reject later requested dates. Pre-fix readers require cutoff=snapshot end and therefore reject these partial proofs safely. Legacy full proofs without snapshot_cutoff retain original full-end behavior. Request uniqueness includes signed run UUID, while active request and execution locks remain snapshot-scoped; an obsolete queued job cannot suppress retry or overwrite newest state.
'''
p.write_text(s,encoding='utf8')
print(json.dumps({'tests':tests['tests'],'assertions':tests['assertions'],'preserved':[k for k,v in preservation.items() if v['unchanged']],'changed':[k for k,v in preservation.items() if not v['unchanged']],'files':len(files)}))
