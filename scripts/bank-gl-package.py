"""Reviewable owned changes; latest per-case focused test provenance, no fabricated rerun."""
from pathlib import Path
import hashlib,json,zipfile,difflib,subprocess,xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/bank-gl/2026-11-22'
sha=lambda b:hashlib.sha256(b).hexdigest()
before=json.loads((O/'before.json').read_text());protected=json.loads((O/'protected-before.json').read_text())
mismatches=[p for p,h in protected.items() if sha((R/p).read_bytes())!=h]
external=['faros-app/app/Services/Reconciliation/BankReferenceException.php','faros-app/app/Services/Reconciliation/BankReconciliation.php','faros-app/app/Services/AuditTrailService.php','faros-app/app/Services/Reconciliation/BankWorkspaceProjection.php','faros-app/app/Services/Reconciliation/SnapshotEvidence.php','faros-app/routes/web.php','faros-app/database/migrations/2026_11_22_120000_index_sap_snapshot_object_scan.php']
unexpected=[p for p in mismatches if p not in external]
(O/'external-dependencies.json').write_text(json.dumps({'plan':'docs/reviews/BANK_MATCHING_LATENCY_PLAN_20261122.md','not_owned_not_rolled_back':[{ 'path':p,'captured_sha256':before.get(p,protected.get(p)),'current_sha256':sha((R/p).read_bytes())} for p in external]},indent=2))
(O/'protected-after.json').write_text(json.dumps({'hashes':protected,'mismatches':mismatches},indent=2));assert not unexpected,unexpected
latest={};provenance=[]
for name in ['tests-analysis-first.xml','tests-analysis-final.xml','tests-analysis-corrected.xml','tests-dependencies-final.xml']:
 cases=[]
 for t in ET.parse(O/name).getroot().iter('testcase'):
  row={'id':t.get('classname')+'::'+t.get('name'),'assertions':int(t.get('assertions','0')),'status':'FAIL' if t.find('failure') is not None or t.find('error') is not None else 'SKIP' if t.find('skipped') is not None else 'PASS','file':name};latest[row['id']]=row;cases.append(row)
 provenance.append({'file':name,'tests':len(cases),'failed':sum(c['status']=='FAIL' for c in cases)})
summary={'method':'Latest per-case merge of explicitly completed owned runs. Initial immutability fixture error retained; interrupted overlapping run not counted. Independent concurrent task has separate test evidence.','unique_tests':len(latest),'assertions':sum(x['assertions'] for x in latest.values()),'unresolved':[x for x in latest.values() if x['status']!='PASS'],'provenance':provenance,'cases':list(latest.values())}
assert summary['unique_tests']>=16 and not summary['unresolved'],summary
(O/'test-results.json').write_text(json.dumps(summary,indent=2))
for name in ['browser-checks','actual-checks','preservation']:
 assert json.loads((O/(name+'.json')).read_text())['status']=='PASS',name
paths={p for p,h in before.items() if p not in external and sha((R/p).read_bytes())!=h}
for pattern in ['scripts/bank-gl*','docs/reviews/BANK_GL_*.md','docs/guides/BANK_GL_ANALYSIS.md','faros-app/app/Services/Reconciliation/BankGlAnalysis.php','faros-app/resources/views/workspace/pages/bank-gl-*.blade.php','faros-app/public/css/bank-gl-analysis.css','faros-app/tests/Feature/BankGlAnalysisTest.php']:
 paths.update(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file() and p.relative_to(R).as_posix() not in before)
manifest=[];patch=[];lint=[]
with zipfile.ZipFile(O/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p,h in before.items():
  b=(O/'preimages'/p).read_bytes();assert sha(b)==h,p;z.writestr(p,b)
with zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(paths):
  b=(R/p).read_bytes();manifest.append({'path':p,'action':('MODIFIED_SHARED' if p in ['faros-app/app/Http/Controllers/BankReconciliationController.php','faros-app/resources/views/workspace/pages/bank-summary.blade.php'] else 'MODIFIED') if p in before else 'NEW','before_sha256':before.get(p),'after_sha256':sha(b)});z.writestr(p,b);old=(O/'preimages'/p).read_bytes() if p in before else b''
  patch.extend(difflib.unified_diff(old.decode('utf8-sig').splitlines(keepends=True),b.decode('utf8-sig').splitlines(keepends=True),fromfile='before/'+p,tofile='after/'+p))
  if p.endswith('.php') and not p.endswith('.blade.php'):
   result=subprocess.run(['php','-l',str(R/p)],capture_output=True,text=True);lint.append({'path':p,'pass':result.returncode==0});assert result.returncode==0,result.stdout+result.stderr
  if p.endswith('.py'):compile(b.decode('utf8-sig'),p,'exec')
(O/'manifest.json').write_text(json.dumps(manifest,indent=2));(O/'owned-source.patch').write_text(''.join(patch));(O/'lint.json').write_text(json.dumps(lint,indent=2))
print(json.dumps({'files':len(manifest),'protected':len(protected),'tests':summary['unique_tests'],'assertions':summary['assertions'],'manifest_sha256':sha((O/'manifest.json').read_bytes())}))
