"""Reviewable owned changes; latest per-case focused test provenance, no fabricated rerun."""
from pathlib import Path
import hashlib,json,zipfile,difflib,subprocess,xml.etree.ElementTree as ET
R=Path(__file__).resolve().parent.parent;O=R/'docs/evidence/session-recovery/2026-11-22'
sha=lambda b:hashlib.sha256(b).hexdigest()
before=json.loads((O/'before.json').read_text());protected=json.loads((O/'protected-before.json').read_text())
mismatches=[p for p,h in protected.items() if sha((R/p).read_bytes())!=h]
(O/'protected-after.json').write_text(json.dumps({'hashes':protected,'mismatches':mismatches},indent=2));assert not mismatches,mismatches
latest={};provenance=[]
for name in ['tests-first.xml','tests-final.xml','tests-handler-final.xml','tests-monitoring-default.xml','tests-monitoring-default-corrected.xml','tests-monitoring-default-final.xml']:
 cases=[]
 for t in ET.parse(O/name).getroot().iter('testcase'):
  row={'id':t.get('classname')+'::'+t.get('name'),'assertions':int(t.get('assertions','0')),'status':'FAIL' if t.find('failure') is not None or t.find('error') is not None else 'SKIP' if t.find('skipped') is not None else 'PASS','file':name};latest[row['id']]=row;cases.append(row)
 provenance.append({'file':name,'tests':len(cases),'failed':sum(c['status']=='FAIL' for c in cases)})
summary={'method':'Latest per-case merge of overlapping runs. Earlier failed attempts retained. Not a single25-case invocation.','unique_tests':len(latest),'assertions':sum(x['assertions'] for x in latest.values()),'unresolved':[x for x in latest.values() if x['status']!='PASS'],'provenance':provenance,'cases':list(latest.values())}
assert summary['unique_tests']==25 and not summary['unresolved'],summary
(O/'test-results.json').write_text(json.dumps(summary,indent=2))
for name in ['browser-checks','frontend-checks','preservation']:
 assert json.loads((O/(name+'.json')).read_text())['status']=='PASS',name
paths={p for p,h in before.items() if sha((R/p).read_bytes())!=h}
for pattern in ['scripts/session-recovery*','docs/reviews/SESSION_RECOVERY_*.md','docs/guides/SESSION_RECOVERY.md','faros-app/app/Exceptions/SessionBusy.php','faros-app/app/Http/Middleware/RecoverableStartSession.php','faros-app/app/Support/BusyResponse.php','faros-app/resources/views/errors/busy.blade.php','faros-app/public/css/session-recovery.css','faros-app/public/js/session-recovery.js','faros-app/tests/Feature/SessionRecoveryTest.php','faros-app/tests/Fixtures/session-termination.php']:
 paths.update(p.relative_to(R).as_posix() for p in R.glob(pattern) if p.is_file() and p.relative_to(R).as_posix() not in before)
manifest=[];patch=[];lint=[]
with zipfile.ZipFile(O/'source-before.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p,h in before.items():
  b=(O/'preimages'/p).read_bytes();assert sha(b)==h,p;z.writestr(p,b)
with zipfile.ZipFile(O/'source-after.zip','w',zipfile.ZIP_DEFLATED) as z:
 for p in sorted(paths):
  b=(R/p).read_bytes();manifest.append({'path':p,'action':'MODIFIED' if p in before else 'NEW','before_sha256':before.get(p),'after_sha256':sha(b)});z.writestr(p,b);old=(O/'preimages'/p).read_bytes() if p in before else b''
  patch.extend(difflib.unified_diff(old.decode('utf8-sig').splitlines(keepends=True),b.decode('utf8-sig').splitlines(keepends=True),fromfile='before/'+p,tofile='after/'+p))
  if p.endswith('.php') and not p.endswith('.blade.php'):
   result=subprocess.run(['php','-l',str(R/p)],capture_output=True,text=True);lint.append({'path':p,'pass':result.returncode==0});assert result.returncode==0,result.stdout+result.stderr
  if p.endswith('.py'):compile(b.decode('utf8-sig'),p,'exec')
(O/'manifest.json').write_text(json.dumps(manifest,indent=2));(O/'owned-source.patch').write_text(''.join(patch));(O/'lint.json').write_text(json.dumps(lint,indent=2))
print(json.dumps({'files':len(manifest),'protected':len(protected),'tests':summary['unique_tests'],'assertions':summary['assertions'],'manifest_sha256':sha((O/'manifest.json').read_bytes())}))
