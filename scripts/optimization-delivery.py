"""Seal only this task's owned runtime/test/engineering deltas, not shared dirty work."""
from pathlib import Path
import difflib,hashlib,json,subprocess,xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent;OUT=ROOT/'docs/evidence/platform-optimization/2026-12-14'
modified=['resources/views/layouts/dashboard-v3.blade.php','.env.example','phpunit.xml','routes/console.php','resources/views/workspace/pages/ar-automatic-approval.blade.php','resources/views/workspace/pages/ar-detail.blade.php','public/js/operations-v3.js','public/js/control-v3.js','app/Models/ApDocumentResult.php','app/Models/ArDocumentResult.php','app/Models/SapSnapshotRow.php','app/Providers/AppServiceProvider.php','app/Services/ManagedWorkerSupervisor.php','app/Services/Reconciliation/SnapshotEvidence.php','app/Http/Controllers/ApWorkspaceController.php','app/Http/Controllers/ArWorkspaceController.php']
added=['app/Casts/EvidencePayload.php','app/Jobs/WarmDocumentWorkspace.php','app/Jobs/RecordDocumentWorkspaceView.php','app/Services/EvidencePayloadStore.php','app/Services/EvidenceStorageMaintenance.php','app/Services/HostCapacity.php','app/Services/Reconciliation/DocumentWorkspaceDisplay.php','app/Services/Reconciliation/DocumentWorkspaceAccessAudit.php','app/Support/DocumentRunDisplay.php','config/performance.php','public/js/document-workspace-display.js','resources/views/workspace/pages/document-workspace-preparing.blade.php','routes/evidence-maintenance.php','tests/Feature/PlatformOptimizationTest.php',
 'database/migrations/2026_12_14_000001_add_shared_evidence_payload_storage.php','database/migrations/2026_12_14_000002_add_document_read_generations.php','database/migrations/2026_12_14_000003_invalidate_evidence_storage_transitions.php']
names=['faros-app/'+x for x in modified+added]
names+=['scripts/'+x for x in ['install-evidence-retention.ps1','migrate-document-generations.php','migrate-evidence-storage.php','migrate-storage-generations.php']]
names+=[p.relative_to(ROOT).as_posix() for p in sorted((ROOT/'scripts').glob('optimization-*')) if p.suffix in ['.php','.py']]
files={};patch=[];syntax=[]
for name in dict.fromkeys(names):
 p=ROOT/name;pre=OUT/'preimages'/name;before=pre.read_text(encoding='utf8') if pre.exists() else ''
 files[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest() if pre.exists() else None,'after_sha256':hashlib.sha256(p.read_bytes()).hexdigest()}
 patch.extend(difflib.unified_diff(before.splitlines(keepends=True),p.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name if pre.exists() else '/dev/null',tofile='b/'+name))
 if p.suffix=='.php':
  r=subprocess.run(['php','-l',str(p)],cwd=ROOT,capture_output=True,text=True);assert r.returncode==0,(name,r.stdout,r.stderr);syntax.append(name)
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
r=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
assert r.returncode==0,r.stderr
cases={}
# Later per-case evidence supersedes earlier attempts; failed historical runs retained.
for file in ['tests-regression.xml','tests-final.xml','tests-financial-final.xml','tests-delivery-final.xml','tests-route-rollback.xml','tests-retained-final.xml']:
 for c in ET.parse(OUT/file).iter('testcase'):
  cases[c.get('classname')+'::'+c.get('name')]={'assertions':int(c.get('assertions','0')),'passed':not any(c.find(t) is not None for t in ['failure','error','skipped']),'evidence':file}
assert all(c['passed'] for c in cases.values())
b=json.loads((OUT/'browser-checks.json').read_text());assert not b['errors'] and all(c['passed'] for c in b['checks'])
v=json.loads((OUT/'final-integrity-storage.json').read_text());assert v['all_passed'] and len(v['snapshots'])==12 and all(s['raw_digest_and_signed_publication'] for s in v['snapshots']) and all(s['passed'] for s in v['original_current_reader'])
reclaim=json.loads((OUT/'reclaim-applied.json').read_text());assert reclaim['identical_rows_and_triggers'] and reclaim['before']==reclaim['after']
renders={}
for source in [2,3]:
 for suffix in ['', '-default']:
  data=json.loads((OUT/f'actual-render-{source}{suffix}.json').read_text());assert all(data[m]['prepared'] for m in ['ar','ap']);renders[str(source)+suffix]=data
storage=json.loads((OUT/'storage-final.json').read_text())
summary={'all_latest_tests_passed':True,'tests':len(cases),'assertions':sum(c['assertions'] for c in cases.values()),'cases':cases,'browser_checks':len(b['checks']),'reverse_patch_checked':True,'php_syntax_files':syntax,'storage_integrity_passed':True,'all_eight_renders_ready':True,'renders':renders,'migrations':v['migrations'],'allocated_mib_after':storage['allocated_mib'],'reference_file_before':reclaim['file_bytes_before'],'reference_file_after':reclaim['file_bytes_after'],'files':files,'scope':'AR/AP, shared SAP evidence, directly related Bank/Dashboard readers, retention and read-worker/MySQL capacity. No full application sweep or business UAT.'}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:summary[k] for k in ['tests','assertions','browser_checks','reverse_patch_checked','storage_integrity_passed','all_eight_renders_ready','allocated_mib_after']}))
