"""Check only owned deltas and retain test/actual provenance."""
from pathlib import Path
import difflib, hashlib, json, subprocess, xml.etree.ElementTree as ET
ROOT=Path(__file__).resolve().parent.parent
OUT=ROOT/'docs/evidence/dashboard-2-availability/2026-12-14'
owned=['faros-app/app/Services/Reporting/DashboardDisplayProjection.php','faros-app/app/Http/Controllers/BankConsolidationController.php','faros-app/public/js/bank-consolidation.js','faros-app/resources/views/workspace/pages/bank-consolidation.blade.php','faros-app/tests/Feature/BankBalanceConsolidationTest.php']
files={};patch=[]
for name in owned:
    pre=OUT/'preimages'/name;current=ROOT/name
    files[name]={'before_sha256':hashlib.sha256(pre.read_bytes()).hexdigest(),'after_sha256':hashlib.sha256(current.read_bytes()).hexdigest()}
    patch.extend(difflib.unified_diff(pre.read_text(encoding='utf8').splitlines(keepends=True),current.read_text(encoding='utf8').splitlines(keepends=True),fromfile='a/'+name,tofile='b/'+name))
(OUT/'owned.patch').write_text(''.join(patch),encoding='utf8',newline='\n')
reverse=subprocess.run(['git','apply','--reverse','--check',str(OUT/'owned.patch')],cwd=ROOT,capture_output=True,text=True)
if reverse.returncode:raise RuntimeError(reverse.stderr)
cases=[]
for name in ['tests.xml','tests-related.xml']:
    for case in ET.parse(OUT/name).iter('testcase'):
        assert not any(case.find(k) is not None for k in ['failure','error','skipped'])
        cases.append({'name':case.get('classname')+'::'+case.get('name'),'assertions':int(case.get('assertions','0')),'evidence':name})
b=json.loads((OUT/'browser-checks.json').read_text());assert not b['errors'] and all(c['passed'] for c in b['checks'])
a=json.loads((OUT/'state-render.json').read_text());assert a['display']['status']=='READY' and a['display']['accounts']==9 and a['render']['company_rows']==3 and not a['render']['non_audit_writes']
summary={'all_passed':True,'tests':len(cases),'assertions':sum(c['assertions'] for c in cases),'browser_checks':len(b['checks']),'reverse_patch_checked':True,'migrations':a['migrations'],'non_audit_writes':a['render']['non_audit_writes'],'actual':a['display'],'files':files,'cases':cases}
(OUT/'delivery-manifest.json').write_text(json.dumps(summary,indent=2),encoding='utf8')
print(json.dumps({k:summary[k] for k in ['tests','assertions','browser_checks','all_passed','reverse_patch_checked']}))
