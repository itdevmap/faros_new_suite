"""Hash checked review package; prior signed AP parity delivery is read-only."""
from pathlib import Path
import hashlib,json,zipfile,difflib,subprocess,xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/ap-outstanding/2026-11-22'
sha=lambda b:hashlib.sha256(b).hexdigest()
before=json.loads((O/'before.json').read_text())
allowed={p for p in before if p.startswith('00_START_HERE/') or p in ['docs/CODEX_READ_FIRST.md','docs/CURRENT_PHASE.md','docs/DECISION_LOG.md','docs/HANDOVER_LOG.md','faros-app/app/Services/Reconciliation/ApPortfolio.php','faros-app/resources/views/workspace/pages/ap-workspace.blade.php','faros-app/tests/Feature/ApPortfolioWorkspaceTest.php']}
old=json.loads((R/'docs/evidence/ap-parity/2026-11-22/manifest.json').read_text())
unexpected=[f['path'] for f in old if f['path'] not in allowed and sha((R/f['path']).read_bytes())!=f['after_sha256']]
protected=json.loads((R/'docs/evidence/ap-parity/2026-11-22/protected-files.json').read_text())['hashes']
unexpected.extend(p for p,h in protected.items() if sha((R/p).read_bytes())!=h)
(O/'protected-files.json').write_text(json.dumps({'prior_delivery_files_checked':len(old),'protected_hashes':protected,'unexpected_changes':unexpected},indent=2))
assert not unexpected,unexpected
cases={}
for name in ['tests-portfolio.xml','tests-guards.xml']:
 for t in ET.parse(O/name).getroot().iter('testcase'):
  key=t.attrib['classname']+'::'+t.attrib['name'];assert key not in cases
  cases[key]={'file':name,'assertions':int(t.get('assertions','0')),'status':'FAIL' if t.find('error') is not None or t.find('failure') is not None else 'SKIP' if t.find('skipped') is not None else 'PASS'}
summary={'unique_tests':len(cases),'assertions':sum(x['assertions'] for x in cases.values()),'passed':sum(x['status']=='PASS' for x in cases.values()),'cases':cases}
assert summary['unique_tests']==summary['passed']==34 and summary['assertions']==209
(O/'test-results.json').write_text(json.dumps(summary,indent=2))
for name in ['browser-checks','preservation','independent-calculation']:
 assert json.loads((O/(name+'.json')).read_text())['status']=='PASS',name
paths={p for p,h in before.items() if sha((R/p).read_bytes())!=h}
for pattern in ['scripts/ap-outstanding*','docs/reviews/AP_OUTSTANDING_*.md','docs/guides/AP_OUTSTANDING_AND_DUE.md','faros-app/tests/Unit/ApPortfolioTest.php']:
 paths.update(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file() and p.relative_to(R).as_posix() not in before)
manifest=[];patch=[];lint=[]
with zipfile.ZipFile(O/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p,h in before.items():
  b=(O/'preimages'/p).read_bytes();assert sha(b)==h,p;z.writestr(p,b)
with zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(paths):
  b=(R/p).read_bytes();manifest.append({'path':p,'action':'MODIFIED' if p in before else 'NEW','before_sha256':before.get(p),'after_sha256':sha(b)});z.writestr(p,b)
  oldbytes=(O/'preimages'/p).read_bytes() if p in before else b''
  patch.extend(difflib.unified_diff(oldbytes.decode('utf8-sig').splitlines(keepends=True),b.decode('utf8-sig').splitlines(keepends=True),fromfile='before/'+p,tofile='after/'+p))
  if p.endswith('.php') and not p.endswith('.blade.php'):
   test=subprocess.run(['php','-l',str(R/p)],capture_output=True,text=True);lint.append({'path':p,'pass':test.returncode==0});assert not test.returncode,test.stdout+test.stderr
  if p.endswith('.py'):compile(b.decode('utf8-sig'),p,'exec')
(O/'manifest.json').write_text(json.dumps(manifest,indent=2));(O/'owned-source.patch').write_text(''.join(patch));(O/'lint.json').write_text(json.dumps(lint,indent=2))
print(json.dumps({'files':len(manifest),'protected_unchanged':len(protected),'tests':summary['unique_tests'],'assertions':summary['assertions'],'manifest_sha256':sha((O/'manifest.json').read_bytes())}))
