"""Review package: latest executed per-case results, owned patch and protected hashes."""
from pathlib import Path
import hashlib,json,difflib,zipfile,subprocess,xml.etree.ElementTree as E
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/wc-consolidation/2026-11-22'
sha=lambda b:hashlib.sha256(b).hexdigest()
before=json.loads((O/'before.json').read_text());protected=json.loads((O/'protected-before.json').read_text())
external=['faros-app/app/Services/Reconciliation/BankBalanceOverview.php','faros-app/app/Services/Reconciliation/BankGlOpeningEvidence.php']
changed=[p for p,h in protected.items() if sha((R/p).read_bytes())!=h]
unexpected=[p for p in changed if p not in external];assert not unexpected,unexpected
(O/'protected-after.json').write_text(json.dumps({'status':'PASS','protected':len(protected),'unchanged':len(protected)-len(changed),'external_changes':[{'path':p,'before':protected[p],'after':sha((R/p).read_bytes()),'owner_scope':'Independent Bank GL opening evidence correction; not owned or rolled back'} for p in changed]},indent=2))
latest={};runs=[]
for name in ['tests-initial.xml','tests-third.xml','tests-fourth.xml','tests-focused.xml','tests-corrected.xml']:
 cases=[]
 for t in E.parse(O/name).getroot().iter('testcase'):
  row={'id':t.get('classname')+'::'+t.get('name'),'status':'FAIL' if t.find('failure') is not None or t.find('error') is not None else 'SKIP' if t.find('skipped') is not None else 'PASS','assertions':int(t.get('assertions','0')),'run':name};latest[row['id']]=row;cases.append(row)
 runs.append({'file':name,'cases':len(cases),'failures_or_errors':sum(t['status']=='FAIL' for t in cases)})
tests={'status':'PASS' if all(t['status']=='PASS' for t in latest.values()) else 'FAIL','method':'Latest per-case merge of completed focused runs; interrupted second run not counted. Initial facade setup errors and corrected fixture/context assertions remain in raw evidence.','unique_tests':len(latest),'assertions':sum(t['assertions'] for t in latest.values()),'runs':runs,'cases':list(latest.values())}
assert tests['status']=='PASS' and tests['unique_tests']==32,tests
(O/'test-results.json').write_text(json.dumps(tests,indent=2))
assert json.loads((O/'browser/checks.json').read_text())['status']=='PASS'
paths={p for p,h in before.items() if sha((R/p).read_bytes())!=h}
for pattern in ['scripts/wc-consolidation-*','docs/reviews/WC_CONSOLIDATION_*.md','docs/guides/WORKING_CAPITAL_KONSOLIDASI.md','faros-app/app/Services/WorkingCapital/CashConsolidation.php','faros-app/tests/Feature/CashConsolidationTest.php','faros-app/public/css/cash-consolidation.css','faros-app/public/js/cash-consolidation.js','faros-app/resources/views/workspace/pages/cash-consolidation*.blade.php']:
 paths.update(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file())
paths.update(p.relative_to(R).as_posix() for p in (R/'docs/ui-reference/verification').glob('faros_ringkasan_konsolidasi_*.png'))
manifest=[];patch=[];lint=[]
with zipfile.ZipFile(O/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p,h in before.items():
  b=(O/'preimages'/p).read_bytes();assert sha(b)==h,p;z.writestr(p,b)
with zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(paths):
  b=(R/p).read_bytes();manifest.append({'path':p,'action':'MODIFIED' if p in before else 'NEW','before_sha256':before.get(p),'after_sha256':sha(b)});z.writestr(p,b)
  if p.endswith(('.php','.md','.py','.js','.css','.ps1')):
   old=(O/'preimages'/p).read_bytes() if p in before else b''
   patch.extend(difflib.unified_diff(old.decode('utf8-sig').splitlines(keepends=True),b.decode('utf8-sig').splitlines(keepends=True),fromfile='before/'+p,tofile='after/'+p))
  if p.endswith('.php') and not p.endswith('.blade.php'):
   result=subprocess.run(['php','-l',str(R/p)],capture_output=True,text=True);lint.append({'path':p,'status':'PASS' if result.returncode==0 else 'FAIL'});assert result.returncode==0,p
  if p.endswith('.py'):compile(b.decode('utf8-sig'),p,'exec')
(O/'manifest.json').write_text(json.dumps(manifest,indent=2));(O/'owned-source.patch').write_text(''.join(patch),encoding='utf8');(O/'lint.json').write_text(json.dumps(lint,indent=2))
print(json.dumps({'files':len(manifest),'tests':tests['unique_tests'],'assertions':tests['assertions'],'protected':len(protected),'external_changes':len(changed),'manifest_sha256':sha((O/'manifest.json').read_bytes())}))
