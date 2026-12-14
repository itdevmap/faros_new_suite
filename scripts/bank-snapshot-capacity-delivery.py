"""Scoped hashes/diffs and latest-per-test evidence; never restores shared dirty files."""
from pathlib import Path
import ast, difflib, hashlib, json, shutil, subprocess
import xml.etree.ElementTree as ET

ROOT=Path(__file__).resolve().parents[1];OUT=ROOT/'docs/evidence/bank-snapshot-capacity/2026-12-13'
old=json.loads((OUT/'ownership.json').read_text())
new=['faros-app/app/Services/Reconciliation/BankFinancialProjection.php','faros-app/tests/Feature/BankSnapshotCapacityTest.php',
     'faros-app/tests/Unit/BankDocumentCachePackingTest.php','scripts/bank-snapshot-capacity.php',
     'scripts/bank-snapshot-capacity-browser.py','scripts/bank-snapshot-capacity-delivery.py']
manifest=[];patch=[];checks=[]
for name in old+new:
    raw=(ROOT/name).read_bytes();before=(OUT/'preimages'/name).read_bytes() if name in old else b''
    manifest.append({'path':name,'sha256':hashlib.sha256(raw).hexdigest(),'preimage_sha256':hashlib.sha256(before).hexdigest() if name in old else None})
    patch.extend(difflib.unified_diff(before.decode('utf-8-sig').splitlines(True),raw.decode('utf-8-sig').splitlines(True),fromfile='a/'+name if name in old else '/dev/null',tofile='b/'+name))
    if name.endswith('.php'):
        p=subprocess.run([r'C:\Program Files (x86)\PHP\php-8.5.10\php.exe','-l',str(ROOT/name)],capture_output=True,text=True)
        checks.append({'path':name,'passed':p.returncode==0,'output':p.stdout.strip()})
    elif name.endswith('.py'):
        ast.parse(raw.decode());checks.append({'path':name,'passed':True,'output':'Python AST parsed'})
    elif name.endswith('.js'):
        if shutil.which('node'):
            p=subprocess.run([shutil.which('node'),'--input-type=module','--check'],input=raw,capture_output=True)
            checks.append({'path':name,'passed':p.returncode==0,'output':p.stderr.decode().strip()})
        else:
            browser=json.loads((OUT/'browser/results.json').read_text())
            checks.append({'path':name,'passed':browser['failure'] is None and all(c['passed'] for c in browser['checks']),
                           'output':'Actual ES module loaded/executed by Chrome; browser/results.json. Node unavailable.'})
cases={}
for name in ['reader-corrected.xml','packing-tests.xml','financial-negatives.xml','final-focused.xml','final-source-job-verified.xml']:
    for c in ET.parse(OUT/name).iter('testcase'):
        cases[c.get('classname')+'::'+c.get('name')]={'source':name,'assertions':int(c.get('assertions',0)),
            'status':'failed' if c.find('error') is not None or c.find('failure') is not None else 'skipped' if c.find('skipped') is not None else 'passed'}
summary={'unique_cases':len(cases),'passed':sum(c['status']=='passed' for c in cases.values()),'failures':sum(c['status']=='failed' for c in cases.values()),
         'skipped':sum(c['status']=='skipped' for c in cases.values()),'assertions':sum(c['assertions'] for c in cases.values()),'cases':cases}
for name,data in [('manifest.json',manifest),('static-checks.json',checks),('test-verification.json',summary)]:
    (OUT/name).write_text(json.dumps(data,indent=2)+'\n',encoding='utf-8')
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf-8')
assert all(c['passed'] for c in checks) and not summary['failures']
print(json.dumps({'owned_files':len(manifest),'static_checks':len(checks),**{k:v for k,v in summary.items() if k!='cases'}}))
